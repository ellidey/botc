<?php

namespace App\Events\RoomPresence;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RoomPresenceSynced implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance.
     *
     * @param  array<int, array<string, mixed>>  $members
     * @param  array<string, mixed>|null  $updatedMember
     * @param  array<int, int>  $tableSeatIds
     */
    public function __construct(
        public int $roomId,
        public string $identifier,
        public array $members,
        public array $tableSeatIds,
        public ?array $updatedMember = null,
    ) {
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, \Illuminate\Broadcasting\PresenceChannel>
     */
    public function broadcastOn(): array
    {
        return [new PresenceChannel("presence.room.{$this->roomId}")];
    }

    /**
     * The event's broadcast name.
     */
    public function broadcastAs(): string
    {
        return 'room.presence.synced';
    }

    /**
     * The data to broadcast.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'room_id' => $this->roomId,
            'identifier' => $this->identifier,
            'members' => $this->members,
            'table_seat_ids' => $this->tableSeatIds,
            'updated_member' => $this->updatedMember,
            'timestamp' => now()->toIso8601String(),
        ];
    }
}
