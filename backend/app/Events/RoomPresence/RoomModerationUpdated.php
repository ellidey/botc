<?php

namespace App\Events\RoomPresence;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class RoomModerationUpdated implements ShouldBroadcastNow
{
    /** @param  list<int>  $recipients */
    public function __construct(
        private readonly array $recipients,
        private readonly string $identifier,
        private readonly string $kind,
    ) {
    }

    public function broadcastOn(): array
    {
        return array_map(static fn (int $id) => new PrivateChannel("user.chat.{$id}"), $this->recipients);
    }

    public function broadcastAs(): string
    {
        return 'room.moderation.updated';
    }

    public function broadcastWith(): array
    {
        return ['identifier' => $this->identifier, 'kind' => $this->kind];
    }
}
