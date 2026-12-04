<?php

namespace App\Modules\Passport\Support;

/** Jalur sah paspor (§8.3, §11). `business` = jalur Usaha; `creator` adalah kode LAB, bukan jalur. */
final class PassportPaths
{
    public const LABELS = [
        'career' => 'Karier',
        'skill' => 'Skill',
        'business' => 'Usaha',
        'access' => 'Akses',
        'social_project' => 'Proyek sosial',
    ];

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::LABELS);
    }
}
