<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Seed referensi wajib (aman dijalankan di semua environment, idempoten).
 *
 * - products: HANYA `buka-jalan` (Blueprint §2 — produk tunggal).
 * - mission_definitions: explore / connect / start (rule_version 1).
 *
 * Catatan: ID seed di docs/architecture/schema-reference.sql bukan ULID valid
 * (mengandung huruf di luar Crockford base32), jadi di sini ID dibuat dengan
 * Str::ulid() dan baris dicari lewat kunci natural (slug / code).
 */
class BukaJalanSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $productId = DB::table('products')->where('slug', 'buka-jalan')->value('id');

            if (! $productId) {
                $productId = (string) Str::ulid();
                DB::table('products')->insert([
                    'id' => $productId,
                    'slug' => 'buka-jalan',
                    'name' => 'Buka Jalan',
                    'status' => 'active',
                ]);
            }

            $missions = [
                'explore' => 'Explorer',
                'connect' => 'Connector',
                'start' => 'Starter',
            ];

            foreach ($missions as $code => $label) {
                $exists = DB::table('mission_definitions')
                    ->where(['product_id' => $productId, 'code' => $code, 'rule_version' => 1])
                    ->exists();

                if (! $exists) {
                    DB::table('mission_definitions')->insert([
                        'id' => (string) Str::ulid(),
                        'product_id' => $productId,
                        'code' => $code,
                        'stamp_label' => $label,
                        'rule_version' => 1,
                    ]);
                }
            }
        });
    }
}
