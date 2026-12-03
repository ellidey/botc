<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Services\TableMedia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class TableMediaController extends Controller
{
    public function __invoke(Request $request, string $identifier, TableMedia $media): JsonResponse
    {
        $data = $request->validate([
            'table_session' => ['required', 'uuid'],
            'channel' => ['required', 'string'],
        ]);
        $room = Room::where('identifier', $identifier)->firstOrFail();
        $user = $request->user();
        abort_unless((int) $user->room_id === $room->id, 403);
        abort_unless(Cache::store('database')->get("table-session:{$room->id}:{$user->id}") === $data['table_session'], 409,
            'Сессия стола завершена. Войдите за стол повторно.');
        $channel = $data['channel'];
        abort_unless($channel === 'video' || in_array($channel, TableMedia::voiceChannels($user->table_seat), true), 403,
            'Этот голосовой канал вам недоступен.');
        return response()->json($media->connect($room->id, $channel, $user->id, $user->name,
            $channel !== 'video' || (bool) $user->table_seat))->header('Cache-Control', 'no-store');
    }
}
