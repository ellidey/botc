<?php

use App\Models\{Fabled, Message, NightInfo, Role, Room, Script, ScriptComment, ScriptVersion, SpectatorMessage, Traveler, User};

$name = 'required|string|max:255';
$image = 'nullable|string|max:255';
$user = 'required|integer|exists:users,id';
$room = 'required|integer|exists:rooms,id';
$script = 'required|integer|exists:scripts,id';
$message = [
    'room_id' => $room,
    'sender_id' => $user,
    'game_uuid' => 'nullable|uuid',
    'text' => 'required|string|max:10000',
];

return [
    'users' => [User::class, 'Пользователи', 'name', [
        'name' => $name, 'email' => 'required|email|max:255', 'site_role' => 'required|in:user,admin',
        'password' => 'required|string|min:8|max:72', 'avatar' => $image,
    ]],
    'rooms' => [Room::class, 'Комнаты', 'identifier', [
        'identifier' => 'required|alpha_dash|max:120', 'type' => 'required|in:public,private',
        'creator_id' => $user,
    ]],
    'scripts' => [Script::class, 'Сценарии', 'name', [
        'name' => $name, 'creator_id' => 'nullable|integer|exists:users,id', 'description' => 'nullable|string',
        'image' => $image, 'cover_image' => $image, 'color' => 'nullable|string|max:32', 'json' => 'required|array|list',
    ]],
    'versions' => [ScriptVersion::class, 'Версии сценариев', 'name', [
        'script_id' => $script, 'name' => $name, 'change_note' => 'nullable|string',
        'description' => 'nullable|string', 'image' => $image, 'cover_image' => $image, 'color' => 'nullable|string|max:32',
        'json' => 'required|array|list',
    ]],
    'roles' => [Role::class, 'Игровые роли', 'name', [
        'code' => 'required|alpha_dash|max:50', 'name' => 'required|string|max:100',
        'team' => 'required|in:townsfolk,outsider,minion,demon,traveller', 'edition' => 'required|string|max:20',
        'alignment' => 'required|in:good,evil,neutral', 'description' => 'required|string',
        'image' => 'required|string|max:255', 'image_good' => $image, 'image_evil' => $image,
        'first_night' => 'nullable|numeric|between:0,99999', 'other_night' => 'nullable|numeric|between:0,99999',
        'first_night_reminder' => 'nullable|string', 'other_night_reminder' => 'nullable|string',
        'reminders' => 'nullable|array', 'reminders_global' => 'nullable|array',
        'special' => 'nullable|array', 'setup' => 'required|boolean',
    ]],
    'travelers' => [Traveler::class, 'Путники', 'name', [
        'name' => $name, 'description' => 'required|string', 'image' => $image,
    ]],
    'fabled' => [Fabled::class, 'Легенды', 'name', [
        'name' => $name, 'description' => 'nullable|string', 'image' => $image,
        'type' => 'required|in:storyteller,chronicler',
    ]],
    'comments' => [ScriptComment::class, 'Комментарии', 'body', [
        'user_id' => $user, 'script_id' => $script, 'body' => 'required|string|max:2000',
    ]],
    'messages' => [Message::class, 'Сообщения стола', 'text', [
        ...$message, 'recipient_id' => 'nullable|integer|exists:users,id',
    ]],
    'spectators' => [SpectatorMessage::class, 'Чат зрителей', 'text', $message],
    'night' => [NightInfo::class, 'Ночная информация', 'status', [
        'room_id' => $room, 'sender_id' => $user, 'recipient_id' => 'nullable|integer|exists:users,id',
        'seat_id' => 'nullable|integer|between:1,20', 'status' => $name, 'game_uuid' => 'required|uuid',
        'messages' => 'required|array|list',
    ]],
];
