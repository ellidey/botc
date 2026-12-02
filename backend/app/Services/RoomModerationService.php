<?php

namespace App\Services;

use App\Events\RoomPresence\RoomModerationUpdated;
use App\Models\Room;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class RoomModerationService
{
    public function canJoin(Room $room, User $user): bool
    {
        return ! DB::table('user_table_bans')
            ->where('blocked_user_id', $user->id)
            ->where(function ($query) use ($room): void {
                $query->whereIn('storyteller_id', $room->storytellers()->select('users.id')->getQuery());
                if ($room->creator_id !== null && $this->isStorytellerOnJoin($room, (int) $room->creator_id)) {
                    $query->orWhere('storyteller_id', $room->creator_id);
                }
            })
            ->exists();
    }

    public function isStorytellerOnJoin(Room $room, int $userId): bool
    {
        $status = $this->invitations($room)->where('invitee_id', $userId)->value('status');

        return $status === 'accepted' || ($status === null && (int) $room->creator_id === $userId);
    }

    public function removeStoryteller(Room $room, User $storyteller, int $actorId): void
    {
        DB::table('room_storyteller_invitations')->updateOrInsert(
            ['room_id' => $room->id, 'invitee_id' => $storyteller->id],
            ['inviter_id' => $actorId, 'status' => 'removed', 'created_at' => now(), 'updated_at' => now()],
        );
        $this->invitations($room)->where('inviter_id', $storyteller->id)
            ->where('status', 'pending')->update(['status' => 'declined', 'updated_at' => now()]);
        $storyteller->forceFill(['table_seat' => null, 'hand_raised' => false])->save();
    }

    public function invitations(Room $room): Builder
    {
        return DB::table('room_storyteller_invitations')->where('room_storyteller_invitations.room_id', $room->id);
    }

    public function snapshot(Room $room, User $viewer): array
    {
        $pending = $this->invitations($room)
            ->where('room_storyteller_invitations.status', 'pending')
            ->whereIn('inviter_id', $room->storytellers()->select('users.id')->getQuery());

        if ($viewer->table_seat === 'storyteller') {
            return [
                'pending_death_seats' => DB::table('pending_seat_deaths')->where('room_id', $room->id)->pluck('seat_id'),
                'invitation' => null,
                'pending_user_ids' => $pending->pluck('invitee_id')->map(fn ($id) => (int) $id)->all(),
                'storyteller_state' => $this->storytellerState($room),
            ];
        }

        $invitation = $pending
            ->join('users', 'users.id', '=', 'room_storyteller_invitations.inviter_id')
            ->where('invitee_id', $viewer->id)
            ->first(['room_storyteller_invitations.id', 'users.name as inviter_name']);

        return ['invitation' => $invitation, 'pending_user_ids' => [], 'storyteller_state' => null];
    }

    public function storytellerState(Room $room): array
    {
        $state = DB::table('room_storyteller_states')->where('room_id', $room->id)->first();

        return [
            'bluff_role_ids' => isset($state->bluff_role_ids) ? json_decode($state->bluff_role_ids, true) : null,
            'grimoire_open' => (bool) ($state->grimoire_open ?? false),
        ];
    }

    public function updateStorytellerState(Room $room, array $state): void
    {
        DB::table('room_storyteller_states')->upsert([
            ['room_id' => $room->id, ...$state, 'created_at' => now(), 'updated_at' => now()],
        ], ['room_id'], [...array_keys($state), 'updated_at']);
    }

    public function notifyStorytellers(Room $room, string $kind = 'changed'): void
    {
        $this->notify($room, $room->storytellers()->pluck('users.id')->map(fn ($id) => (int) $id)->all(), $kind);
    }

    public function notify(Room $room, array $recipients, string $kind): void
    {
        if ($recipients !== []) {
            event(new RoomModerationUpdated($recipients, $room->identifier, $kind));
        }
    }
}
