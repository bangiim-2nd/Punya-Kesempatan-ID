<?php

namespace App\Support\Backup;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use SodiumException;
use Symfony\Component\Process\Process;

/**
 * Backup harian terenkripsi + uji restore (Blueprint §16 "backup harian, RPO 24 jam/RTO 4 jam,
 * uji restore sebelum live", AC15, ADR-018).
 *
 * Format berkas `.sql.gz.enc`: "BJBK1" + header secretstream (24 B) + rangkaian
 * [panjang u32 big-endian][ciphertext] — gzip lalu XChaCha20-Poly1305 (libsodium) per 64 KiB.
 * Plaintext SQL hanya ada sementara di direktori privat (0600) dan selalu dihapus (finally).
 * Kunci `BJ_BACKUP_KEY` terpisah dari APP_KEY; simpan juga di luar server (runbook).
 */
final class BackupService
{
    private const MAGIC = 'BJBK1';

    private const CHUNK = 65536;

    /** @return array{path: string, manifest: array<string, mixed>} */
    public function create(): array
    {
        $dir = $this->dir();
        $name = 'bukajalan-'.now()->utc()->format('Ymd-His').'-'.bin2hex(random_bytes(3));
        $sql = $this->tempPath('dump');

        try {
            $conn = config('database.connections.'.config('database.default'));
            $this->withClient($conn, fn (string $cnf) => (new Process([$this->binary('mysqldump'), $cnf, '--single-transaction', '--quick',
                '--routines', '--triggers', '--no-tablespaces', '--set-gtid-purged=OFF', '--default-character-set=utf8mb4',
                '--result-file='.$sql, $conn['database']]))->setTimeout(3600)->mustRun());

            $path = "{$dir}/{$name}.sql.gz.enc";
            $this->encryptFile($sql, $path);
        } finally {
            File::delete($sql);
        }

        $manifest = [
            'file' => basename($path),
            'created_at' => now()->utc()->toIso8601ZuluString(),
            'database' => $conn['database'],
            'sha256' => hash_file('sha256', $path),
            'bytes' => filesize($path),
            'row_counts' => $this->rowCounts(),
        ];
        File::put("{$dir}/{$name}.json", json_encode($manifest, JSON_PRETTY_PRINT));

        return ['path' => $path, 'manifest' => $manifest];
    }

    /** Pulihkan berkas ke database target (harus sudah ada). */
    public function restore(string $path, string $database): void
    {
        if (! preg_match('/^[A-Za-z0-9_]{1,64}$/', $database)) {
            throw new RuntimeException('Nama database target tidak sah.');
        }
        $sql = $this->tempPath('restore');

        try {
            $this->decryptFile($path, $sql);
            $conn = config('database.connections.'.config('database.default'));
            $this->withClient($conn, function (string $cnf) use ($database, $sql) {
                $input = fopen($sql, 'rb');
                try {
                    (new Process([$this->binary('mysql'), $cnf, '--default-character-set=utf8mb4', $database]))
                        ->setTimeout(3600)->setInput($input)->mustRun();
                } finally {
                    is_resource($input) && fclose($input);
                }
            });
        } finally {
            File::delete($sql);
        }
    }

    /**
     * Uji restore end-to-end: backup → DB sementara → bandingkan jumlah baris → hapus DB.
     *
     * @return array{ok: bool, seconds: float, mismatches: array<string, array{expected: int, actual: int}>, backup: string}
     */
    public function verify(): array
    {
        $started = microtime(true);
        ['path' => $path, 'manifest' => $manifest] = $this->create();
        $scratch = substr(config('database.connections.'.config('database.default').'.database'), 0, 40).'_restore_check';

        DB::statement("DROP DATABASE IF EXISTS `{$scratch}`");
        DB::statement("CREATE DATABASE `{$scratch}` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci");
        try {
            $this->restore($path, $scratch);
            $mismatches = [];
            foreach ($manifest['row_counts'] as $table => $expected) {
                $actual = (int) DB::selectOne("SELECT COUNT(*) AS n FROM `{$scratch}`.`{$table}`")->n;
                if ($actual !== $expected) {
                    $mismatches[$table] = ['expected' => $expected, 'actual' => $actual];
                }
            }
        } finally {
            DB::statement("DROP DATABASE IF EXISTS `{$scratch}`");
        }

        return ['ok' => $mismatches === [], 'seconds' => round(microtime(true) - $started, 2), 'mismatches' => $mismatches, 'backup' => basename($path)];
    }

    /** Hapus backup (beserta manifest) yang lebih tua dari retensi. */
    public function prune(): int
    {
        $cutoff = now()->subDays((int) config('bukajalan.backup.keep_days', 14))->getTimestamp();
        $deleted = 0;
        foreach (File::glob($this->dir().'/bukajalan-*.sql.gz.enc') as $file) {
            if (filemtime($file) < $cutoff) {
                File::delete([$file, preg_replace('/\.sql\.gz\.enc$/', '.json', $file)]);
                $deleted++;
            }
        }

        return $deleted;
    }

    public static function generateKey(): string
    {
        return base64_encode(sodium_crypto_secretstream_xchacha20poly1305_keygen());
    }

    public function encryptFile(string $source, string $target): void
    {
        $in = fopen($source, 'rb');
        $out = fopen($target, 'wb');
        $deflate = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]);
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($this->key());
        fwrite($out, self::MAGIC.$header);

        while (! feof($in)) {
            $chunk = deflate_add($deflate, (string) fread($in, self::CHUNK), ZLIB_NO_FLUSH);
            if ($chunk !== '') {
                $this->writeFrame($out, sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk));
            }
        }
        $final = deflate_add($deflate, '', ZLIB_FINISH);
        $this->writeFrame($out, sodium_crypto_secretstream_xchacha20poly1305_push($state, $final, '', SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL));
        fclose($in);
        fclose($out);
        @chmod($target, 0600);
    }

    public function decryptFile(string $source, string $target): void
    {
        $in = fopen($source, 'rb');
        $out = fopen($target, 'wb');
        @chmod($target, 0600);
        try {
            if (fread($in, strlen(self::MAGIC)) !== self::MAGIC) {
                throw new RuntimeException('Bukan berkas backup Buka Jalan.');
            }
            try {
                $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull((string) fread($in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES), $this->key());
            } catch (SodiumException) {
                throw new RuntimeException('Header backup rusak.');
            }
            $inflate = inflate_init(ZLIB_ENCODING_GZIP);
            $finished = false;
            while (! $finished && ($len = fread($in, 4)) !== false && strlen($len) === 4) {
                $declared = unpack('N', $len)[1];
                $frame = $declared > 0 && $declared <= self::CHUNK * 2 ? (string) fread($in, $declared) : '';
                if (strlen($frame) !== $declared) {
                    throw new RuntimeException('Backup rusak atau terpotong (panjang frame tidak sesuai).');
                }
                try {
                    $result = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $frame);
                } catch (SodiumException) {
                    $result = false;
                }
                if ($result === false) {
                    throw new RuntimeException('Backup rusak atau kunci salah (autentikasi gagal).');
                }
                [$plain, $tag] = $result;
                fwrite($out, inflate_add($inflate, $plain));
                $finished = $tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
            }
            if (! $finished) {
                throw new RuntimeException('Backup terpotong (tag akhir tidak ditemukan).');
            }
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    private function writeFrame($out, string $cipher): void
    {
        fwrite($out, pack('N', strlen($cipher)).$cipher);
    }

    private function key(): string
    {
        $key = base64_decode((string) config('bukajalan.backup.key'), true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException('BJ_BACKUP_KEY belum diatur (base64 32 byte). Buat dengan: php artisan backup:key');
        }

        return $key;
    }

    /** @return array<string, int> jumlah baris per tabel (bukan data pribadi). */
    private function rowCounts(): array
    {
        $db = config('database.connections.'.config('database.default').'.database');
        $tables = DB::select('SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = ? ORDER BY TABLE_NAME', [$db, 'BASE TABLE']);

        return collect($tables)->mapWithKeys(fn ($r) => [$r->t => (int) DB::selectOne("SELECT COUNT(*) AS n FROM `{$r->t}`")->n])->all();
    }

    /**
     * Kredensial lewat --defaults-extra-file sementara (0600) — tidak terlihat di daftar proses
     * dan dihapus segera setelah klien MySQL selesai.
     */
    private function withClient(array $conn, callable $fn): void
    {
        $cnf = $this->tempPath('cnf');
        File::put($cnf, sprintf("[client]\nuser=%s\npassword=\"%s\"\nhost=%s\nport=%s\n",
            $conn['username'], addcslashes((string) $conn['password'], '"\\'), $conn['host'], $conn['port']));
        @chmod($cnf, 0600);
        try {
            $fn('--defaults-extra-file='.$cnf);
        } finally {
            File::delete($cnf);
        }
    }

    private function binary(string $name): string
    {
        return (string) config("bukajalan.backup.{$name}_path", $name);
    }

    private function dir(): string
    {
        $dir = (string) config('bukajalan.backup.path', storage_path('app/private/backups'));
        File::ensureDirectoryExists($dir, 0700);

        return $dir;
    }

    private function tempPath(string $prefix): string
    {
        $dir = storage_path('app/private/backup-tmp');
        File::ensureDirectoryExists($dir, 0700);

        return $dir.'/'.$prefix.'-'.bin2hex(random_bytes(8));
    }
}
