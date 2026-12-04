<?php

namespace App\Http\Resources;

use App\Models\BtsBsc;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin BtsBsc
 */
class BtsBscResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        if (is_null($this->resource)) {
            return [];
        }

        return [
            'id' => $this->id,
            'nama' => $this->nama,
            'alamat' => $this->alamat,
            'status' => $this->status?->value ?? (string) $this->status,
            'monthly_visit_quota' => (int) ($this->monthly_visit_quota ?? 0),
        ];
    }
}
