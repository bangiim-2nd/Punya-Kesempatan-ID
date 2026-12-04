<?php

namespace App\Modules\Catalog\Http\Resources;

use App\Modules\Catalog\Models\Lab;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Kartu lab publik. Kapasitas angka (TBD §20) dan jumlah terdaftar tidak diekspos;
 * yang tampil hanya ketersediaan (open|full|closed).
 *
 * @mixin Lab
 */
class LabResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'title' => $this->title,
            'room_label' => $this->room_label,
            'description' => $this->description,
            'output' => $this->output,
            'availability' => $this->status,
        ];
    }
}
