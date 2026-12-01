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
     * @param  array<int, array<string, mixed>>  $tableState
     * @param  array<string, mixed>|null  $updatedMember
     * @param  array<int, int>  $tableSeatIds
     * @param  array<int|string, string>  $seatTokenRoles
     * @param  array<int, array<string, mixed>>  $fabled
     */
    public function __construct(
        public int $roomId,
        public string $identifier,
        public string $status,
        public ?string $gameUuid,
        public array $members,
        public array $tableState,
        public array $tableSeatIds,
        public array $seatTokenRoles = [],
        public array $fabled = [],
        public ?array $updatedMember = null,
        public ?array $roleDeal = null,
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
            'status' => $this->status,
            'game_uuid' => $this->gameUuid,
            'members' => $this->members,
            'table_state' => $this->tableState,
            'table_seat_ids' => $this->tableSeatIds,
            'seat_token_roles' => $this->seatTokenRoles,
            'fabled' => $this->fabled,
            'updated_member' => $this->updatedMember,
            'role_deal' => $this->roleDeal,
            'timestamp' => now()->toIso8601String(),
        ];
    }
}
