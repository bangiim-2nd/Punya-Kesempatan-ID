<?php

namespace App\Modules\Catalog\Http\Resources;

use App\Modules\Catalog\Models\AgendaItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AgendaItem */
class AgendaItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'title' => $this->title,
            'description' => $this->description,
            'starts_at' => $this->starts_at?->toIso8601ZuluString(),
            'duration_minutes' => $this->duration_minutes,
            'confirmation_status' => $this->confirmation_status,
        ];
    }
}
