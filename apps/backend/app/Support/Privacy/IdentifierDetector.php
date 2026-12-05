<?php

namespace App\Support\Privacy;

use Closure;

/**
 * Deteksi pengenal pribadi dalam teks bebas operasional (§9, §10 issue_logs: "redact
 * identifiable details"). Teks yang mengandung email, nomor HP, atau deretan angka panjang
 * (mis. NIK/KK) ditolak — staf menulis ringkasan tanpa identitas.
 *
 * Bukan jaminan anonimitas (nama tidak dapat dideteksi andal); UI tetap mengingatkan.
 */
final class IdentifierDetector
{
    private const PATTERNS = [
        'email' => '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i',
        'phone' => '/(?<!\d)(?:\+?62|0)[\s\-.]?8(?:[\s\-.]?\d){7,11}(?!\d)/',
        'long_number' => '/(?<!\d)\d{10,}(?!\d)/',
    ];

    public static function find(string $text): ?string
    {
        foreach (self::PATTERNS as $type => $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return $type;
            }
        }

        return null;
    }

    /** Rule validasi Laravel (closure). */
    public static function rule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && self::find($value) !== null) {
                $fail('Jangan tulis email, nomor HP, atau nomor identitas di sini. Ringkas tanpa data pribadi.');
            }
        };
    }
}
