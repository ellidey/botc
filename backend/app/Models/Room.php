<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Room extends Model
{
    use HasFactory, SoftDeletes;

    public const TYPE_PUBLIC = 'public';
    public const TYPE_PRIVATE = 'private';
    public const STATUS_WAIT_START = 'wait:start';
    public const STATUS_WAIT_FIRST_NIGHT = 'wait:first_night';
    public const STATUS_FIRST_NIGHT = 'night:1';
    private const DEFAULT_TABLE_SEAT_IDS = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12];
    private const MAX_TABLE_SEAT_ID = 20;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'identifier',
        'type',
        'status',
        'game_uuid',
        'timer_duration_seconds',
        'timer_started_at',
        'timer_ends_at',
        'timer_paused_at',
        'timer_remaining_seconds',
        'timer_pause_on_nominations',
        'table_state',
        'table_seat_ids',
        'seat_token_roles',
        'nomination_state',
        'marked_seat_id',
        'marked_seat_ids',
        'script_id',
        'script_version_id',
        'creator_id',
        'closed_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'table_state' => 'array',
            'nomination_state' => 'array',
            'timer_started_at' => 'datetime',
            'timer_ends_at' => 'datetime',
            'timer_paused_at' => 'datetime',
            'timer_pause_on_nominations' => 'boolean',
            'closed_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    /**
     * Unified table state with seat metadata.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getTableStateAttribute(mixed $value): array
    {
        return $this->normalizeTableState($value, self::DEFAULT_TABLE_SEAT_IDS);
    }

    /**
     * @param  mixed  $value
     */
    public function setTableStateAttribute(mixed $value): void
    {
        $this->writeNormalizedTableState($this->normalizeTableState($value));
    }

    public function getSetupOutsiderCountAttribute(): ?int
    {
        return array_column($this->table_state, 'setup_outsider_count')[0] ?? null;
    }

    public function hasSecretNomination(): bool
    {
        return (bool) ($this->nomination_state['process']['secret_ballot'] ?? false);
    }

    /** @param  list<array<string, mixed>>  $tableState */
    public function hideSecretDeadVotes(array $tableState, ?int $viewerSeatId = null): array
    {
        if (! $this->hasSecretNomination()) {
            return $tableState;
        }

        $spentBeforeVote = $this->nomination_state['dead_vote_used_seat_ids_snapshot'] ?? [];
        foreach ($tableState as &$seat) {
            if ($seat['id'] !== $viewerSeatId) {
                $seat['is_vote_used'] = in_array($seat['id'], $spentBeforeVote, true);
            }
        }
        unset($seat);

        return $tableState;
    }

    /**
     * Legacy accessor for seat ids list.
     *
     * @return array<int, int>
     */
    public function getTableSeatIdsAttribute(): array
    {
        return array_values(array_map(
            static fn (array $seat): int => (int) $seat['id'],
            $this->table_state,
        ));
    }

    /**
     * Legacy mutator for seat ids list.
     *
     * @param  mixed  $value
     */
    public function setTableSeatIdsAttribute(mixed $value): void
    {
        $seatIds = $this->normalizeSeatIds($value);
        $currentState = $this->normalizeTableState($this->attributes['table_state'] ?? null, self::DEFAULT_TABLE_SEAT_IDS);
        $seatsById = [];

        foreach ($currentState as $seat) {
            $seatId = (int) ($seat['id'] ?? 0);
            if ($seatId < 1) {
                continue;
            }

            $seatsById[$seatId] = $seat;
        }

        $nextState = [];
        foreach ($seatIds as $seatId) {
            if (isset($seatsById[$seatId])) {
                $nextState[] = $seatsById[$seatId];
                continue;
            }

            $nextState[] = [
                'id' => $seatId,
                'role_id' => null,
                'is_role_revealed' => false,
                'is_marked' => false,
                'is_dead' => false,
                'is_vote_used' => false,
            ];
        }

        $setupOutsiderCount = $this->setup_outsider_count;
        if ($nextState !== [] && $setupOutsiderCount !== null && array_column($nextState, 'setup_outsider_count') === []) {
            $nextState[0]['setup_outsider_count'] = $setupOutsiderCount;
        }
        $this->writeNormalizedTableState($nextState);
    }

    /**
     * Legacy accessor for distributed seat roles map.
     *
     * @return array<int, string>
     */
    public function getSeatTokenRolesAttribute(): array
    {
        $roles = [];

        foreach ($this->table_state as $seat) {
            $seatId = (int) ($seat['id'] ?? 0);
            $roleId = $this->normalizeRoleId($seat['role_id'] ?? null);
            if ($seatId < 1 || $roleId === null) {
                continue;
            }

            $roles[$seatId] = $roleId;
        }

        ksort($roles);

        return $roles;
    }

    /**
     * Legacy mutator for distributed seat roles map.
     *
     * @param  mixed  $value
     */
    public function setSeatTokenRolesAttribute(mixed $value): void
    {
        $roleMap = $this->normalizeSeatRoles($value);
        $state = $this->normalizeTableState($this->attributes['table_state'] ?? null, self::DEFAULT_TABLE_SEAT_IDS);

        foreach ($state as &$seat) {
            $seatId = (int) ($seat['id'] ?? 0);
            if ($seatId < 1) {
                continue;
            }

            $seat['role_id'] = $roleMap[$seatId] ?? null;
            $seat['is_role_revealed'] = array_key_exists($seatId, $roleMap);
        }
        unset($seat);

        $this->writeNormalizedTableState($state);
    }

    /**
     * Legacy accessor for marked seats.
     *
     * @return array<int, int>
     */
    public function getMarkedSeatIdsAttribute(): array
    {
        $markedSeatIds = [];

        foreach ($this->table_state as $seat) {
            $seatId = (int) ($seat['id'] ?? 0);
            $isMarked = (bool) ($seat['is_marked'] ?? false);
            if ($seatId < 1 || ! $isMarked) {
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
     * Legacy mutator for marked seats.
     *
     * @param  mixed  $value
     */
    public function setMarkedSeatIdsAttribute(mixed $value): void
    {
        $markSeatIds = $this->normalizeSeatIds($value);
        $markSeatId = $markSeatIds[0] ?? null;
        $state = $this->normalizeTableState($this->attributes['table_state'] ?? null, self::DEFAULT_TABLE_SEAT_IDS);
        $markedApplied = false;

        foreach ($state as &$seat) {
            $seatId = (int) ($seat['id'] ?? 0);
            if ($seatId < 1) {
                continue;
            }

            $isMarked = $markSeatId !== null && $seatId === $markSeatId && ! $markedApplied;
            $seat['is_marked'] = $isMarked;
            if ($isMarked) {
                $markedApplied = true;
            }
        }
        unset($seat);

        if ($markSeatId !== null && ! $markedApplied) {
            $state[] = [
                'id' => $markSeatId,
                'role_id' => null,
                'is_role_revealed' => false,
                'is_marked' => true,
                'is_dead' => false,
                'is_vote_used' => false,
            ];
        }

        $this->writeNormalizedTableState($state);
    }

    /**
     * Legacy accessor for single marked seat.
     */
    public function getMarkedSeatIdAttribute(): ?int
    {
        $markedSeatIds = $this->marked_seat_ids;
        return $markedSeatIds[0] ?? null;
    }

    /**
     * Legacy mutator for single marked seat.
     *
     * @param  mixed  $value
     */
    public function setMarkedSeatIdAttribute(mixed $value): void
    {
        $seatId = $this->normalizeSeatId($value);
        $this->setMarkedSeatIdsAttribute($seatId === null ? [] : [$seatId]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $state
     */
    private function writeNormalizedTableState(array $state): void
    {
        $normalizedState = $this->normalizeTableState($state);
        $encodedState = json_encode($normalizedState, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->attributes['table_state'] = $encodedState === false ? '[]' : $encodedState;
    }

    /**
     * @param  mixed  $value
     * @param  array<int, int>|null  $fallbackSeatIds
     * @return array<int, array<string, mixed>>
     */
    private function normalizeTableState(mixed $value, ?array $fallbackSeatIds = null): array
    {
        $decodedValue = $this->decodeJsonValue($value);
        $isMissingValue = $decodedValue === null;
        $seatsPayload = $decodedValue;

        if (is_array($seatsPayload) && array_key_exists('seats', $seatsPayload) && is_array($seatsPayload['seats'])) {
            $seatsPayload = $seatsPayload['seats'];
        }

        $normalizedSeatsById = [];
        if (is_array($seatsPayload)) {
            foreach ($seatsPayload as $key => $seatPayload) {
                $payload = is_array($seatPayload) ? $seatPayload : [];
                $seatId = $this->normalizeSeatId($payload['id'] ?? $payload['seat_id'] ?? $seatPayload ?? $key);
                if ($seatId === null) {
                    continue;
                }

                $normalizedRoleId = $this->normalizeRoleId($payload['role_id'] ?? $payload['role'] ?? null);

                $normalizedSeatsById[$seatId] = [
                    'id' => $seatId,
                    'role_id' => $normalizedRoleId,
                    'role_alignment' => in_array(strtolower(trim((string) ($payload['role_alignment'] ?? ''))), ['neutral', 'good', 'evil'], true)
                        ? strtolower(trim((string) $payload['role_alignment']))
                        : null,
                    'is_role_revealed' => (bool) ($payload['is_role_revealed'] ?? $payload['role_revealed'] ?? $payload['isRoleRevealed'] ?? ($normalizedRoleId !== null)),
                    'is_marked' => (bool) ($payload['is_marked'] ?? $payload['marked'] ?? $payload['isMarked'] ?? false),
                    'is_dead' => (bool) ($payload['is_dead'] ?? $payload['dead'] ?? $payload['isDead'] ?? false),
                    'is_vote_used' => (bool) ($payload['is_vote_used'] ?? $payload['vote_used'] ?? $payload['isVoteUsed'] ?? false),
                    'grimoire_revealed' => (bool) ($payload['grimoire_revealed'] ?? false),
                    'grimoire_role_revealed' => (bool) ($payload['grimoire_role_revealed'] ?? false),
                    'victory_presentation_dismissed' => (bool) ($payload['victory_presentation_dismissed'] ?? false),
                    'reminder_tokens' => $this->normalizeReminderTokens($payload['reminder_tokens'] ?? []),
                ];
                if (isset($payload['setup_outsider_count'])) {
                    $normalizedSeatsById[$seatId]['setup_outsider_count'] = (int) $payload['setup_outsider_count'];
                }
            }
        }

        if ($normalizedSeatsById === [] && $fallbackSeatIds !== null && $isMissingValue) {
            foreach ($this->normalizeSeatIds($fallbackSeatIds) as $seatId) {
                $normalizedSeatsById[$seatId] = [
                    'id' => $seatId,
                    'role_id' => null,
                    'is_role_revealed' => false,
                    'is_marked' => false,
                    'is_dead' => false,
                    'is_vote_used' => false,
                    'grimoire_revealed' => false,
                    'grimoire_role_revealed' => false,
                    'victory_presentation_dismissed' => false,
                    'reminder_tokens' => [],
                ];
            }
        }

        if ($normalizedSeatsById === []) {
            return [];
        }

        $normalizedSeats = array_values($normalizedSeatsById);
        $markedSeatApplied = false;

        foreach ($normalizedSeats as &$seat) {
            if (! $seat['is_marked']) {
                continue;
            }

            if ($markedSeatApplied) {
                $seat['is_marked'] = false;
                continue;
            }

            $markedSeatApplied = true;
        }
        unset($seat);

        return $normalizedSeats;
    }

    /**
     * @return array<int, array{id: string, label: string, role_id: ?string}>
     */
    private function normalizeReminderTokens(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $tokens = [];
        foreach ($value as $index => $token) {
            if (is_string($token)) {
                $label = trim($token);
                $roleId = null;
                $id = $label === '' ? '' : 'legacy:'.$label;
            } elseif (is_array($token)) {
                $label = trim((string) ($token['label'] ?? ''));
                $roleId = isset($token['role_id']) ? trim((string) $token['role_id']) : null;
                $roleId = $roleId === '' ? null : $roleId;
                $id = trim((string) ($token['id'] ?? ''));
                if ($id === '' && $label !== '') {
                    $id = ($roleId ?? 'custom:'.$label).':'.$index;
                }
            } else {
                continue;
            }

            $label = mb_substr($label, 0, 60);
            if ($label === '') {
                continue;
            }

            $tokens[] = [
                'id' => mb_substr($id, 0, 160),
                'label' => $label,
                'role_id' => $roleId,
            ];
        }

        return $tokens;
    }

    /**
     * @param  mixed  $value
     * @return array<int, int>
     */
    private function normalizeSeatIds(mixed $value): array
    {
        $decodedValue = $this->decodeJsonValue($value);
        if (! is_array($decodedValue)) {
            return [];
        }

        $seatItems = $decodedValue;
        if (array_key_exists('seats', $seatItems) && is_array($seatItems['seats'])) {
            $seatItems = $seatItems['seats'];
        }

        $normalizedSeatIds = [];
        foreach ($seatItems as $key => $seatValue) {
            $seatId = null;

            if (is_array($seatValue)) {
                $seatId = $this->normalizeSeatId($seatValue['id'] ?? $seatValue['seat_id'] ?? $key);
            } else {
                $seatId = $this->normalizeSeatId($seatValue);
            }

            if ($seatId === null) {
                continue;
            }

            $normalizedSeatIds[$seatId] = $seatId;
        }

        if ($normalizedSeatIds === []) {
            return [];
        }

        return array_values($normalizedSeatIds);
    }

    /**
     * @param  mixed  $value
     * @return array<int, string>
     */
    private function normalizeSeatRoles(mixed $value): array
    {
        $decodedValue = $this->decodeJsonValue($value);
        if (! is_array($decodedValue)) {
            return [];
        }

        $normalizedRoles = [];
        if (array_key_exists('seats', $decodedValue) && is_array($decodedValue['seats'])) {
            foreach ($decodedValue['seats'] as $seatPayload) {
                if (! is_array($seatPayload)) {
                    continue;
                }

                $seatId = $this->normalizeSeatId($seatPayload['id'] ?? $seatPayload['seat_id'] ?? null);
                $roleId = $this->normalizeRoleId($seatPayload['role_id'] ?? $seatPayload['role'] ?? null);
                if ($seatId === null || $roleId === null) {
                    continue;
                }

                $normalizedRoles[$seatId] = $roleId;
            }
        } else {
            foreach ($decodedValue as $seatKey => $roleValue) {
                $seatId = $this->normalizeSeatId($seatKey);
                $roleId = $this->normalizeRoleId($roleValue);
                if ($seatId === null || $roleId === null) {
                    continue;
                }

                $normalizedRoles[$seatId] = $roleId;
            }
        }

        if ($normalizedRoles === []) {
            return [];
        }

        ksort($normalizedRoles);

        return $normalizedRoles;
    }

    /**
     * @param  mixed  $value
     */
    private function normalizeSeatId(mixed $value): ?int
    {
        $rawValue = strtolower(trim((string) $value));
        if ($rawValue === '') {
            return null;
        }

        if (preg_match('/^seat[-_\s]?(\d+)$/', $rawValue, $matches) === 1) {
            $seatId = (int) $matches[1];
            return $seatId >= 1 && $seatId <= self::MAX_TABLE_SEAT_ID ? $seatId : null;
        }

        if (! is_numeric($rawValue)) {
            return null;
        }

        $seatId = (int) $rawValue;
        return $seatId >= 1 && $seatId <= self::MAX_TABLE_SEAT_ID ? $seatId : null;
    }

    /**
     * @param  mixed  $value
     */
    private function normalizeRoleId(mixed $value): ?string
    {
        $normalized = trim((string) $value);
        return $normalized === '' ? null : $normalized;
    }

    /**
     * @param  mixed  $value
     */
    private function decodeJsonValue(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $decoded = json_decode($value, true);
        return json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
    }

    /**
     * Room creator.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    /**
     * Linked game script.
     */
    public function script(): BelongsTo
    {
        return $this->belongsTo(Script::class, 'script_id');
    }

    public function scriptVersion(): BelongsTo
    {
        return $this->belongsTo(ScriptVersion::class, 'script_version_id');
    }

    /**
     * Selected fabled legends for this room.
     */
    public function fabled(): BelongsToMany
    {
        return $this->belongsToMany(Fabled::class, 'fabled_room')
            ->withPivot('position')
            ->orderBy('fabled_room.position');
    }

    /**
     * Users currently seated in this room.
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'room_id');
    }

    public function storytellers(): HasMany
    {
        return $this->users()->where('table_seat', 'storyteller');
    }

    /**
     * Messages sent in this room.
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'room_id');
    }

    /**
     * Night information entries stored for this room.
     */
    public function nightInfos(): HasMany
    {
        return $this->hasMany(NightInfo::class, 'room_id');
    }
}
