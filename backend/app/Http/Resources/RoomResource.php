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
     * @return array<string, mixed>
     */
    private function serializeTimerPayload(): array
    {
        $durationSeconds = is_numeric($this->timer_duration_seconds ?? null)
            ? max(0, (int) $this->timer_duration_seconds)
            : null;
        $pauseOnNominations = (bool) ($this->timer_pause_on_nominations ?? false);
        $startedAt = $this->timer_started_at;
        $endsAt = $this->timer_ends_at;
        $pausedAt = $this->timer_paused_at;
        $storedRemainingSeconds = is_numeric($this->timer_remaining_seconds ?? null)
            ? max(0, (int) $this->timer_remaining_seconds)
            : null;

        $status = 'idle';
        $remainingSeconds = null;

        if ($pausedAt !== null && $storedRemainingSeconds !== null) {
            $status = 'paused';
            $remainingSeconds = $storedRemainingSeconds;
        } elseif ($endsAt !== null && $durationSeconds !== null) {
            $status = 'running';
            $remainingSeconds = max(0, (int) now()->diffInSeconds($endsAt, false));
        }

        return [
            'status' => $status,
            'is_active' => $status !== 'idle',
            'duration_seconds' => $durationSeconds,
            'remaining_seconds' => $remainingSeconds,
            'pause_on_nominations' => $pauseOnNominations,
            'started_at' => $startedAt?->toIso8601String(),
            'ends_at' => $endsAt?->toIso8601String(),
            'paused_at' => $pausedAt?->toIso8601String(),
            'server_now' => now()->toIso8601String(),
        ];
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
                'description' => $script->description,
                'color' => $script->color,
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
            'timer' => $this->serializeTimerPayload(),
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
