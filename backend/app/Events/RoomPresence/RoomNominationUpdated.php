<?php

namespace App\Events\RoomPresence;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RoomNominationUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance.
     *
     * @param  array<string, mixed>|null  $nomination
     */
    public function __construct(
        public int $roomId,
        public string $identifier,
        public ?array $nomination,
        public ?int $markedSeatId = null,
        public array $markedSeatIds = [],
        public ?array $tableState = [],
        public ?array $privateRecipients = null,
    ) {
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, \Illuminate\Broadcasting\PresenceChannel>
     */
    public function broadcastOn(): array
    {
        if ($this->privateRecipients !== null) {
            return array_map(
                static fn (int $userId) => new PrivateChannel("user.night-info.{$userId}"),
                $this->privateRecipients,
            );
        }

        return [new PresenceChannel("presence.room.{$this->roomId}")];
    }

    /**
     * The event's broadcast name.
     */
    public function broadcastAs(): string
    {
        return 'room.nomination.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'room_id' => $this->roomId,
            'identifier' => $this->identifier,
            'nomination' => $this->nomination,
            'table_state' => $this->tableState,
            'marked_seat_id' => $this->markedSeatId,
            'marked_seat_ids' => $this->markedSeatIds,
            'timestamp' => now()->toIso8601String(),
        ];
    }
}
