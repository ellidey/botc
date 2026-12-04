<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\User;
use App\Services\RoomEventMessageService;
use App\Services\RoomPresenceBroadcaster;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GrimoireAccessController extends Controller
{
    public function show(Request $request, string $identifier)
    {
        $room = Room::where('identifier', $identifier)->firstOrFail();
        $user = $request->user();
        abort_unless((int) $user->room_id === (int) $room->id, 403);
        $host = $user->table_seat === 'storyteller';
        $query = DB::table('room_grimoire_access')->where('room_grimoire_access.room_id', $room->id);
        $status = (clone $query)->where('user_id', $user->id)->value('status');
        $granted = $user->table_seat === null && $status === 'accepted';
        $messages = [];
        if ($granted) {
            $viewer = clone $user;
            $viewer->id = $room->storytellers()->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$room->creator_id])->orderBy('id')->value('id');
            $viewer->table_seat = 'storyteller';
            $messages = app(RoomEventMessageService::class)->storytellerDirectMessagesForUser($room, $viewer);
        }
        return response()->json(['data' => [
            'status' => $status,
            'granted' => $granted,
            'requests' => $host ? (clone $query)->join('users', 'users.id', '=', 'user_id')
                ->where('users.room_id', $room->id)->whereNull('users.table_seat')
                ->get(['room_grimoire_access.id', 'user_id', 'users.name', 'status', 'room_grimoire_access.updated_at']) : [],
            'roles' => $granted ? $room->seat_token_roles : [],
            'seats' => $granted ? $room->table_state : [],
            'messages' => $messages,
        ]]);
    }

    public function update(Request $request, string $identifier)
    {
        $data = $request->validate([
            'action' => 'required|in:request,accept,decline,revoke',
            'user_id' => 'nullable|integer',
            'request_id' => 'nullable|integer',
        ]);
        $roomId = DB::transaction(function () use ($request, $identifier, $data) {
            $room = Room::where('identifier', $identifier)->lockForUpdate()->firstOrFail();
            $actor = $room->users()->findOrFail($request->user()->id);
            $requesting = $data['action'] === 'request';
            abort_unless($requesting ? $actor->table_seat === null : $actor->table_seat === 'storyteller', 403);
            $target = $room->users()->findOrFail($requesting ? $actor->id : ($data['user_id'] ?? 0));
            abort_unless($target->table_seat === null, 422);
            $key = ['room_id' => $room->id, 'user_id' => $target->id];
            $previous = DB::table('room_grimoire_access')->where($key)->first();
            if (! $requesting) {
                abort_unless($previous !== null, 422, 'Зритель ещё не запрашивал доступ.');
                abort_if($data['action'] === 'revoke' && $previous->status !== 'accepted', 422);
            }
            if ($requesting && in_array($previous?->status, ['pending', 'accepted'], true)) return null;
            if (isset($data['request_id'])) {
                abort_unless($previous?->id === $data['request_id'] && $previous->status === 'pending', 409);
            }
            DB::table('room_grimoire_access')->updateOrInsert($key, [
                'was_granted' => $data['action'] === 'accept' || (bool) ($previous->was_granted ?? false),
                'status' => match ($data['action']) {
                    'request' => 'pending',
                    'accept' => 'accepted',
                    'revoke' => 'declined',
                    default => 'declined',
                },
                'created_at' => $previous?->created_at ?? now(),
                'updated_at' => now(),
            ]);
            return [$room->id, $target->id, $data['action']];
        });
        if (is_array($roomId)) {
            [$roomPk, $targetId, $eventAction] = $roomId;
            $room = Room::find($roomPk);
            $target = User::find($targetId);
            if ($room && $target) {
                if (in_array($eventAction, ['accept', 'revoke', 'decline'], true)) {
                    app(\App\Services\TableMedia::class)->resetSpectatorVoice($roomPk, $targetId);
                }
                $message = app(RoomEventMessageService::class)->createGrimoireAccessEvent($room, $target, $eventAction);
                if ($message) app(RoomPresenceBroadcaster::class)->broadcastTableMessage($room, $message);
            }
        }
        return $this->show($request, $identifier);
    }
}
