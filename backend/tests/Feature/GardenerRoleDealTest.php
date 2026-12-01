<?php

namespace Tests\Feature;

use App\Events\RoomPresence\RoomPresenceSynced;
use App\Http\Middleware\RefreshSanctumTokenExpiration;
use App\Models\Fabled;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GardenerRoleDealTest extends TestCase
{
    use RefreshDatabase;

    public function test_animation_is_broadcast_when_the_gardener_deals_the_prepared_roles(): void
    {
        $this->withoutMiddleware(RefreshSanctumTokenExpiration::class);
        Event::fake([RoomPresenceSynced::class]);
        $storyteller = User::factory()->create();
        $room = Room::query()->create([
            'identifier' => 'gardener-deal-test',
            'creator_id' => $storyteller->id,
            'table_seat_ids' => [1, 2],
        ]);
        $gardener = Fabled::query()->where('name', 'Садовник')->firstOrFail();
        $room->fabled()->attach($gardener->id);
        $storyteller->forceFill(['room_id' => $room->id, 'table_seat' => 'storyteller'])->save();
        Sanctum::actingAs($storyteller);
        $url = '/api/rooms/'.$room->identifier.'/seat-token-roles';

        $this->patchJson($url, [
            'seat_token_roles' => [1 => 'washerwoman', 2 => 'imp'],
            'only_unassigned' => true,
            'hidden_seat_ids' => [1, 2],
        ])->assertOk()
            ->assertJsonPath('data.role_deal', null)
            ->assertJsonPath('data.status', Room::STATUS_WAIT_START)
            ->assertJsonPath('data.table_state.0.is_role_revealed', false);

        $deal = [
            'seat_token_roles' => [1 => 'librarian', 2 => 'imp'],
            'set_status_first_night' => true,
            'revealed_seat_ids' => [1, 2],
        ];
        $response = $this->patchJson($url, $deal)->assertOk()
            ->assertJsonPath('data.role_deal.seat_ids', [1, 2])
            ->assertJsonPath('data.status', Room::STATUS_WAIT_FIRST_NIGHT)
            ->assertJsonPath('data.table_state.0.role_id', 'librarian')
            ->assertJsonPath('data.table_state.0.is_role_revealed', true);
        $dealId = $response->json('data.role_deal.id');

        Event::assertDispatched(RoomPresenceSynced::class, static fn (RoomPresenceSynced $event) => (
            $event->roleDeal === ['id' => $dealId, 'seat_ids' => [1, 2]]
        ));

        $this->patchJson($url, $deal)->assertOk()
            ->assertJsonPath('data.role_deal', null)
            ->assertJsonPath('data.game_uuid', $response->json('data.game_uuid'));
    }
}
