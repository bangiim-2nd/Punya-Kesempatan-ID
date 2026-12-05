<?php

namespace App\Support\Backup;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use SodiumException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Backup harian terenkripsi + uji restore (Blueprint §16 "backup harian, RPO 24 jam/RTO 4 jam,
 * uji restore sebelum live", AC15, ADR-018).
 *
 * Format berkas `.sql.gz.enc`: "BJBK1" + header secretstream (24 B) + rangkaian
 * [panjang u32 big-endian][ciphertext] — gzip lalu XChaCha20-Poly1305 (libsodium) per 64 KiB.
 *
 * STREAMING (review privacy E08 M4): stdout mysqldump langsung dikompres & dienkripsi; restore
 * mendekripsi langsung ke stdin mysql — TIDAK ada dump plaintext di disk. Berkas ditulis sebagai
 * `.partial` lalu di-rename setelah selesai; gagal = berkas parsial dihapus. File dibuat dengan
 * umask 0077. Kunci `BJ_BACKUP_KEY` terpisah dari APP_KEY; simpan juga di luar server.
 */
final class BackupService
{
    private const MAGIC = 'BJBK1';

    private const CHUNK = 65536;

    /** Tabel yang berubah terus (sesi, cache, antrean, audit) — tidak dibandingkan saat verifikasi. */
    private const VOLATILE = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs',
        'audit_logs', 'notification_outbox', 'participant_sessions', 'idempotency_keys', 'email_verification_tokens'];

    /** @return array{path: string, manifest: array<string, mixed>} */
    public function create(): array
    {
        $key = $this->key(); // validasi kunci SEBELUM dump (tidak ada berkas kosong bila kunci salah)
        $dir = $this->dir();
        $this->sweepTemp();
        $conn = config('database.connections.'.config('database.default'));
        $name = 'bukajalan-'.now()->utc()->format('Ymd-His').'-'.bin2hex(random_bytes(3));
        $path = "{$dir}/{$name}.sql.gz.enc";
        $partial = $path.'.partial';
        // Jumlah baris tabel domain diambil sebelum dump; tabel volatil tidak dibandingkan.
        $rowCounts = $this->rowCounts();

        $old = umask(0077);
        try {
            $out = fopen($partial, 'wb');
            $writer = $this->encryptor($out, $key);
            $this->withClient($conn, function (string $cnf) use ($conn, $writer) {
                $process = new Process([$this->binary('mysqldump'), $cnf, '--single-transaction', '--quick', '--routines',
                    '--triggers', '--no-tablespaces', '--set-gtid-purged=OFF', '--default-character-set=utf8mb4', $conn['database']]);
                $process->setTimeout(3600)->start();
                foreach ($process->getIterator(Process::ITER_SKIP_ERR) as $chunk) {
                    $writer['push']($chunk);
                }
                if ($process->wait() !== 0) {
                    throw new RuntimeException('mysqldump gagal (kode '.$process->getExitCode().').');
                }
            });
            $writer['finish']();
            fclose($out);
            rename($partial, $path);

            $manifest = [
                'file' => basename($path),
                'created_at' => now()->utc()->toIso8601ZuluString(),
                'database' => $conn['database'],
                'sha256' => hash_file('sha256', $path),
                'bytes' => filesize($path),
                'row_counts' => $rowCounts,
            ];
            File::put("{$dir}/{$name}.json", json_encode($manifest, JSON_PRETTY_PRINT));
        } catch (Throwable $e) {
            if (isset($out) && is_resource($out)) {
                fclose($out);
            }
            File::delete($partial);
            throw $e;
        } finally {
            umask($old);
        }

        return ['path' => $path, 'manifest' => $manifest];
    }

    /** Pulihkan berkas ke database target (harus sudah ada) — dekripsi langsung ke stdin mysql. */
    public function restore(string $path, string $database): void
    {
        self::assertDatabaseName($database);
        $key = $this->key();
        $conn = config('database.connections.'.config('database.default'));

        $this->withClient($conn, function (string $cnf) use ($path, $database, $key) {
            $input = new InputStream;
            $process = new Process([$this->binary('mysql'), $cnf, '--default-character-set=utf8mb4', $database]);
            $process->setTimeout(3600)->setInput($input)->start();
            try {
                $this->decryptStream($path, $key, function (string $plain) use ($input, $process) {
                    $input->write($plain);
                    $process->isRunning(); // pompa pipa agar buffer tidak menumpuk
                });
            } finally {
                $input->close();
            }
            if ($process->wait() !== 0) {
                throw new RuntimeException('mysql gagal memulihkan backup (kode '.$process->getExitCode().').');
            }
        });
    }

    /**
     * Uji restore end-to-end: backup → DB sementara → bandingkan jumlah baris tabel domain → hapus DB.
     *
     * @return array{ok: bool, seconds: float, mismatches: array<string, array{expected: int, actual: int}>, backup: string}
     */
    public function verify(): array
    {
        $started = microtime(true);
        ['path' => $path, 'manifest' => $manifest] = $this->create();
        $scratch = substr(config('database.connections.'.config('database.default').'.database'), 0, 40).'_restore_check';
        $admin = $this->adminConnection();

        $admin->statement("DROP DATABASE IF EXISTS `{$scratch}`");
        $admin->statement("CREATE DATABASE `{$scratch}` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci");
        try {
            $this->restore($path, $scratch);
            $mismatches = [];
            foreach ($manifest['row_counts'] as $table => $expected) {
                $actual = (int) $admin->selectOne("SELECT COUNT(*) AS n FROM `{$scratch}`.`{$table}`")->n;
                if ($actual !== $expected) {
                    $mismatches[$table] = ['expected' => $expected, 'actual' => $actual];
                }
            }
        } finally {
            $admin->statement("DROP DATABASE IF EXISTS `{$scratch}`");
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

    public static function assertDatabaseName(string $database): void
    {
        if (! preg_match('/^[A-Za-z0-9_]{1,64}$/', $database)) {
            throw new RuntimeException('Nama database target tidak sah.');
        }
    }

    /** Enkripsi berkas (dipakai test & alat bantu); backup sendiri memakai streaming. */
    public function encryptFile(string $source, string $target): void
    {
        $key = $this->key();
        $in = fopen($source, 'rb');
        $out = fopen($target, 'wb');
        try {
            $writer = $this->encryptor($out, $key);
            while (! feof($in)) {
                $writer['push']((string) fread($in, self::CHUNK));
            }
            $writer['finish']();
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    public function decryptFile(string $source, string $target): void
    {
        $key = $this->key();
        $old = umask(0077);
        $out = fopen($target, 'wb');
        umask($old);
        try {
            $this->decryptStream($source, $key, fn (string $plain) => fwrite($out, $plain));
        } finally {
            fclose($out);
        }
    }

    /** @return array{push: callable(string): void, finish: callable(): void} */
    private function encryptor($out, string $key): array
    {
        $deflate = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]);
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        fwrite($out, self::MAGIC.$header);
        $frame = fn (string $cipher) => fwrite($out, pack('N', strlen($cipher)).$cipher);

        return [
            'push' => function (string $plain) use (&$state, $deflate, $frame) {
                $chunk = deflate_add($deflate, $plain, ZLIB_NO_FLUSH);
                if ($chunk !== '') {
                    $frame(sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk));
                }
            },
            'finish' => function () use (&$state, $deflate, $frame) {
                $frame(sodium_crypto_secretstream_xchacha20poly1305_push($state, deflate_add($deflate, '', ZLIB_FINISH), '',
                    SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL));
            },
        ];
    }

    private function decryptStream(string $source, string $key, callable $sink): void
    {
        $in = fopen($source, 'rb');
        try {
            if (fread($in, strlen(self::MAGIC)) !== self::MAGIC) {
                throw new RuntimeException('Bukan berkas backup Buka Jalan.');
            }
            try {
                $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull((string) fread($in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES), $key);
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
                $sink(inflate_add($inflate, $plain));
                $finished = $tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
            }
            if (! $finished) {
                throw new RuntimeException('Backup terpotong (tag akhir tidak ditemukan).');
            }
        } finally {
            fclose($in);
        }
    }

    private function key(): string
    {
        $key = base64_decode((string) config('bukajalan.backup.key'), true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException('BJ_BACKUP_KEY belum diatur (base64 32 byte). Buat dengan: php artisan backup:key');
        }

        return $key;
    }

    /** @return array<string, int> jumlah baris per tabel domain (bukan data pribadi; tanpa tabel volatil). */
    private function rowCounts(): array
    {
        $db = config('database.connections.'.config('database.default').'.database');
        $tables = DB::select('SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = ? ORDER BY TABLE_NAME', [$db, 'BASE TABLE']);

        return collect($tables)->reject(fn ($r) => in_array($r->t, self::VOLATILE, true))
            ->mapWithKeys(fn ($r) => [$r->t => (int) DB::selectOne("SELECT COUNT(*) AS n FROM `{$r->t}`")->n])->all();
    }

    /**
     * Kredensial MySQL lewat --defaults-extra-file sementara (0600, dihapus segera). Bila
     * BJ_BACKUP_DB_USERNAME diisi, backup/restore memakai akun khusus (hak minimum aplikasi tetap).
     */
    private function withClient(array $conn, callable $fn): void
    {
        [$user, $password] = $this->backupCredentials($conn);
        $cnf = $this->tempPath('cnf');
        $old = umask(0077);
        try {
            File::put($cnf, sprintf("[client]\nuser=%s\npassword=\"%s\"\nhost=%s\nport=%s\n",
                $user, addcslashes((string) $password, '"\\'), $conn['host'], $conn['port']));
        } finally {
            umask($old);
        }
        try {
            $fn('--defaults-extra-file='.$cnf);
        } finally {
            File::delete($cnf);
        }
    }

    /** @return array{0: string, 1: string} */
    private function backupCredentials(array $conn): array
    {
        $user = (string) config('bukajalan.backup.db_username');

        return $user !== '' ? [$user, (string) config('bukajalan.backup.db_password')] : [(string) $conn['username'], (string) $conn['password']];
    }

    /** Koneksi untuk CREATE/DROP database uji restore (akun backup bila dikonfigurasi). */
    private function adminConnection(): Connection
    {
        $base = config('database.connections.'.config('database.default'));
        [$user, $password] = $this->backupCredentials($base);
        if ($user === $base['username']) {
            return DB::connection();
        }
        config(['database.connections.backup_admin' => array_merge($base, ['username' => $user, 'password' => $password])]);

        return DB::connection('backup_admin');
    }

    private function binary(string $name): string
    {
        return (string) config("bukajalan.backup.{$name}_path", $name);
    }

    private function dir(): string
    {
        $dir = (string) config('bukajalan.backup.path', storage_path('app/private/backups'));
        File::ensureDirectoryExists($dir, 0700);
        @chmod($dir, 0700);

        return $dir;
    }

    private function tempPath(string $prefix): string
    {
        $dir = storage_path('app/private/backup-tmp');
        File::ensureDirectoryExists($dir, 0700);
        @chmod($dir, 0700);

        return $dir.'/'.$prefix.'-'.bin2hex(random_bytes(8));
    }

    /** Sapu sisa berkas sementara > 60 menit (mis. proses dihentikan paksa). */
    private function sweepTemp(): void
    {
        $dir = storage_path('app/private/backup-tmp');
        foreach (File::glob($dir.'/*') as $file) {
            if (filemtime($file) < time() - 3600) {
                File::delete($file);
            }
        }
        foreach (File::glob($this->dir().'/*.partial') as $file) {
            if (filemtime($file) < time() - 3600) {
                File::delete($file);
            }
        }
    }
}
