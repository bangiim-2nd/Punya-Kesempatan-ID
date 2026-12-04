<?php

namespace Database\Seeders;

use App\Modules\Catalog\Models\AgendaItem;
use App\Modules\Catalog\Models\Lab;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Program;
use App\Modules\Opportunity\Models\Opportunity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Konten DRAFT Buka Jalan 00 untuk local/staging (E02).
 *
 * Sumber: prototipe P1 (prototypes/buka_jalan_landing_page.html) dan rundown
 * BUKA_JALAN_00_Master_Timeline_EO_DRAFT.xlsx. Semua tanggal, pembicara, kapasitas
 * dan ketersediaan masih TENTATIF (Blueprint §20). `is_demo = true` dan
 * pendaftaran belum dibuka (registration_opens_at = null).
 *
 * Kapasitas lab = 0 (TBD): bila E04 aktif sebelum operator mengisi kapasitas,
 * konfirmasi otomatis jatuh ke waitlist — gagal aman, bukan overbooking.
 */
class DemoProgramSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoProgramSeeder tidak boleh dijalankan di production.');
        }

        DB::transaction(function () {
            $product = Product::query()->where('slug', Product::SLUG)->firstOrFail();
            $wib = fn (string $time) => CarbonImmutable::parse("2026-12-19 {$time}", 'Asia/Jakarta')->utc();

            $program = Program::query()->updateOrCreate(
                ['product_id' => $product->id, 'slug' => '00'],
                [
                    'title' => 'Buka Jalan 00 — Online Opportunity Lab',
                    'tagline' => 'What’s your next step?',
                    'summary' => 'Ruang pengembangan karier, keterampilan, dan usaha melalui diskusi, praktik, serta penyusunan rencana tindakan pribadi.',
                    'starts_at' => $wib('19:30'),
                    'ends_at' => $wib('21:30'),
                    'timezone' => 'Asia/Jakarta',
                    'delivery_mode' => 'online',
                    'participant_target_note' => '50–100 peserta — target pilot, bukan kuota pasti',
                    'schedule_status' => 'tentative',
                    'is_demo' => true,
                    'status' => 'published',
                    'registration_opens_at' => null,
                    'registration_closes_at' => null,
                ],
            );

            $labs = [
                ['career', 'Career Lab', 'ROOM 01', 'Persiapan dunia kerja, contoh CV, pemahaman persyaratan lowongan, dan langkah pengembangan karier.', 'Career Action Plan'],
                ['skill', 'Skill Lab', 'ROOM 02', 'Eksplorasi keterampilan, pilihan jalur belajar, dan penyusunan sasaran pengembangan kompetensi.', 'Personal Skill Roadmap'],
                ['creator', 'Creator Lab', 'ROOM 03', 'Eksplorasi ide usaha, kebutuhan pelanggan, dan rancangan eksperimen bisnis sederhana.', 'Business Action Plan'],
            ];

            foreach ($labs as $i => [$code, $title, $room, $description, $output]) {
                Lab::query()->updateOrCreate(
                    ['program_id' => $program->id, 'code' => $code],
                    [
                        'title' => $title,
                        'room_label' => $room,
                        'description' => $description,
                        'output' => $output,
                        'capacity' => 0,
                        'status' => 'open',
                        'sort_order' => $i + 1,
                    ],
                );
            }

            // Rundown peserta (P1 §agenda = rundown EO 19.30–21.30 WIB).
            $agenda = [
                ['19:30', 10, 'Opening & Opportunity Check-In', 'Orientasi dan polling kebutuhan'],
                ['19:40', 25, 'Presiden PKS Mendengar', 'Dialog publik (usulan) — menyampaikan hambatan akses kesempatan dan mencatat tindak lanjut sesuai kewenangan'],
                ['20:05', 35, 'Opportunity Breakout Rooms', 'Career, Skill, Creator'],
                ['20:40', 15, 'Give One, Get One', 'Pemetaan kebutuhan dan dukungan'],
                ['20:55', 15, 'My Next Step Card', 'Rencana tindakan tujuh hari'],
                ['21:10', 10, 'Opportunity Commitment', 'Informasi tindak lanjut'],
                ['21:20', 10, 'Evaluasi & Closing', 'Penutupan pukul 21.30 WIB'],
            ];

            // Katalog peluang demo = sesi lab program ini sendiri (sesuai contoh P2).
            // Sumber menunjuk halaman program di portal — tidak ada mitra/URL karangan.
            $source = rtrim((string) config('bukajalan.portal_url'), '/').'/buka-jalan/00';
            $opportunities = [
                ['career', 'Career Lab', 'Review contoh CV, persiapan wawancara, dan memahami persyaratan kerja.', 'Career Action Plan'],
                ['skill', 'Skill Lab', 'Pemetaan keterampilan dan latihan menyusun jalur belajar.', 'Personal Skill Roadmap'],
                ['business', 'Creator Lab', 'Diagnosis ide usaha dan latihan menyusun eksperimen sederhana.', 'Business Action Plan'],
            ];
            Opportunity::query()->where('program_id', $program->id)->delete();
            foreach ($opportunities as [$category, $title, $description, $output]) {
                Opportunity::query()->create([
                    'program_id' => $program->id,
                    'category' => $category,
                    'title' => $title,
                    'description' => $description,
                    'output' => $output,
                    'eligibility' => 'Peserta terkonfirmasi Buka Jalan 00 (contoh/demo).',
                    'cost_info' => 'Biaya belum ditetapkan penyelenggara.',
                    'location' => 'Online via Zoom',
                    'source_url' => $source,
                    'status' => 'published',
                ]);
            }

            AgendaItem::query()->where('program_id', $program->id)->delete();
            foreach ($agenda as $i => [$time, $minutes, $title, $description]) {
                AgendaItem::query()->create([
                    'program_id' => $program->id,
                    'title' => $title,
                    'description' => $description,
                    'starts_at' => $wib($time),
                    'duration_minutes' => $minutes,
                    'confirmation_status' => 'tentative',
                    'sort_order' => $i + 1,
                ]);
            }
        });
    }
}
