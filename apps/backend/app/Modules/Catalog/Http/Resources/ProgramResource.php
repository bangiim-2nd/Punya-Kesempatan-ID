<?php

namespace App\Modules\Catalog\Http\Resources;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Program;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Representasi publik program. Allowlist eksplisit — field baru di model tidak
 * otomatis terekspos. `joining_info` tidak pernah ada di sini (AC01, AC05).
 *
 * @mixin Program
 */
class ProgramResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'product' => Product::SLUG,
            'title' => $this->title,
            'tagline' => $this->tagline,
            'summary' => $this->summary,
            'starts_at' => $this->starts_at?->toIso8601ZuluString(),
            'ends_at' => $this->ends_at?->toIso8601ZuluString(),
            'timezone' => $this->timezone,
            'delivery_mode' => $this->delivery_mode,
            'participant_target_note' => $this->participant_target_note,
            'schedule_status' => $this->schedule_status,
            'is_demo' => (bool) $this->is_demo,
            'registration' => [
                'state' => $this->registrationState(),
                'opens_at' => $this->registration_opens_at?->toIso8601ZuluString(),
                'closes_at' => $this->registration_closes_at?->toIso8601ZuluString(),
            ],
        ];
    }
}
