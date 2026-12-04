<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Str;
use App\Services\TableMedia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TableMediaController extends Controller
{
    private function hasGrimoire(Room $room, User $user): bool
    {
        return !$user->table_seat && DB::table('room_grimoire_access')
            ->where(['room_id' => $room->id, 'user_id' => $user->id, 'status' => 'accepted'])->exists();
    }

    private function seatedCalls(Room $room): array
    {
        $calls = [];
        $ids = $room->users()->whereNotNull('table_seat')->pluck('id');
        $keys = $ids->map(fn ($id) => "voice:active:{$room->id}:{$id}")->all();
        $channels = Cache::many($keys);
        foreach ($ids as $id) {
            $channel = $channels["voice:active:{$room->id}:{$id}"] ?? null;
            if ($channel) {
                $calls[$channel][] = (string) $id;
            }
        }
        return $calls;
    }

    public function privateCalls(Request $request, string $identifier): JsonResponse
    {
        $room = Room::where('identifier', $identifier)->firstOrFail();
        $user = $request->user();
        abort_unless((int) $user->room_id === $room->id &&
            ($user->table_seat === 'storyteller' || $this->hasGrimoire($room, $user)), 403);
        $calls = array_filter($this->seatedCalls($room), fn ($channel) => str_starts_with($channel, 'call-grimoire-'), ARRAY_FILTER_USE_KEY);
        return response()->json(['calls' => (object) $calls])->header('Cache-Control', 'no-store');
    }

    private function callEvent(User $recipient, Room $room, string $kind, string $channel, string $name, ?string $destination = null): void
    {
        Broadcast::private("user.chat.{$recipient->id}")->as('room.voice.call')
            ->with(['identifier' => $room->identifier, 'kind' => $kind, 'channel' => $channel, 'name' => $name, 'destination' => $destination])
            ->sendNow();
    }

    private function callChannels(Room $room, User $caller, User $target): array
    {
        $withStoryteller = $caller->table_seat === 'storyteller' || $target->table_seat === 'storyteller';
        abort_unless($withStoryteller || ($caller->table_seat && $target->table_seat
            && !str_starts_with((string) $room->status, 'night:')), 403, 'Сейчас можно позвонить только рассказчику.');

        $callerChannel = Cache::get("voice:active:{$room->id}:{$caller->id}");
        $targetChannel = Cache::get("voice:active:{$room->id}:{$target->id}");
        abort_if($callerChannel && $callerChannel === $targetChannel, 409, 'Вы уже в одном звонке.');

        return [$withStoryteller, $callerChannel, $targetChannel];
    }

    public function invite(Request $request, string $identifier, int $recipient): JsonResponse
    {
        $room = Room::where('identifier', $identifier)->firstOrFail();
        $caller = $request->user();
        abort_unless((int) $caller->room_id === $room->id && $caller->id !== $recipient, 403);
        $target = User::where('room_id', $room->id)->findOrFail($recipient);
        $this->callChannels($room, $caller, $target);
        $channel = 'call-'.Str::uuid();
        Cache::put("voice:{$room->id}:{$channel}", [$caller->id, $target->id], 45);
        $this->callEvent($target, $room, 'invite', $channel, $caller->name);
        return response()->json(['channel' => $channel]);
    }

    public function answer(Request $request, string $identifier, string $channel): JsonResponse
    {
        $accepted = $request->validate(['accepted' => ['required', 'boolean']])['accepted'];
        $room = Room::where('identifier', $identifier)->firstOrFail();
        $target = $request->user();
        $key = "voice:{$room->id}:{$channel}";
        [$caller, $destination] = Cache::lock("{$key}:answer", 5)->block(2, function () use ($key, $room, $target, $accepted, $channel) {
            $pair = Cache::get($key);
            abort_unless($pair && $pair[1] === $target->id && (int) $target->room_id === $room->id, 410, 'Звонок завершён.');
            $caller = User::where('room_id', $room->id)->findOrFail($pair[0]);
            $destination = null;
            if ($accepted) {
                [$withStoryteller, $callerChannel, $targetChannel] = $this->callChannels($room, $caller, $target);
                $destination = $withStoryteller ? $channel : ($targetChannel ?? $callerChannel ?? $channel);
                if ($withStoryteller && ($this->hasGrimoire($room, $caller) || $this->hasGrimoire($room, $target))) {
                    $destination = 'call-grimoire-'.Str::uuid();
                }
                foreach ([$caller->id => $callerChannel, $target->id => $targetChannel] as $userId => $currentChannel) {
                    if ($currentChannel !== $destination) {
                        Cache::put("voice:join:{$room->id}:{$userId}", $destination, 45);
                    }
                }
            }
            Cache::forget($key);
            return [$caller, $destination];
        });
        $this->callEvent($caller, $room, $accepted ? 'accepted' : 'declined', $channel, $target->name, $destination);
        return response()->json(['accepted' => $accepted, 'destination' => $destination]);
    }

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
        $joinKey = "voice:join:{$room->id}:{$user->id}";
        $joiningCall = str_starts_with($channel, 'call-') && Cache::get($joinKey) === $channel;
        $grimoire = $this->hasGrimoire($room, $user);
        $private = str_starts_with($channel, 'call-grimoire-');
        $privileged = $user->table_seat === 'storyteller' || $grimoire;
        abort_if($private && !$privileged, 403);
        $observing = !$joiningCall && str_starts_with($channel, 'call-') && $privileged
            && isset($this->seatedCalls($room)[$channel]);
        $allowedChannels = TableMedia::voiceChannels($user->table_seat);
        if ($user->table_seat !== 'storyteller' && str_starts_with((string) $room->status, 'night:')) {
            $allowedChannels = ['table'];
        }
        abort_unless($channel === 'video' || $joiningCall || $observing || in_array($channel, $allowedChannels, true), 403,
            'Этот голосовой канал вам недоступен.');
        if ($joiningCall || $observing) {
            Cache::forget($joinKey);
            Cache::put("voice:active:{$room->id}:{$user->id}", $channel, now()->addDay());
        } elseif ($channel !== 'video') {
            Cache::forget("voice:active:{$room->id}:{$user->id}");
        }
        $canPublish = $channel === 'video' ? (bool) $user->table_seat : (!$grimoire || $private);
        $hiddenListener = $grimoire && $observing && !$private;
        $connection = $media->connect($room->id, $channel, $user->id, $user->name, $canPublish, $hiddenListener, $user->table_seat === 'storyteller');
        return response()->json([...$connection, 'can_publish' => $canPublish,
            'announce_channel' => !$private && !($grimoire && str_starts_with($channel, 'call-'))])
            ->header('Cache-Control', 'no-store');
    }
}
