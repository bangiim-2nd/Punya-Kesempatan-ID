<?php

namespace App\Modules\Participation\Support;

use App\Modules\Passport\Support\PassportPaths;
use App\Support\Privacy\IdentifierDetector;
use Illuminate\Validation\Rule;

/**
 * Opportunity Check-In (D2 §A, Blueprint §10 `assessments`, §12 POST /me/registrations/{id}/assessments).
 * Asesmen SUKARELA untuk kebutuhan layanan: kesempatan yang dibutuhkan, hambatan utama, jenis
 * dukungan, dan satu langkah Januari. Versioned — pertanyaan & jawaban sah dikunci per versi.
 *
 * Data minimal (§9, §16): pilihan tertutup tanpa atribut sensitif (tanpa agama, politik, // bj-guardrail-ignore: daftar larangan, bukan field
 * pendapatan, kesehatan, alamat). Satu teks pendek opsional diperiksa IdentifierDetector.
 */
final class CheckInSchema
{
    public const VERSION = 'checkin-2026-12';

    /** @return array<string, array{label: string, type: string, required: bool, options?: array<string, string>, max?: int}> */
    public static function questions(): array
    {
        return [
            'opportunity' => [
                'label' => 'Kesempatan apa yang paling kamu butuhkan sekarang?',
                'type' => 'single',
                'required' => true,
                'options' => PassportPaths::LABELS,
            ],
            'barrier' => [
                'label' => 'Apa hambatan utamamu saat ini?',
                'type' => 'single',
                'required' => true,
                'options' => [
                    'informasi' => 'Kurang informasi peluang yang tepercaya',
                    'keterampilan' => 'Keterampilan belum sesuai kebutuhan',
                    'biaya' => 'Biaya',
                    'jaringan' => 'Belum punya jaringan/kenalan di bidangnya',
                    'waktu' => 'Waktu terbatas',
                    'perangkat_internet' => 'Perangkat atau akses internet',
                    'kepercayaan_diri' => 'Belum percaya diri memulai',
                    'lainnya' => 'Lainnya',
                ],
            ],
            'support' => [
                'label' => 'Dukungan apa yang paling berguna? (pilih maksimal 3)',
                'type' => 'multi',
                'required' => true,
                'max' => 3,
                'options' => [
                    'mentor' => 'Mentor atau konsultasi',
                    'pelatihan' => 'Kelas atau pelatihan',
                    'rujukan' => 'Rujukan lowongan/program resmi',
                    'review_cv' => 'Ulasan CV atau portofolio',
                    'pendampingan_usaha' => 'Pendampingan usaha',
                    'beasiswa' => 'Informasi beasiswa',
                    'komunitas' => 'Komunitas atau teman belajar',
                    'lainnya' => 'Lainnya',
                ],
            ],
            'january_step' => [
                'label' => 'Satu langkah yang ingin kamu selesaikan pada Januari (opsional)',
                'type' => 'text',
                'required' => false,
                'max' => 160,
            ],
        ];
    }

    /** @return array<string, list<mixed>> aturan validasi Laravel untuk payload `answers`. */
    public static function rules(): array
    {
        $q = self::questions();

        return [
            'answers' => ['required', 'array:'.implode(',', array_keys($q))],
            'answers.opportunity' => ['required', 'string', Rule::in(array_keys($q['opportunity']['options']))],
            'answers.barrier' => ['required', 'string', Rule::in(array_keys($q['barrier']['options']))],
            'answers.support' => ['required', 'array', 'min:1', 'max:'.$q['support']['max']],
            'answers.support.*' => ['distinct', 'string', Rule::in(array_keys($q['support']['options']))],
            'answers.january_step' => ['nullable', 'string', 'max:'.$q['january_step']['max'], IdentifierDetector::rule()],
        ];
    }

    /** Pertanyaan pilihan untuk agregat (Opportunity Snapshot); teks bebas tidak pernah diagregasi. */
    public static function aggregatable(): array
    {
        return array_filter(self::questions(), fn ($q) => $q['type'] !== 'text');
    }
}
