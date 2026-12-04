<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Hanya data referensi. Tidak ada akun/peserta contoh di seeder default —
     * data demo dibuat lewat factory di test/staging.
     */
    public function run(): void
    {
        $this->call(BukaJalanSeeder::class);

        // Konten draft program 00 — hanya local/staging, tidak pernah production.
        if (! app()->isProduction()) {
            $this->call(DemoProgramSeeder::class);
        }
    }
}
