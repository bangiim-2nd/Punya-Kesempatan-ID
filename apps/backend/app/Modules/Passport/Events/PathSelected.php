<?php

namespace App\Modules\Passport\Events;

/** Peserta menyimpan jalur sah → sumber stempel Explore (§8.3). Hanya ID. */
final readonly class PathSelected
{
    public function __construct(public string $passportId, public string $pathHistoryId) {}
}
