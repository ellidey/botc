<?php

namespace App\Services;

use App\Events\RoomPresence\RoomEventMessage;
use App\Events\RoomPresence\RoomNightInfoSent;
use App\Events\RoomPresence\RoomCommonMessageSent;
use App\Events\RoomPresence\RoomMessageSynced;
use App\Events\RoomPresence\RoomNominationUpdated;
use App\Events\RoomPresence\RoomPrivateMessageSent;
use App\Events\RoomPresence\RoomPrivateMessageSynced;
use App\Events\RoomPresence\RoomPresenceSynced;
use App\Events\RoomPresence\RoomGrimoireCleared;
use App\Events\RoomPresence\RoomHandRaisedUpdated;
use App\Events\RoomPresence\RoomScriptUpdated;
use App\Events\RoomPresence\RoomSeatJoined;
use App\Events\RoomPresence\RoomSeatLeft;
use App\Events\RoomPresence\RoomTableJoined;
use App\Events\RoomPresence\RoomTableLeft;
use App\Events\RoomPresence\RoomTimerUpdated;
use App\Events\RoomPresence\RoomVoiceReturnRequested;
use App\Models\Fabled;
use App\Models\Room;
use App\Models\User;

class RoomPresenceBroadcaster
{
    private const DEFAULT_TABLE_SEAT_IDS = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12];
    private const MESSAGE_SYNC_CHUNK_MAX_BYTES = 8_000;
    private const MESSAGE_SYNC_CHUNK_MAX_MESSAGES = 25;

    /**
     * Broadcast user table join event with full room member snapshot.
     */
    public function broadcastTableJoin(User $actor, Room $room): void
    {
        $this->dispatch($room, 'table-joined', $this->memberPayload($actor));
    }

    /**
     * Broadcast user table leave event with full room member snapshot.
     */
    public function broadcastTableLeave(
        User $actor,
        Room $room,
        ?string $seatBeforeLeave = null,
    ): void
    {
        $payload = $this->memberPayload($actor);

        if ($seatBeforeLeave !== null) {
            $payload['table_seat'] = $seatBeforeLeave;
        }

        $this->dispatch($room, 'table-left', $payload);
    }

    /**
     * Broadcast user seat join event with full room member snapshot.
     */
    public function broadcastSeatJoin(User $actor, Room $room, string $seat): void
    {
        $this->dispatch($room, 'seat-joined', $this->memberPayloadWithSeat($actor, $seat));
    }

    /**
     * Broadcast user seat leave event with full room member snapshot.
     */
    public function broadcastSeatLeave(User $actor, Room $room, string $seat): void
    {
        $this->dispatch($room, 'seat-left', $this->memberPayloadWithSeat($actor, $seat));
    }

    /**
     * Broadcast full snapshot for synchronization.
     */
    public function broadcastSync(Room $room, ?User $actor = null, ?array $roleDeal = null): void
    {
        $this->dispatch($room, 'sync', $actor ? $this->memberPayload($actor) : null, $roleDeal);
    }

    /**
     * Broadcast table chat event message.
     *
     * @param  array<string, mixed>  $message
     */
    public function broadcastTableMessage(Room $room, array $message): void
    {
        $freshRoom = Room::query()
            ->select(['id', 'identifier'])
            ->find($room->id);

        if ($freshRoom === null) {
            return;
        }

        event(new RoomEventMessage(
            roomId: $freshRoom->id,
            identifier: (string) $freshRoom->identifier,
            message: $message,
        ));
    }

    /**
     * Broadcast common room chat message.
     *
     * @param  array<string, mixed>  $message
     */
    public function broadcastCommonMessage(Room $room, array $message): void
    {
        $freshRoom = Room::query()
            ->select(['id', 'identifier'])
            ->find($room->id);

        if ($freshRoom === null) {
            return;
        }

        event(new RoomCommonMessageSent(
            roomId: $freshRoom->id,
            identifier: (string) $freshRoom->identifier,
            message: $message,
        ));
    }

    /**
     * Broadcast room script change.
     *
     * @param  array<string, mixed>|null  $script
     */
    public function broadcastScriptUpdated(Room $room, ?array $script): void
    {
        $freshRoom = Room::query()
            ->select(['id', 'identifier'])
            ->find($room->id);

        if ($freshRoom === null) {
            return;
        }

        event(new RoomScriptUpdated(
            roomId: $freshRoom->id,
            identifier: (string) $freshRoom->identifier,
            script: $script,
        ));
    }

    /**
     * Broadcast room timer state change.
     *
     * @param  array<string, mixed>  $timer
     */
    public function broadcastTimerUpdated(Room $room, array $timer): void
    {
        $freshRoom = Room::query()
            ->select(['id', 'identifier'])
            ->find($room->id);

        if ($freshRoom === null) {
            return;
        }

        event(new RoomTimerUpdated(
            roomId: $freshRoom->id,
            identifier: (string) $freshRoom->identifier,
            timer: $timer,
        ));
    }

    /**
     * Broadcast room nomination state change.
     *
     * @param  array<string, mixed>|null  $nomination
     */
    public function broadcastNominationUpdated(
        Room $room,
        ?array $nomination,
        bool $includeTableState = true,
        ?array $privateRecipients = null,
    ): void
    {
        $freshRoom = Room::query()
            ->select(['id', 'identifier', 'table_state', 'nomination_state'])
            ->find($room->id);

        if ($freshRoom === null) {
            return;
        }

        event(new RoomNominationUpdated(
            roomId: $freshRoom->id,
            identifier: (string) $freshRoom->identifier,
            nomination: $nomination,
            markedSeatId: is_numeric($freshRoom->marked_seat_id) ? (int) $freshRoom->marked_seat_id : null,
            markedSeatIds: is_array($freshRoom->marked_seat_ids) ? array_values($freshRoom->marked_seat_ids) : [],
            tableState: $includeTableState
                ? $freshRoom->hideSecretDeadVotes($this->normalizeRoomTableState($freshRoom->table_state)) : null,
            privateRecipients: $privateRecipients,
        ));
    }

    public function broadcastVoiceReturnRequested(Room $room): void
    {
        $freshRoom = Room::query()->select(['id', 'identifier'])->find($room->id);
        if ($freshRoom === null) {
            return;
        }

        event(new RoomVoiceReturnRequested(
            roomId: (int) $freshRoom->id,
            identifier: (string) $freshRoom->identifier,
        ));
    }

    /**
     * Broadcast grimoire reset event.
     */
    public function broadcastGrimoireCleared(Room $room, string $status): void
    {
        $freshRoom = Room::query()
            ->with(['fabled:id,name,image,description,type'])
            ->select(['id', 'identifier', 'status', 'game_uuid', 'table_state'])
            ->find($room->id);

        if ($freshRoom === null) {
            return;
        }

        event(new RoomGrimoireCleared(
            roomId: $freshRoom->id,
            identifier: (string) $freshRoom->identifier,
            status: (string) ($freshRoom->status ?? $status),
            gameUuid: $this->normalizeGameUuid($freshRoom->game_uuid),
            nomination: null,
            tableState: $this->normalizeRoomTableState($freshRoom->table_state),
            markedSeatId: is_numeric($freshRoom->marked_seat_id) ? (int) $freshRoom->marked_seat_id : null,
            markedSeatIds: is_array($freshRoom->marked_seat_ids) ? array_values($freshRoom->marked_seat_ids) : [],
            seatTokenRoles: $this->normalizeRoomSeatTokenRoles($freshRoom->seat_token_roles),
        ));
    }

    /**
     * Broadcast user hand raised state change inside room.
     */
    public function broadcastHandRaisedUpdated(Room $room, User $user, bool $handRaised): void
    {
        $freshRoom = Room::query()
            ->select(['id', 'identifier', 'nomination_state'])
            ->find($room->id);

        if ($freshRoom === null || $user->id === null) {
            return;
        }

        $privateRecipients = null;
        if ($freshRoom->hasSecretNomination()) {
            $storytellerIds = $freshRoom->storytellers()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
            $privateRecipients = array_values(array_unique([(int) $user->id, ...$storytellerIds]));
        }

        event(new RoomHandRaisedUpdated(
            roomId: $freshRoom->id,
            identifier: (string) $freshRoom->identifier,
            userId: (int) $user->id,
            handRaised: $handRaised,
            privateRecipients: $privateRecipients,
        ));
    }

    /**
     * Broadcast private room chat message to selected users.
     *
     * @param  array<string, mixed>  $message
     * @param  array<int, int>  $userIds
     */
    public function broadcastPrivateMessage(Room $room, array $message, array $userIds): void
    {
        $freshRoom = Room::query()
            ->select(['id', 'identifier'])
            ->find($room->id);

        if ($freshRoom === null) {
            return;
        }

        event(new RoomPrivateMessageSent(
            roomId: $freshRoom->id,
            identifier: (string) $freshRoom->identifier,
            userIds: $userIds,
            message: $message,
        ));
    }

    /**
     * Broadcast night information to a single room participant.
     *
     * @param  array<string, mixed>  $nightInfo
     */
    public function broadcastNightInfo(Room $room, int $userId, array $nightInfo): void
    {
        $freshRoom = Room::query()
            ->select(['id', 'identifier', 'status'])
            ->find($room->id);

        if ($freshRoom === null || $userId < 1) {
            return;
        }

        $roomStatus = strtolower(trim((string) ($freshRoom->status ?? '')));
        if (! str_starts_with($roomStatus, 'night:')) {
            return;
        }

        event(new RoomNightInfoSent(
            userId: $userId,
            roomId: $freshRoom->id,
            identifier: (string) $freshRoom->identifier,
            nightInfo: $nightInfo,
        ));
    }

    /**
     * Broadcast full room message history to all connected members.
     *
     * @param  array<int, array<string, mixed>>  $messages
     */
    public function broadcastMessageSync(Room $room, array $messages): void
    {
        $freshRoom = Room::query()
            ->select(['id', 'identifier'])
            ->find($room->id);

        if ($freshRoom === null) {
            return;
        }

        foreach ($this->chunkMessageSyncPayload($messages) as $messageChunk) {
            event(new RoomMessageSynced(
                roomId: $freshRoom->id,
                identifier: (string) $freshRoom->identifier,
                messages: $messageChunk,
            ));
        }
    }

    /**
     * Broadcast private direct-message history sync to a single user.
     *
     * @param  array<int, array<string, mixed>>  $messages
     */
    public function broadcastPrivateMessageSync(Room $room, User $user, array $messages): void
    {
        $freshRoom = Room::query()
            ->select(['id', 'identifier'])
            ->find($room->id);

        if ($freshRoom === null || $user->id === null) {
            return;
        }

        foreach ($this->chunkMessageSyncPayload($messages) as $messageChunk) {
            event(new RoomPrivateMessageSynced(
                userId: (int) $user->id,
                roomId: $freshRoom->id,
                identifier: (string) $freshRoom->identifier,
                messages: $messageChunk,
            ));
        }
    }

    /**
     * Build current room members snapshot.
     *
     * @return array<int, array<string, mixed>>
     */
    public function membersSnapshot(Room $room, ?User $viewer = null): array
    {
        $hideHands = $room->hasSecretNomination() && $viewer?->table_seat !== 'storyteller';
        return User::query()
            ->where('room_id', $room->id)
            ->orderByRaw("CASE WHEN table_seat = 'storyteller' THEN 0 ELSE 1 END")
            ->orderBy('table_seat')
            ->orderBy('id')
            ->get()
            ->map(function (User $user) use ($hideHands, $viewer): array {
                $member = $this->memberPayload($user);
                if ($hideHands && $user->id !== $viewer?->id) {
                    unset($member['hand_raised']);
                }

                return $member;
            })
            ->values()
            ->all();
    }

    /**
     * Broadcast room presence payload.
     *
     * @param  array<string, mixed>|null  $member
     */
    private function dispatch(Room $room, string $eventType, ?array $member, ?array $roleDeal = null): void
    {
        $freshRoom = Room::query()
            ->select(['id', 'identifier', 'status', 'game_uuid', 'table_state', 'nomination_state'])
            ->find($room->id);

        if ($freshRoom === null) {
            return;
        }

        $members = $this->membersSnapshot($freshRoom);
        if ($freshRoom->hasSecretNomination()) {
            unset($member['hand_raised']);
        }
        $event = match ($eventType) {
            'table-joined' => new RoomTableJoined(
                roomId: $freshRoom->id,
                identifier: (string) $freshRoom->identifier,
                player: $member ?? [],
            ),
            'table-left' => new RoomTableLeft(
                roomId: $freshRoom->id,
                identifier: (string) $freshRoom->identifier,
                player: $member ?? [],
            ),
            'seat-joined' => new RoomSeatJoined(
                roomId: $freshRoom->id,
                identifier: (string) $freshRoom->identifier,
                playerId: (int) ($member['id'] ?? 0),
                seat: (string) ($member['table_seat'] ?? ''),
            ),
            'seat-left' => new RoomSeatLeft(
                roomId: $freshRoom->id,
                identifier: (string) $freshRoom->identifier,
                playerId: (int) ($member['id'] ?? 0),
                seat: (string) ($member['table_seat'] ?? ''),
            ),
            default => new RoomPresenceSynced(
                roomId: $freshRoom->id,
                identifier: (string) $freshRoom->identifier,
                status: (string) ($freshRoom->status ?? Room::STATUS_WAIT_START),
                gameUuid: $this->normalizeGameUuid($freshRoom->game_uuid),
                members: $members,
                tableState: $freshRoom->hideSecretDeadVotes($this->normalizeRoomTableState($freshRoom->table_state)),
                tableSeatIds: $this->normalizeRoomSeatIds($freshRoom->table_seat_ids),
                seatTokenRoles: $this->normalizeRoomSeatTokenRoles($freshRoom->seat_token_roles),
                fabled: $this->serializeRoomFabledPayload($freshRoom),
                updatedMember: $member,
                roleDeal: $roleDeal,
            ),
        };

        event($event);
    }

    /**
     * Convert user to room member payload.
     *
     * @return array<string, mixed>
     */
    private function memberPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'avatar' => $user->avatar,
            'table_seat' => $user->table_seat,
            'hand_raised' => (bool) ($user->hand_raised ?? false),
        ];
    }

    /**
     * Convert user to room member payload and override seat value.
     *
     * @return array<string, mixed>
     */
    private function memberPayloadWithSeat(User $user, string $seat): array
    {
        $payload = $this->memberPayload($user);
        $payload['table_seat'] = $seat;

        return $payload;
    }

    /**
     * Normalize room chair configuration for frontend payload.
     *
     * @param  mixed  $value
     * @return array<int, int>
     */
    private function normalizeRoomSeatIds(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $value = $decoded;
            }
        }

        if (!is_array($value)) {
            return self::DEFAULT_TABLE_SEAT_IDS;
        }

        $uniqueSeatIds = [];

        foreach ($value as $seatId) {
            $parsedSeatId = is_numeric($seatId) ? (int) $seatId : 0;
            if ($parsedSeatId < 1 || $parsedSeatId > 20) {
                continue;
            }

            $uniqueSeatIds[$parsedSeatId] = $parsedSeatId;
        }

        if ($uniqueSeatIds === []) {
            return [];
        }

        return array_values($uniqueSeatIds);
    }

    /**
     * Normalize room seat token roles map for frontend payload.
     *
     * @param  mixed  $value
     * @return array<int, string>
     */
    private function normalizeRoomSeatTokenRoles(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $value = $decoded;
            }
        }

        if (! is_array($value)) {
            return [];
        }

        $normalizedMap = [];
        foreach ($value as $seatKey => $roleId) {
            $parsedSeatId = is_numeric($seatKey) ? (int) $seatKey : 0;
            if ($parsedSeatId < 1 || $parsedSeatId > 20) {
                continue;
            }

            $normalizedRoleId = trim((string) $roleId);
            if ($normalizedRoleId === '') {
                continue;
            }

            $normalizedMap[$parsedSeatId] = $normalizedRoleId;
        }

        if ($normalizedMap === []) {
            return [];
        }

        ksort($normalizedMap);
        return $normalizedMap;
    }

    /**
     * Expose only the public Banshee vote state, not the table's reminder tokens.
     *
     * @param  array<string, mixed>  $seatPayload
     */
    private function isBansheeWithAbility(array $seatPayload): bool
    {
        if (strtolower(trim((string) ($seatPayload['role_id'] ?? $seatPayload['role'] ?? ''))) !== 'banshee') {
            return false;
        }

        foreach (is_array($seatPayload['reminder_tokens'] ?? null) ? $seatPayload['reminder_tokens'] : [] as $token) {
            if (is_array($token) && mb_strtolower(trim((string) ($token['label'] ?? ''))) === 'есть способность') {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalize unified room table state payload.
     *
     * @param  mixed  $value
     * @return array<int, array<string, mixed>>
     */
    private function normalizeRoomTableState(mixed $value): array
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

        if (! is_array($value)) {
            return [];
        }

        $grimoireRevealedAll = collect($value)->contains(
            static fn (array $seat): bool => (bool) ($seat['grimoire_revealed'] ?? false),
        );
        $normalizedBySeatId = [];
        foreach ($value as $seatPayload) {
            if (is_array($seatPayload)) {
                $seatId = is_numeric($seatPayload['id'] ?? null) ? (int) $seatPayload['id'] : 0;
                $roleId = trim((string) ($seatPayload['role_id'] ?? $seatPayload['role'] ?? ''));
                $isRoleRevealed = (bool) ($seatPayload['is_role_revealed'] ?? $seatPayload['role_revealed'] ?? ($roleId !== ''));
                $isMarked = (bool) ($seatPayload['is_marked'] ?? $seatPayload['marked'] ?? false);
                $isDead = (bool) ($seatPayload['is_dead'] ?? $seatPayload['dead'] ?? false);
                $isVoteUsed = (bool) ($seatPayload['is_vote_used'] ?? $seatPayload['vote_used'] ?? false);
                $grimoireRevealed = (bool) ($seatPayload['grimoire_revealed'] ?? false);
                $grimoireRoleRevealed = (bool) ($seatPayload['grimoire_role_revealed'] ?? false);
                $victoryPresentationDismissed = (bool) ($seatPayload['victory_presentation_dismissed'] ?? false);
                $hasDrunkReminder = collect($seatPayload['reminder_tokens'] ?? [])->contains(static function ($token): bool {
                    if (! is_array($token)) {
                        return false;
                    }

                    return strtolower(trim((string) ($token['role_id'] ?? ''))) === 'drunk'
                        || \Illuminate\Support\Str::lower(trim((string) ($token['label'] ?? ''))) === 'пьяница';
                });
                if (($grimoireRevealedAll || $grimoireRoleRevealed) && $hasDrunkReminder) {
                    $roleId = 'drunk';
                    $isRoleRevealed = true;
                }
            } else {
                $seatId = is_numeric($seatPayload) ? (int) $seatPayload : 0;
                $roleId = '';
                $isRoleRevealed = false;
                $isMarked = false;
                $isDead = false;
                $isVoteUsed = false;
                $grimoireRevealed = false;
                $grimoireRoleRevealed = false;
                $victoryPresentationDismissed = false;
            }

            if ($seatId < 1 || $seatId > 20) {
                continue;
            }

            $normalizedBySeatId[$seatId] = [
                'id' => $seatId,
                'role_id' => $roleId !== '' ? $roleId : null,
                    'role_alignment' => in_array(strtolower(trim((string) ($seatPayload['role_alignment'] ?? ''))), ['neutral', 'good', 'evil'], true)
                        ? strtolower(trim((string) $seatPayload['role_alignment']))
                        : null,
                'is_role_revealed' => $isRoleRevealed,
                'is_marked' => $isMarked,
                'is_dead' => $isDead,
                'is_vote_used' => $isVoteUsed,
                'has_banshee_ability' => $this->isBansheeWithAbility($seatPayload),
                'grimoire_revealed' => $grimoireRevealed,
                'grimoire_role_revealed' => $grimoireRoleRevealed,
                'victory_presentation_dismissed' => $victoryPresentationDismissed,
            ];
        }

        if ($normalizedBySeatId === []) {
            return [];
        }

        $normalized = array_values($normalizedBySeatId);
        $markedApplied = false;

        foreach ($normalized as &$seat) {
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

        return $normalized;
    }

    /**
     * Split message sync payload into smaller chunks to fit websocket payload limits.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function chunkMessageSyncPayload(array $messages): array
    {
        if ($messages === []) {
            return [[]];
        }

        $chunks = [];
        $currentChunk = [];
        $currentChunkBytes = 0;

        foreach ($messages as $message) {
            if (!is_array($message)) {
                continue;
            }

            $encodedMessage = json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $messageBytes = is_string($encodedMessage) ? strlen($encodedMessage) : 1024;

            $wouldExceedBytes = $currentChunk !== []
                && ($currentChunkBytes + $messageBytes) > self::MESSAGE_SYNC_CHUNK_MAX_BYTES;
            $wouldExceedCount = count($currentChunk) >= self::MESSAGE_SYNC_CHUNK_MAX_MESSAGES;

            if ($wouldExceedBytes || $wouldExceedCount) {
                $chunks[] = $currentChunk;
                $currentChunk = [];
                $currentChunkBytes = 0;
            }

            $currentChunk[] = $message;
            $currentChunkBytes += $messageBytes;
        }

        if ($currentChunk !== []) {
            $chunks[] = $currentChunk;
        }

        return $chunks;
    }

    private function normalizeGameUuid(mixed $value): ?string
    {
        $gameUuid = trim((string) $value);
        return $gameUuid !== '' ? $gameUuid : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function serializeRoomFabledPayload(Room $room): array
    {
        $room->loadMissing('fabled');

        return $room->fabled
            ->map(static fn (Fabled $fabled): array => [
                'id' => (int) $fabled->id,
                'name' => trim((string) $fabled->name),
                'image' => is_string($fabled->image) && trim($fabled->image) !== '' ? trim($fabled->image) : null,
                'description' => trim((string) ($fabled->description ?? '')),
                'type' => trim((string) $fabled->type),
            ])
            ->values()
            ->all();
    }
}
