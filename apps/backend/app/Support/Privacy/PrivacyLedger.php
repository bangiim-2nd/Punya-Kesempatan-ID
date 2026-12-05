<?php

namespace App\Support\Privacy;

use Illuminate\Support\Facades\File;

/**
 * Ledger hak subjek data DI LUAR database (review privacy E08 M3). Berkas JSONL append-only berisi
 * HANYA id pengguna + jenis tindakan + waktu (tanpa nama/email). Setelah DB dipulihkan dari backup
 * lama, `php artisan privacy:reapply` menerapkan ulang anonimisasi & penarikan consent dari ledger.
 * Lokasi: BJ_PRIVACY_LEDGER_PATH (wajib ikut disinkronkan off-host, terpisah dari backup DB).
 */
final class PrivacyLedger
{
    public static function append(string $type, string $userId, array $extra = []): void
    {
        $path = self::path();
        File::ensureDirectoryExists(dirname($path), 0700);
        $line = json_encode(['type' => $type, 'user_id' => $userId, 'at' => now()->utc()->toIso8601ZuluString()] + $extra)."\n";
        $old = umask(0077);
        try {
            file_put_contents($path, $line, FILE_APPEND | LOCK_EX);
        } finally {
            umask($old);
        }
    }

    /** @return list<array{type: string, user_id: string, at: string, purpose?: string}> */
    public static function entries(): array
    {
        $path = self::path();
        if (! is_file($path)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn (string $l) => json_decode($l, true),
            file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [],
        ), fn ($e) => is_array($e) && isset($e['type'], $e['user_id'])));
    }

    public static function path(): string
    {
        return (string) (config('bukajalan.privacy_ledger_path') ?: storage_path('app/private/privacy-ledger.jsonl'));
    }
}
