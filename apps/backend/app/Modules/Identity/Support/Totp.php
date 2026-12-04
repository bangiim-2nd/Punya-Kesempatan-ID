<?php

namespace App\Modules\Identity\Support;

/**
 * TOTP RFC 6238 (HMAC-SHA1, periode 30 detik, 6 digit) — kompatibel dengan aplikasi
 * authenticator umum. Diimplementasikan langsung (tanpa dependensi) dan diuji dengan
 * vektor uji RFC 6238 Appendix B.
 */
final class Totp
{
    public const PERIOD = 30;

    public const DIGITS = 6;

    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** Secret acak 160-bit dalam base32 (tanpa padding). */
    public static function generateSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    public static function step(?int $timestamp = null): int
    {
        return intdiv($timestamp ?? time(), self::PERIOD);
    }

    public static function code(string $secretBase32, int $step): string
    {
        $key = self::base32Decode($secretBase32);
        $counter = pack('N*', 0, $step); // 64-bit big-endian (step < 2^32 untuk ribuan tahun)
        $hash = hash_hmac('sha1', $counter, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($binary % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * Verifikasi kode dengan toleransi ±1 langkah (jam tidak sinkron).
     *
     * @return int|null langkah yang cocok (untuk dicatat sebagai last_used_step), null bila tidak valid
     */
    public static function verify(string $secretBase32, string $code, ?int $lastUsedStep = null, ?int $timestamp = null): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (! preg_match('/^\d{6}$/', $code)) {
            return null;
        }

        $now = self::step($timestamp);
        foreach ([$now - 1, $now, $now + 1] as $step) {
            if ($lastUsedStep !== null && $step <= $lastUsedStep) {
                continue; // kode yang sudah dipakai (atau lebih lama) tidak boleh diputar ulang
            }
            if (hash_equals(self::code($secretBase32, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    /** URI untuk aplikasi authenticator (bisa dijadikan QR oleh staf / dimasukkan manual). */
    public static function provisioningUri(string $secretBase32, string $accountLabel, string $issuer = 'Buka Jalan Admin'): string
    {
        return sprintf(
            'otpauth://totp/%s:%s?secret=%s&issuer=%s&algorithm=SHA1&digits=%d&period=%d',
            rawurlencode($issuer), rawurlencode($accountLabel), $secretBase32, rawurlencode($issuer), self::DIGITS, self::PERIOD,
        );
    }

    public static function base32Encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    public static function base32Decode(string $base32): string
    {
        $base32 = strtoupper(rtrim(preg_replace('/\s+/', '', $base32) ?? '', '='));
        $bits = '';
        foreach (str_split($base32) as $char) {
            $pos = strpos(self::ALPHABET, $char);
            if ($pos === false) {
                continue;
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }
}
