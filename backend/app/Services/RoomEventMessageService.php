<?php

namespace App\Services;

use App\Models\Message;
use App\Models\SpectatorMessage;
use App\Models\Room;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class RoomEventMessageService
{
    /**
     * Create system event message about entering table.
     *
     * @return array<string, mixed>|null
     */
    public function createTableJoinMessage(Room $room, User $user): ?array
    {
        $name = $this->displayName($user);
        $text = sprintf('%s присоединился к столу.', $name);

        return $this->createSystemMessage($room, $text);
    }

    /**
     * Create system event message about leaving table.
     *
     * @return array<string, mixed>|null
     */
    public function createTableLeaveMessage(Room $room, User $user): ?array
    {
        $text = sprintf('%s покинул стол.', $this->displayName($user));

        return $this->createSystemMessage($room, $text);
    }

    /**
     * Create system event message about taking seat.
     *
     * @return array<string, mixed>|null
     */
    public function createSeatJoinMessage(Room $room, User $user, string $seat): ?array
    {
        $name = $this->displayName($user);
        $seatLabel = $this->formatSeatLabel($seat);
        $text = sprintf('%s занял %s.', $name, $seatLabel);

        return $this->createSystemMessage($room, $text);
    }

    /**
     * Create system event message about leaving seat.
     *
     * @return array<string, mixed>|null
     */
    public function createSeatLeaveMessage(Room $room, User $user, string $seat): ?array
    {
        $name = $this->displayName($user);
        $seatLabel = $this->formatSeatLabel($seat);
        $text = sprintf('%s покинул %s.', $name, $seatLabel);

        return $this->createSystemMessage($room, $text);
    }

    /**
     * Persist a common room chat message from participant.
     *
     * @return array<string, mixed>|null
     */
    public function createCommonMessage(Room $room, User $sender, string $text): ?array
    {
        $messageText = trim($text);
        if ($messageText === '') {
            return null;
        }

        $message = Message::query()->create([
            'sender_id' => $sender->id,
            'recipient_id' => null,
            'room_id' => $room->id,
            'game_uuid' => $this->resolveRoomGameUuid($room),
            'text' => $messageText,
        ]);

        return $this->mapCommonMessage($message, $sender);
    }

    public function createSpectatorMessage(Room $room, User $sender, string $text): array
    {
        $message = SpectatorMessage::query()->create([
            'room_id' => $room->id,
            'game_uuid' => $room->game_uuid,
            'sender_id' => $sender->id,
            'text' => $text,
        ]);

        return [...$this->mapCommonMessage($message, $sender), 'channel' => 'spectators'];
    }

    public function spectatorMessages(Room $room): array
    {
        return SpectatorMessage::query()->with('sender:id,name')
            ->where('room_id', $room->id)->where('game_uuid', $room->game_uuid)
            ->latest('id')->limit(400)->get()->reverse()->values()
            ->map(fn ($message) => [...$this->mapCommonMessage($message, $message->sender), 'channel' => 'spectators'])
            ->all();
    }

    /**
     * Persist a direct room chat message between users.
     *
     * @return array<string, mixed>|null
     */
    public function createDirectMessage(Room $room, User $sender, User $recipient, string $text): ?array
    {
        $messageText = trim($text);
        if ($messageText === '') {
            return null;
        }

        $message = Message::query()->create([
            'sender_id' => $sender->id,
            'recipient_id' => $recipient->id,
            'room_id' => $room->id,
            'game_uuid' => $this->resolveRoomGameUuid($room),
            'text' => $messageText,
        ]);

        return $this->mapPrivateMessage($message, $sender, $recipient);
    }

    /**
     * Persist a system message and transform it for frontend chat event stream.
     *
     * @return array<string, mixed>|null
     */
    public function createGrimoireAccessEvent(Room $room, User $user, string $action): ?array
    {
        $verb = match ($action) {
            'request' => 'запросил доступ к гримуару.',
            'accept' => 'получил доступ к гримуару.',
            'decline' => 'получил отказ в доступе к гримуару.',
            default => 'потерял доступ к гримуару.',
        };
        return $this->createSystemMessage($room, $this->displayName($user).' '.$verb);
    }

    public function createSystemMessage(Room $room, string $text): ?array
    {
        $messageText = trim($text);
        if ($messageText === '') {
            return null;
        }

        $message = Message::query()->create([
            'sender_id' => null,
            'recipient_id' => null,
            'room_id' => $room->id,
            'game_uuid' => $this->resolveRoomGameUuid($room),
            'text' => $messageText,
        ]);

        return $this->mapEventMessage($message);
    }

    /**
     * Return stored room chat messages for sync (common + events).
     *
     * @return array<int, array<string, mixed>>
     */
    public function roomMessages(Room $room, int $limit = 400): array
    {
        if ($room->id === null) {
            return [];
        }

        $messagesQuery = Message::query()
            ->with(['sender:id,name', 'recipient:id,name'])
            ->where('room_id', $room->id)
            ->whereNull('recipient_id');

        $this->applyRoomGameUuidScope($messagesQuery, $room);

        $messages = $messagesQuery
            ->orderBy('created_at')
            ->limit(max(1, (int) $limit))
            ->get();

        return $messages
            ->map(fn (Message $message) => $this->mapStoredMessage($message))
            ->all();
    }

    /**
     * Return direct messages visible to current room user.
     *
     * For storyteller: all direct messages in the room.
     * For other users: all direct messages involving that user.
     *
     * @return array<int, array<string, mixed>>
     */
    public function storytellerDirectMessagesForUser(Room $room, User $viewer, int $limit = 300): array
    {
        if ($room->id === null || $viewer->id === null) {
            return [];
        }

        $storytellerId = User::query()
            ->where('room_id', $room->id)
            ->where('table_seat', 'storyteller')
            ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [(int) $room->creator_id])
            ->orderBy('id')
            ->value('id');

        if (!is_int($storytellerId) && !ctype_digit((string) $storytellerId)) {
            return [];
        }

        $storytellerId = (int) $storytellerId;
        $viewerId = (int) $viewer->id;

        $messagesQuery = Message::query()
            ->with(['sender:id,name'])
            ->where('room_id', $room->id)
            ->whereNotNull('sender_id')
            ->whereNotNull('recipient_id');

        $this->applyRoomGameUuidScope($messagesQuery, $room);

        $storytellerIds = $room->storytellers()->pluck('users.id');
        $messagesQuery->where(function ($query) use ($viewerId, $storytellerId, $storytellerIds): void {
            $query->where('sender_id', $viewerId)->orWhere('recipient_id', $viewerId);
            if ($viewerId === $storytellerId) {
                $query->orWhere(fn ($peerMessages) => $peerMessages
                    ->whereNotIn('sender_id', $storytellerIds)
                    ->whereNotIn('recipient_id', $storytellerIds));
            }
        });

        if ($viewer->table_seat === null) {
            $messagesQuery->where(fn ($query) => $query
                ->whereIn('sender_id', $storytellerIds)
                ->orWhereIn('recipient_id', $storytellerIds));
        }

        return $messagesQuery
            ->orderBy('created_at')
            ->limit(max(1, (int) $limit))
            ->get()
            ->map(function (Message $message) {
                $sender = $message->sender;
                if (!($sender instanceof User)) {
                    return null;
                }

                $recipient = $message->recipient;
                if (!($recipient instanceof User)) {
                    return null;
                }

                return $this->mapPrivateMessage($message, $sender, $recipient);
            })
            ->filter(fn (mixed $message) => is_array($message))
            ->values()
            ->all();
    }

    private function displayName(User $user): string
    {
        $name = trim((string) $user->name);

        return $name !== '' ? $name : sprintf('Игрок %d', $user->id);
    }

    private function formatSeatLabel(string $seat): string
    {
        $value = trim(strtolower($seat));
        if ($value === 'storyteller') {
            return 'место ведущего';
        }

        if (preg_match('/^seat[-_\s]?(\d+)$/', $value, $matches) === 1) {
            return sprintf('место %d', (int) $matches[1]);
        }

        if (preg_match('/^(\d+)$/', $value, $matches) === 1) {
            return sprintf('место %d', (int) $matches[1]);
        }

        return 'место за столом';
    }

    /**
     * @return array<string, mixed>
     */
    private function mapEventMessage(Message $message): array
    {
        $createdAt = $message->created_at?->timezone(config('app.timezone', 'UTC'));

        return [
            'id' => $message->id,
            'author' => 'Событие',
            'text' => $message->text,
            'time' => $createdAt?->format('H:i') ?? '',
            'tone' => 'event',
            'channel' => 'events',
            'sender_id' => null,
            'recipient_id' => null,
            'created_at' => $message->created_at?->toIso8601String(),
            'game_uuid' => $this->normalizeGameUuid($message->game_uuid),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapStoredMessage(Message $message): array
    {
        if ($message->sender_id === null) {
            return $this->mapEventMessage($message);
        }

        $sender = $message->sender;
        if (!($sender instanceof User)) {
            return $this->mapEventMessage($message);
        }

        return $this->mapCommonMessage($message, $sender);
    }

    /**
     * @return array<string, mixed>
     */
    private function mapCommonMessage(Message $message, User $sender): array
    {
        $createdAt = $message->created_at?->timezone(config('app.timezone', 'UTC'));

        return [
            'id' => $message->id,
            'author' => $this->displayName($sender),
            'text' => $message->text,
            'time' => $createdAt?->format('H:i') ?? '',
            'tone' => 'common',
            'channel' => 'common',
            'sender_id' => $sender->id,
            'recipient_id' => null,
            'created_at' => $message->created_at?->toIso8601String(),
            'game_uuid' => $this->normalizeGameUuid($message->game_uuid),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapPrivateMessage(Message $message, User $sender, User $recipient): array
    {
        $createdAt = $message->created_at?->timezone(config('app.timezone', 'UTC'));

        return [
            'id' => $message->id,
            'author' => $this->displayName($sender),
            'recipient' => $this->displayName($recipient),
            'text' => $message->text,
            'time' => $createdAt?->format('H:i') ?? '',
            'tone' => 'private',
            'channel' => 'storyteller-direct',
            'sender_id' => $message->sender_id,
            'recipient_id' => $message->recipient_id,
            'created_at' => $message->created_at?->toIso8601String(),
            'game_uuid' => $this->normalizeGameUuid($message->game_uuid),
        ];
    }

    private function applyRoomGameUuidScope(Builder $query, Room $room): void
    {
        $gameUuid = $this->resolveRoomGameUuid($room);

        if ($gameUuid === null) {
            $query->whereNull('game_uuid');
            return;
        }

        $query->where('game_uuid', $gameUuid);
    }

    private function resolveRoomGameUuid(Room $room): ?string
    {
        $roomGameUuid = $this->normalizeGameUuid($room->game_uuid ?? null);
        if ($roomGameUuid !== null) {
            return $roomGameUuid;
        }

        if ($room->id === null) {
            return null;
        }

        return $this->normalizeGameUuid(
            Room::query()
                ->whereKey($room->id)
                ->value('game_uuid'),
        );
    }

    private function normalizeGameUuid(mixed $value): ?string
    {
        $gameUuid = trim((string) $value);
        return $gameUuid !== '' ? $gameUuid : null;
    }
}
