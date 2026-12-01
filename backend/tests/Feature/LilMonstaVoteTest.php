<?php

namespace Tests\Feature;

use App\Events\RoomPresence\RoomNominationUpdated;
use App\Http\Middleware\RefreshSanctumTokenExpiration;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LilMonstaVoteTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_minions_can_vote_in_the_private_night_round(): void
    {
        $this->withoutMiddleware(RefreshSanctumTokenExpiration::class);
        Event::fake([RoomNominationUpdated::class]);
        $storyteller = User::factory()->create();
        $room = Room::query()->create([
            'identifier' => 'lil-monsta-test',
            'creator_id' => $storyteller->id,
            'status' => Room::STATUS_FIRST_NIGHT,
            'table_state' => [
                [
                    'id' => 1,
                    'role_id' => 'poisoner',
                    'reminder_tokens' => [['id' => 'lilmonsta:0:Демон', 'label' => 'Демон']],
                ],
                [
                    'id' => 2,
                    'role_id' => 'spy',
                    'is_dead' => true,
                    'reminder_tokens' => [['id' => 'scarletwoman:0:Демон', 'label' => 'Демон', 'role_id' => 'scarletwoman']],
                ],
                ['id' => 3, 'role_id' => 'washerwoman'],
                ['id' => 4, 'role_id' => 'scarletwoman'],
                ['id' => 5],
                ['id' => 6, 'role_id' => 'baron', 'is_dead' => true],
            ],
        ]);
        $storyteller->forceFill(['room_id' => $room->id, 'table_seat' => 'storyteller'])->save();
        $poisoner = User::factory()->create(['room_id' => $room->id, 'table_seat' => 'seat-1']);
        $spy = User::factory()->create(['room_id' => $room->id, 'table_seat' => 'seat-2']);
        $washerwoman = User::factory()->create(['room_id' => $room->id, 'table_seat' => 'seat-3']);
        $roomUrl = '/api/rooms/'.$room->identifier;
        $voteUrl = $roomUrl.'/lilmonsta-vote';
        $nominationPath = 'data.nomination';

        Sanctum::actingAs($storyteller);
        $this->patchJson($voteUrl, ['action' => 'open', 'seat_id' => 2])->assertUnprocessable();
        $roundId = $this->patchJson($voteUrl, ['action' => 'open', 'seat_id' => 1])
            ->assertOk()
            ->assertJsonPath($nominationPath.'.target_seat_ids', [1, 4])
            ->json($nominationPath.'.round_id');
        $vote = ['action' => 'vote', 'round_id' => $roundId, 'seat_id' => 4];
        $this->patchJson($voteUrl, $vote)->assertForbidden();

        Event::assertDispatched(RoomNominationUpdated::class, function (RoomNominationUpdated $event) use ($storyteller, $poisoner, $spy) {
            $channels = array_map(static fn ($channel) => $channel->name, $event->broadcastOn());

            return count($channels) === 3 && array_diff([
                'private-user.night-info.'.$storyteller->id,
                'private-user.night-info.'.$poisoner->id,
                'private-user.night-info.'.$spy->id,
            ], $channels) === [];
        });

        Sanctum::actingAs($washerwoman);
        $this->getJson($roomUrl.'/presence')->assertOk()->assertJsonPath('data.room.nomination', null);
        $this->patchJson($voteUrl, $vote)->assertForbidden();

        Sanctum::actingAs($spy);
        $this->getJson($roomUrl.'/presence')->assertOk()->assertJsonPath('data.room.nomination.round_id', $roundId);
        $this->patchJson($voteUrl, array_replace($vote, ['seat_id' => 2]))->assertUnprocessable();
        $this->patchJson($voteUrl, array_replace($vote, ['seat_id' => 3]))->assertUnprocessable();
        $this->patchJson($voteUrl, $vote)->assertOk()->assertJsonPath($nominationPath.'.votes.'.$spy->id.'.target_seat_id', 4);

        Sanctum::actingAs($storyteller);
        $this->patchJson($voteUrl, ['action' => 'start', 'round_id' => $roundId])
            ->assertOk()
            ->assertJsonPath($nominationPath.'.type', 'lilmonsta');
        $this->travel(4)->seconds();
        Sanctum::actingAs($poisoner);
        $this->patchJson($voteUrl, $vote)->assertConflict();

        Sanctum::actingAs($storyteller);
        $this->patchJson($roomUrl.'/status', ['status' => 'day:1'])->assertOk();
        $this->getJson($roomUrl.'/presence')->assertOk()->assertJsonPath('data.room.nomination', null);
        $this->patchJson($voteUrl, ['action' => 'open', 'seat_id' => 1])->assertUnprocessable();
    }
}
