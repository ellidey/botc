<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('presence.room.{roomId}', function (User $user, int $roomId): array|bool {
    if ((int) $user->room_id !== (int) $roomId) {
        return false;
    }

    return [
        'id' => $user->id,
        'name' => $user->name,
        'avatar' => $user->avatar,
        'table_seat' => $user->table_seat,
    ];
});

Broadcast::channel('user.chat.{userId}', function (User $user, int $userId): bool {
    return (int) $user->id === (int) $userId;
});
