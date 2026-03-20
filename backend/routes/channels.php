<?php

use App\Models\Room;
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

Broadcast::channel('user.night-info.{userId}', function (User $user, int $userId): bool {
    if ((int) $user->id !== (int) $userId) {
        return false;
    }

    $roomId = (int) ($user->room_id ?? 0);
    if ($roomId < 1) {
        return false;
    }

    $status = Room::query()
        ->whereKey($roomId)
        ->value('status');

    return is_string($status) && str_starts_with(strtolower(trim($status)), 'night:');
});
