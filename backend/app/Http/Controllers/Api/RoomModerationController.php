<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Room;
use App\Models\User;
use App\Services\RoomModerationService;
use App\Services\RoomPresenceBroadcaster;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RoomModerationController extends Controller
{
    public function __construct(
        private readonly RoomModerationService $moderation,
        private readonly RoomPresenceBroadcaster $presence,
    ) {
    }

    public function show(Request $request, string $identifier): JsonResponse
    {
        $room = Room::query()->where('identifier', $identifier)->firstOrFail();
        $viewer = $request->user();
        abort_unless((int) $viewer->room_id === (int) $room->id, 403, 'Вы не находитесь в этой комнате.');

        return response()->json(['data' => $this->moderation->snapshot($room, $viewer)]);
    }

    public function act(Request $request, string $identifier, int $userId): JsonResponse
    {
        $action = $request->validate(['action' => ['required', 'in:kick,ban,invite,remove-storyteller']])['action'];
        $actorId = (int) $request->user()->id;
        $room = DB::transaction(function () use ($identifier, $userId, $actorId, $action) {
            $room = $this->lockRoom($identifier);
            $this->requireStoryteller($room, $actorId);
            $target = $room->users()->lockForUpdate()->findOrFail($userId);

            if ($action === 'remove-storyteller') {
                abort_unless($target->table_seat === 'storyteller', 422, 'Участник уже не рассказчик.');
                abort_if($actorId === $userId && ! $room->storytellers()->where('users.id', '!=', $actorId)->exists(),
                    422, 'В комнате должен остаться хотя бы один рассказчик.');
                $this->moderation->removeStoryteller($room, $target, $actorId);

                return $room;
            }

            abort_if($target->table_seat === 'storyteller' || $actorId === $userId, 422, 'Действие доступно для игроков и зрителей.');

            if ($action === 'invite') {
                $invitation = $this->moderation->invitations($room)->where('invitee_id', $userId)->first();
                if ($invitation?->status === 'pending' && $room->storytellers()->whereKey($invitation->inviter_id)->exists()) {
                    return $room;
                }

                DB::table('room_storyteller_invitations')->updateOrInsert(
                    ['room_id' => $room->id, 'invitee_id' => $userId],
                    ['inviter_id' => $actorId, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()],
                );

                return $room;
            }

            if ($action === 'ban') {
                DB::table('user_table_bans')->insertOrIgnore([
                    'storyteller_id' => $actorId,
                    'blocked_user_id' => $userId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->moderation->invitations($room)->where('invitee_id', $userId)
                ->where('status', 'pending')->update(['status' => 'declined', 'updated_at' => now()]);
            $target->forceFill(['room_id' => null, 'table_seat' => null, 'hand_raised' => false])->save();
            return $room;
        });

        if ($action === 'remove-storyteller') {
            $this->presence->broadcastSync($room);
        }
        $this->moderation->notify($room, [$userId], match ($action) {
            'kick' => 'kicked',
            'ban' => 'banned',
            'remove-storyteller' => 'table',
            default => 'changed',
        });
        if ($action === 'kick' || $action === 'ban') {
            $this->presence->broadcastSync($room);
        }
        $this->moderation->notifyStorytellers($room);

        return response()->json(['data' => $this->moderation->snapshot($room, $request->user())]);
    }

    public function answer(Request $request, string $identifier, int $invitationId): JsonResponse
    {
        $accepted = (bool) $request->validate(['accepted' => ['required', 'boolean']])['accepted'];
        [$room, $invitee] = DB::transaction(function () use ($request, $identifier, $invitationId, $accepted) {
            $room = $this->lockRoom($identifier);
            $invitee = $room->users()->lockForUpdate()->findOrFail($request->user()->id);
            $query = $this->moderation->invitations($room)->where('id', $invitationId)->where('invitee_id', $invitee->id);
            $invitation = $query->first();
            abort_unless($invitation?->status === 'pending', 409, 'Приглашение больше недоступно.');
            abort_unless($room->storytellers()->whereKey($invitation->inviter_id)->exists(), 409, 'Пригласивший рассказчик уже покинул стол.');

            if ($accepted) {
                // A new storyteller's ban list also applies to future joins into this room.
                $invitee->forceFill(['table_seat' => 'storyteller', 'hand_raised' => false])->save();
            }
            $query->update(['status' => $accepted ? 'accepted' : 'declined', 'updated_at' => now()]);

            return [$room, $invitee];
        });

        if ($accepted) {
            $this->presence->broadcastSync($room, $invitee);
        }
        $this->moderation->notifyStorytellers($room);

        return response()->json([
            'data' => ['user' => (new UserResource($invitee))->resolve(), ...$this->moderation->snapshot($room, $invitee)],
        ]);
    }

    public function updateState(Request $request, string $identifier): JsonResponse
    {
        $validated = $request->validate([
            'grimoire_open' => ['sometimes', 'boolean'],
            'bluff_role_ids' => ['sometimes', 'array', 'size:3', 'list'],
            'bluff_role_ids.*' => ['nullable', 'string', 'max:100'],
            'bluff_slot' => ['sometimes', 'integer', 'between:0,2'],
            'bluff_role_id' => ['present_with:bluff_slot', 'nullable', 'string', 'max:100'],
        ]);
        [$room, $state] = DB::transaction(function () use ($request, $identifier, $validated) {
            $room = $this->lockRoom($identifier);
            $this->requireStoryteller($room, (int) $request->user()->id);
            $changes = array_intersect_key($validated, ['grimoire_open' => true]);
            if (($changes['grimoire_open'] ?? false) && preg_match('/^night:(first|\d+)$/', (string) $room->status, $night)) {
                $room->status = 'day:'.($night[1] === 'first' ? 1 : (int) $night[1]);
                if (($room->nomination_state['type'] ?? null) === 'lilmonsta') {
                    $room->nomination_state = null;
                }
                $room->save();
            }
            $bluffs = $validated['bluff_role_ids'] ?? null;
            if (isset($validated['bluff_slot'])) {
                $bluffs = $this->moderation->storytellerState($room)['bluff_role_ids'] ?? $bluffs ?? [null, null, null];
                $bluffs[(int) $validated['bluff_slot']] = $validated['bluff_role_id'];
            }
            if ($bluffs !== null) {
                $changes['bluff_role_ids'] = json_encode($bluffs, JSON_THROW_ON_ERROR);
            }
            if ($changes !== []) {
                $this->moderation->updateStorytellerState($room, $changes);
            }

            return [$room, $this->moderation->storytellerState($room)];
        });

        if ($room->wasChanged('status')) {
            $this->presence->broadcastSync($room, $request->user());
        }
        $this->moderation->notifyStorytellers($room);

        return response()->json(['data' => $state]);
    }

    public function bans(Request $request): JsonResponse
    {
        $bans = DB::table('user_table_bans')
            ->where('storyteller_id', $request->user()->id)
            ->join('users', 'users.id', '=', 'user_table_bans.blocked_user_id')
            ->orderBy('users.name')
            ->get(['users.id', 'users.name', 'users.avatar']);

        return response()->json(['data' => $bans]);
    }

    public function unban(Request $request, int $userId): JsonResponse
    {
        DB::table('user_table_bans')->where('storyteller_id', $request->user()->id)->where('blocked_user_id', $userId)->delete();
        return response()->json(['message' => 'Пользователь удалён из банлиста.']);
    }

    private function lockRoom(string $identifier): Room
    {
        return Room::query()->where('identifier', $identifier)->lockForUpdate()->firstOrFail();
    }

    private function requireStoryteller(Room $room, int $actorId): void
    {
        abort_unless($room->storytellers()->whereKey($actorId)->exists(), 403, 'Действие доступно только рассказчику.');
    }
}
