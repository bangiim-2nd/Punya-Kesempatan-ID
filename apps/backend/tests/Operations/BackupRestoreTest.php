<?php

/**
 * AC15 / §16 — backup terenkripsi dapat dipulihkan (ADR-018). Memakai DatabaseTruncation karena
 * mysqldump membaca lewat koneksi terpisah (data harus ter-commit).
 */

use App\Models\User;
use App\Support\Backup\BackupService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->dir = storage_path('framework/testing/backups-'.bin2hex(random_bytes(4)));
    config([
        'bukajalan.backup.key' => BackupService::generateKey(),
        'bukajalan.backup.path' => $this->dir,
    ]);
});

afterEach(fn () => File::deleteDirectory($this->dir));

it('membuat backup terenkripsi tanpa plaintext dan memulihkannya utuh (uji restore)', function () {
    User::factory()->count(3)->create(['email' => fn () => 'rahasia.'.bin2hex(random_bytes(3)).'@example.test']);

    $result = app(BackupService::class)->verify();

    expect($result['ok'])->toBeTrue()
        ->and($result['mismatches'])->toBe([]);
    $file = File::glob($this->dir.'/*.sql.gz.enc')[0];
    expect(file_get_contents($file))->toStartWith('BJBK1')->not->toContain('rahasia.')->not->toContain('CREATE TABLE');
    $manifest = json_decode(File::get(preg_replace('/\.sql\.gz\.enc$/', '.json', $file)), true);
    expect($manifest['row_counts']['users'])->toBe(3)
        ->and($manifest['sha256'])->toBe(hash_file('sha256', $file))
        ->and(File::files(storage_path('app/private/backup-tmp')))->toBe([]); // plaintext tidak tersisa
});

it('menolak kunci salah dan berkas yang dimodifikasi (autentikasi)', function () {
    $svc = app(BackupService::class);
    $src = $this->dir.'/plain.sql';
    File::ensureDirectoryExists($this->dir);
    File::put($src, str_repeat("INSERT INTO t VALUES (1);\n", 5000));
    $svc->encryptFile($src, $enc = $this->dir.'/x.sql.gz.enc');

    $svc->decryptFile($enc, $out = $this->dir.'/out.sql');
    expect(File::get($out))->toBe(File::get($src));

    $bytes = file_get_contents($enc);
    $bytes[60] = chr(ord($bytes[60]) ^ 1);
    file_put_contents($tampered = $this->dir.'/t.sql.gz.enc', $bytes);
    expect(fn () => $svc->decryptFile($tampered, $this->dir.'/t.sql'))->toThrow(RuntimeException::class);

    config(['bukajalan.backup.key' => BackupService::generateKey()]);
    expect(fn () => $svc->decryptFile($enc, $this->dir.'/w.sql'))->toThrow(RuntimeException::class);
});

it('menolak tanpa kunci backup', function () {
    config(['bukajalan.backup.key' => null]);
    expect(fn () => app(BackupService::class)->create())->toThrow(RuntimeException::class, 'BJ_BACKUP_KEY');
});

it('tidak memulihkan ke database utama tanpa --into-primary --force', function () {
    $file = app(BackupService::class)->create()['path'];
    $primary = config('database.connections.mysql.database');

    $this->artisan('backup:restore', ['file' => $file, '--database' => $primary])->assertFailed();
    $this->artisan('backup:restore', ['file' => $file, '--into-primary' => true])->assertFailed();
});

it('menghapus backup melewati retensi', function () {
    $svc = app(BackupService::class);
    $old = $svc->create()['path'];
    touch($old, now()->subDays(20)->getTimestamp());
    $fresh = $svc->create()['path'];

    expect($svc->prune())->toBe(1)
        ->and(is_file($old))->toBeFalse()
        ->and(is_file($fresh))->toBeTrue();
    DB::statement('SELECT 1');
});
