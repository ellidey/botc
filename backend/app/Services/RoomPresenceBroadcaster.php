<?php

namespace App\Services;

use App\Events\RoomPresenceUpdated;
use App\Models\Room;
use App\Models\User;

class RoomPresenceBroadcaster
{
    /**
     * Broadcast user join event with full room member snapshot.
     */
    public function broadcastJoin(User $actor, Room $room): void
    {
        $this->broadcast($room, 'joined', $this->memberPayload($actor));
    }

    /**
     * Broadcast user leave event with full room member snapshot.
     */
    public function broadcastLeave(User $actor, Room $room, ?string $seatBeforeLeave = null): void
    {
        $payload = $this->memberPayload($actor);

        if ($seatBeforeLeave !== null) {
            $payload['table_seat'] = $seatBeforeLeave;
        }

        $this->broadcast($room, 'left', $payload);
    }

    /**
     * Broadcast full snapshot for synchronization.
     */
    public function broadcastSync(Room $room, ?User $actor = null): void
    {
        $this->broadcast($room, 'sync', $actor ? $this->memberPayload($actor) : null);
    }

    /**
     * Build current room members snapshot.
     *
     * @return array<int, array<string, mixed>>
     */
    public function membersSnapshot(Room $room): array
    {
        return User::query()
            ->where('room_id', $room->id)
            ->orderByRaw("CASE WHEN table_seat = 'storyteller' THEN 0 ELSE 1 END")
            ->orderBy('table_seat')
            ->orderBy('id')
            ->get()
            ->map(fn (User $user) => $this->memberPayload($user))
            ->values()
            ->all();
    }

    /**
     * Broadcast room presence payload.
     *
     * @param  array<string, mixed>|null  $member
     */
    private function broadcast(Room $room, string $kind, ?array $member): void
    {
        $freshRoom = Room::query()
            ->select(['id', 'identifier'])
            ->find($room->id);

        if ($freshRoom === null) {
            return;
        }

        event(new RoomPresenceUpdated(
            roomId: $freshRoom->id,
            identifier: (string) $freshRoom->identifier,
            kind: $kind,
            member: $member,
            members: $this->membersSnapshot($freshRoom),
        ));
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
        ];
    }
}
