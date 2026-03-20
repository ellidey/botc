<?php

namespace App\Events\RoomPresence;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RoomGrimoireCleared implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance.
     *
     * @param  array<string, mixed>|null  $nomination
     * @param  array<int, array<string, mixed>>  $tableState
     * @param  array<int, int>  $markedSeatIds
     * @param  array<int|string, string>  $seatTokenRoles
     */
    public function __construct(
        public int $roomId,
        public string $identifier,
        public string $status,
        public ?string $gameUuid,
        public ?array $nomination,
        public array $tableState = [],
        public ?int $markedSeatId = null,
        public array $markedSeatIds = [],
        public array $seatTokenRoles = [],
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
        return 'room.grimoire.cleared';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'room_id' => $this->roomId,
            'identifier' => $this->identifier,
            'status' => $this->status,
            'game_uuid' => $this->gameUuid,
            'nomination' => $this->nomination,
            'table_state' => $this->tableState,
            'marked_seat_id' => $this->markedSeatId,
            'marked_seat_ids' => $this->markedSeatIds,
            'seat_token_roles' => $this->seatTokenRoles,
            'timestamp' => now()->toIso8601String(),
        ];
    }
}
