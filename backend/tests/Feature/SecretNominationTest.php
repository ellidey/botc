<?php

namespace Tests\Feature;

use App\Events\RoomPresence\RoomHandRaisedUpdated;
use App\Events\RoomPresence\RoomNominationUpdated;
use App\Events\RoomPresence\RoomPresenceSynced;
use App\Http\Middleware\RefreshSanctumTokenExpiration;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SecretNominationTest extends TestCase
{
    use RefreshDatabase;

    public function test_secret_nomination_hides_other_players_hands_and_spent_votes(): void
    {
        $this->withoutMiddleware(RefreshSanctumTokenExpiration::class);
        Event::fake([RoomHandRaisedUpdated::class, RoomNominationUpdated::class, RoomPresenceSynced::class]);
        $storyteller = User::factory()->create();
        $room = Room::query()->create([
            'identifier' => 'secret-nomination-test',
            'creator_id' => $storyteller->id,
            'status' => 'day:1',
            'table_state' => [
                ['id' => 1, 'role_id' => 'organgrinder', 'is_dead' => true],
                ['id' => 2, 'role_id' => 'chef'],
            ],
        ]);
        $storyteller->forceFill(['room_id' => $room->id, 'table_seat' => 'storyteller'])->save();
        $voter = User::factory()->create(['room_id' => $room->id, 'table_seat' => 'seat-1']);
        $otherPlayer = User::factory()->create(['room_id' => $room->id, 'table_seat' => 'seat-2']);
        $roomUrl = '/api/rooms/'.$room->identifier;

        Sanctum::actingAs($storyteller);
        $this->patchJson($roomUrl.'/nomination', ['nominator_seat_id' => 1, 'nominee_seat_id' => 2])->assertOk();
        $this->postJson($roomUrl.'/nomination/start', ['secret_ballot' => true])->assertOk()
            ->assertJsonPath('data.nomination.process.secret_ballot', true);

        Sanctum::actingAs($voter);
        $this->patchJson($roomUrl.'/hand', ['hand_raised' => true, 'from_nomination' => true])->assertOk();
        Event::assertDispatched(RoomHandRaisedUpdated::class, static function (RoomHandRaisedUpdated $event) use ($voter, $storyteller) {
            $channels = array_map(static fn ($channel) => $channel->name, $event->broadcastOn());

            return $event->handRaised && $channels === [
                'private-user.chat.'.$voter->id,
                'private-user.chat.'.$storyteller->id,
            ];
        });

        Sanctum::actingAs($storyteller);
        $this->patchJson($roomUrl.'/dead-vote', ['seat_id' => 1])->assertOk();
        Event::assertNotDispatched(RoomPresenceSynced::class);
        $this->getJson($roomUrl.'/presence')->assertOk()
            ->assertJsonPath('data.members.1.hand_raised', true)
            ->assertJsonPath('data.room.table_state.0.is_vote_used', true);

        Sanctum::actingAs($otherPlayer);
        $this->getJson($roomUrl.'/presence')->assertOk()
            ->assertJsonMissingPath('data.members.1.hand_raised')
            ->assertJsonPath('data.room.table_state.0.is_vote_used', false);

        Sanctum::actingAs($storyteller);
        $this->deleteJson($roomUrl.'/nomination')->assertOk();
        Event::assertDispatchedTimes(RoomHandRaisedUpdated::class, 1);
        $this->assertFalse($voter->fresh()->hand_raised);

        Sanctum::actingAs($otherPlayer);
        $this->getJson($roomUrl.'/presence')->assertOk()
            ->assertJsonPath('data.members.1.hand_raised', false)
            ->assertJsonPath('data.room.table_state.0.is_vote_used', true);
    }

    public function test_secret_nomination_requires_the_organ_grinder_on_the_table(): void
    {
        $this->withoutMiddleware(RefreshSanctumTokenExpiration::class);
        $storyteller = User::factory()->create();
        $room = Room::query()->create([
            'identifier' => 'public-nomination-test',
            'creator_id' => $storyteller->id,
            'table_seat_ids' => [1, 2],
        ]);
        $storyteller->forceFill(['room_id' => $room->id, 'table_seat' => 'storyteller'])->save();
        Sanctum::actingAs($storyteller);
        $url = '/api/rooms/'.$room->identifier.'/nomination';

        $this->patchJson($url, ['nominator_seat_id' => 1, 'nominee_seat_id' => 2])->assertOk();
        $this->postJson($url.'/start', ['secret_ballot' => true])->assertUnprocessable();
        $this->postJson($url.'/start')->assertOk()->assertJsonPath('data.nomination.process.secret_ballot', false);
    }
}
