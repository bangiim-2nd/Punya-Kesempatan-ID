<?php

namespace App\Modules\Identity\Events;

/**
 * Consent dicabut. E06 mendengarkan `follow_up` untuk menghentikan reminder
 * (follow_ups → opted_out, batalkan outbox pending) — AC11.
 */
final readonly class ConsentWithdrawn
{
    public function __construct(public string $userId, public string $purpose) {}
}
