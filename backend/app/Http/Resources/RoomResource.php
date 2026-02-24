<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RoomResource extends JsonResource
{
    /**
     * Normalize room chairs payload to an array of seat ids.
     *
     * @param  mixed  $value
     * @return array<int, int>
     */
    private function normalizeTableSeatIds(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $value = $decoded;
            }
        }

        if (!is_array($value)) {
            return range(1, 12);
        }

        $seatIds = [];

        foreach ($value as $seatId) {
            $parsed = is_numeric($seatId) ? (int) $seatId : 0;
            if ($parsed < 1 || $parsed > 20) {
                continue;
            }

            $seatIds[$parsed] = $parsed;
        }

        if ($seatIds === []) {
            return [];
        }

        ksort($seatIds);

        return array_values($seatIds);
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $script = $this->script;
        $scriptPayload = null;

        if ($script !== null) {
            $scriptPayload = [
                'id' => $script->id,
                'name' => $script->name,
                'image' => $script->image,
            ];

            if (array_key_exists('json', $script->getAttributes())) {
                $scriptPayload['json'] = $script->json;
            }
        }

        return [
            'id' => $this->id,
            'identifier' => $this->identifier,
            'type' => $this->type,
            'status' => $this->status,
            'table_seat_ids' => $this->normalizeTableSeatIds($this->table_seat_ids),
            'script_id' => $this->script_id,
            'script' => $scriptPayload,
            'creator' => [
                'id' => $this->creator?->id,
                'name' => $this->creator?->name,
                'avatar' => $this->creator?->avatar,
            ],
            'closed_at' => $this->closed_at,
            'deleted_at' => $this->deleted_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
