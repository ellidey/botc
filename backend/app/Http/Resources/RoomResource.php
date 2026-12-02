<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RoomResource extends JsonResource
{
    /**
     * @return array<int, array<string, mixed>>
     */
    private function serializeFabledPayload(): array
    {
        if (! $this->relationLoaded('fabled')) {
            return [];
        }

        return $this->fabled
            ->map(static fn ($fabled): array => [
                'id' => (int) $fabled->id,
                'name' => trim((string) $fabled->name),
                'image' => is_string($fabled->image) && trim($fabled->image) !== '' ? trim($fabled->image) : null,
                'description' => trim((string) ($fabled->description ?? '')),
                'type' => trim((string) $fabled->type),
            ])
            ->values()
            ->all();
    }

    /**
     * Normalize room table_state payload.
     *
     * @param  mixed  $value
     * @return array<int, array<string, mixed>>
     */
    private function normalizeTableState(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $value = $decoded;
            }
        }

        if (is_array($value) && array_key_exists('seats', $value) && is_array($value['seats'])) {
            $value = $value['seats'];
        }

        if (!is_array($value)) {
            return [];
        }

        $seatsById = [];

        foreach ($value as $seatPayload) {
            if (is_array($seatPayload)) {
                $seatId = is_numeric($seatPayload['id'] ?? null) ? (int) $seatPayload['id'] : 0;
                $roleId = trim((string) ($seatPayload['role_id'] ?? $seatPayload['role'] ?? ''));
                $isRoleRevealed = (bool) ($seatPayload['is_role_revealed'] ?? $seatPayload['role_revealed'] ?? ($roleId !== ''));
                $isMarked = (bool) ($seatPayload['is_marked'] ?? $seatPayload['marked'] ?? false);
                $isDead = (bool) ($seatPayload['is_dead'] ?? $seatPayload['dead'] ?? false);
            } else {
                $seatId = is_numeric($seatPayload) ? (int) $seatPayload : 0;
                $roleId = '';
                $isRoleRevealed = false;
                $isMarked = false;
                $isDead = false;
            }

            if ($seatId < 1 || $seatId > 20) {
                continue;
            }

            $seatsById[$seatId] = [
                'id' => $seatId,
                'role_id' => $roleId !== '' ? $roleId : null,
                'role_alignment' => in_array(strtolower(trim((string) ($seatPayload['role_alignment'] ?? ''))), ['neutral', 'good', 'evil'], true)
                    ? strtolower(trim((string) $seatPayload['role_alignment']))
                    : null,
                'is_role_revealed' => $isRoleRevealed,
                'is_marked' => $isMarked,
                'is_dead' => $isDead,
            ];
        }

        if ($seatsById === []) {
            return [];
        }

        $seats = array_values($seatsById);
        $markedApplied = false;

        foreach ($seats as &$seat) {
            if (! $seat['is_marked']) {
                continue;
            }

            if ($markedApplied) {
                $seat['is_marked'] = false;
                continue;
            }

            $markedApplied = true;
        }
        unset($seat);

        return $seats;
    }

    /**
     * @param  array<int, array<string, mixed>>  $tableState
     * @return array<int, int>
     */
    private function tableSeatIdsFromState(array $tableState): array
    {
        $seatIds = [];

        foreach ($tableState as $seat) {
            $seatId = is_numeric($seat['id'] ?? null) ? (int) $seat['id'] : 0;
            if ($seatId < 1 || $seatId > 20) {
                continue;
            }

            $seatIds[$seatId] = $seatId;
        }

        if ($seatIds === []) {
            return [];
        }

        return array_values($seatIds);
    }

    /**
     * @param  array<int, array<string, mixed>>  $tableState
     * @return array<int, string>
     */
    private function seatTokenRolesFromState(array $tableState): array
    {
        $seatTokenRoles = [];

        foreach ($tableState as $seat) {
            $seatId = is_numeric($seat['id'] ?? null) ? (int) $seat['id'] : 0;
            $roleId = trim((string) ($seat['role_id'] ?? ''));
            if ($seatId < 1 || $seatId > 20 || $roleId === '') {
                continue;
            }

            $seatTokenRoles[$seatId] = $roleId;
        }

        if ($seatTokenRoles === []) {
            return [];
        }

        ksort($seatTokenRoles);

        return $seatTokenRoles;
    }

    /**
     * @param  array<int, array<string, mixed>>  $tableState
     * @return array<int, int>
     */
    private function markedSeatIdsFromState(array $tableState): array
    {
        $markedSeatIds = [];

        foreach ($tableState as $seat) {
            $seatId = is_numeric($seat['id'] ?? null) ? (int) $seat['id'] : 0;
            $isMarked = (bool) ($seat['is_marked'] ?? false);
            if ($seatId < 1 || $seatId > 20 || ! $isMarked) {
                continue;
            }

            $markedSeatIds[$seatId] = $seatId;
        }

        if ($markedSeatIds === []) {
            return [];
        }

        ksort($markedSeatIds);

        return [array_values($markedSeatIds)[0]];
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
        $tableState = $this->normalizeTableState($this->table_state);
        $tableSeatIds = $this->tableSeatIdsFromState($tableState);
        $seatTokenRoles = $this->seatTokenRolesFromState($tableState);
        $markedSeatIds = $this->markedSeatIdsFromState($tableState);

        $script = $this->script;
        $scriptVersion = $this->scriptVersion;
        $scriptSource = $scriptVersion ?? $script;
        $scriptPayload = null;

        if ($script !== null) {
            $scriptPayload = [
                'id' => (int) $script->id,
                'name' => $scriptSource->name,
                'image' => $scriptSource->image,
                'description' => $scriptSource->description,
                'color' => $scriptSource->color,
                'version_id' => $scriptVersion?->id,
                'version' => $scriptVersion?->version,
            ];

            if ($scriptVersion !== null) {
                $scriptPayload['json'] = $scriptVersion->expandedJson();
            } elseif (array_key_exists('json', $script->getAttributes())) {
                $scriptPayload['json'] = $script->expandedJson();
            }
        }

        return [
            'id' => $this->id,
            'identifier' => $this->identifier,
            'type' => $this->type,
            'status' => $this->status,
            'game_uuid' => $this->game_uuid,
            'table_state' => $tableState,
            'table_seat_ids' => $tableSeatIds,
            'seat_token_roles' => $seatTokenRoles,
            'marked_seat_id' => $markedSeatIds[0] ?? null,
            'marked_seat_ids' => $markedSeatIds,
            'script_id' => $this->script_id,
            'script_version_id' => $this->script_version_id,
            'script' => $scriptPayload,
            'fabled' => $this->serializeFabledPayload(),
            'timer' => $this->serializeTimerPayload(),
            'creator' => [
                'id' => $this->creator?->id,
                'name' => $this->creator?->name,
                'avatar' => $this->creator?->avatar,
            ],
            'players_count' => (int) ($this->players_count ?? 0),
            'spectators_count' => (int) ($this->spectators_count ?? 0),
            'closed_at' => $this->closed_at,
            'deleted_at' => $this->deleted_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
