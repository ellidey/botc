<?php

namespace App\Events\RoomPresence;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RoomVoiceReturnRequested implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public int $roomId,
        public string $identifier,
    ) {
    }

    public function broadcastOn(): array
    {
        return [new PresenceChannel("presence.room.{$this->roomId}")];
    }

    public function broadcastAs(): string
    {
        return 'room.voice.return-to-table';
    }

    public function broadcastWith(): array
    {
        return [
            'room_id' => $this->roomId,
            'identifier' => $this->identifier,
            'timestamp' => now()->toIso8601String(),
        ];
    }
}
