<?php

use App\Models\User;
use App\Modules\Identity\Services\SessionManager;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| Test Feature memakai MySQL 8 (bukajalan_test) — bukan SQLite — karena aturan
| kuota atomik (AC04) bergantung pada row lock InnoDB. Lihat phpunit.xml.
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)->in('Unit');

/*
| Konkurensi (AC04): proses PHP terpisah harus melihat data → DatabaseTruncation
| (commit sungguhan), bukan RefreshDatabase (transaksi yang tidak di-commit).
*/
pest()->extend(TestCase::class)
    ->use(DatabaseTruncation::class)
    ->in('Concurrency', 'Operations'); // Operations: mysqldump memakai koneksi terpisah (AC15)

/** Header yang dikirim BFF Next.js (server-to-server). */
function bffHeaders(?string $sessionToken = null): array
{
    $headers = ['X-BFF-Auth' => config('bukajalan.bff_service_secret'), 'Accept' => 'application/json'];
    if ($sessionToken !== null) {
        $headers['X-Session-Ref'] = $sessionToken;
    }

    return $headers;
}

/** Buat sesi peserta dan kembalikan token opaque-nya (seperti yang dipegang BFF). */
function sessionFor(User $user): string
{
    return app(SessionManager::class)->start($user)['token'];
}
