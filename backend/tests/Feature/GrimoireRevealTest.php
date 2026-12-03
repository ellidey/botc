<?php

namespace Tests\Feature;

use App\Http\Middleware\RefreshSanctumTokenExpiration;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GrimoireRevealTest extends TestCase
{
    use RefreshDatabase;

    public function test_reveal_and_dismissal_preserve_the_assigned_roles_and_the_result(): void
    {
        $this->withoutMiddleware(RefreshSanctumTokenExpiration::class);
        $storyteller = User::factory()->create();
        $room = Room::query()->create([
            'identifier' => 'grimoire-reveal-test',
            'creator_id' => $storyteller->id,
            'status' => 'night:2',
            'table_state' => [
                [
                    'id' => 1,
                    'role_id' => 'washerwoman',
                    'is_role_revealed' => false,
                    'reminder_tokens' => [['id' => 'drunk:0', 'label' => 'Пьяница', 'role_id' => 'drunk']],
                ],
                ['id' => 2, 'role_id' => 'imp'],
            ],
        ]);
        $storyteller->forceFill(['room_id' => $room->id, 'table_seat' => 'storyteller'])->save();
        $player = User::factory()->create(['room_id' => $room->id, 'table_seat' => 'seat-1']);
        $roomUrl = '/api/rooms/'.$room->identifier;
        $revealUrl = $roomUrl.'/seat-token-roles';
        $presenceUrl = $roomUrl.'/presence';
        $firstSeat = 'data.room.table_state.0';

        Sanctum::actingAs($storyteller);
        $this->patchJson($roomUrl.'/storyteller-state', ['grimoire_open' => true])->assertOk();
        Sanctum::actingAs($player);
        $this->getJson($presenceUrl)->assertOk()
            ->assertJsonPath('data.room.status', 'day:2')
            ->assertJsonPath($firstSeat.'.role_id', null);

        Sanctum::actingAs($storyteller);
        $this->patchJson($revealUrl, ['grimoire_revealed_seat_ids' => [1]])->assertOk();

        Sanctum::actingAs($player);
        $this->getJson($presenceUrl)->assertOk()
            ->assertJsonPath($firstSeat.'.role_id', 'drunk')
            ->assertJsonPath('data.room.table_state.1.role_id', null);

        Sanctum::actingAs($storyteller);
        $this->patchJson($revealUrl, ['grimoire_revealed' => false])->assertOk();
        $this->assertSame([1 => 'washerwoman', 2 => 'imp'], $room->fresh()->seat_token_roles);

        Sanctum::actingAs($player);
        $this->getJson($presenceUrl)->assertOk()->assertJsonPath($firstSeat.'.role_id', null);

        Sanctum::actingAs($storyteller);
        $this->patchJson($revealUrl, ['grimoire_revealed' => true])->assertOk();
        $this->patchJson($roomUrl.'/status', ['status' => 'finished:good'])->assertOk();
        $this->patchJson($revealUrl, ['victory_presentation_dismissed' => true])->assertOk();

        Sanctum::actingAs($player);
        $this->getJson($presenceUrl)->assertOk()
            ->assertJsonPath('data.room.status', 'finished:good')
            ->assertJsonPath($firstSeat.'.victory_presentation_dismissed', true)
            ->assertJsonPath($firstSeat.'.role_id', 'drunk')
            ->assertJsonPath('data.room.table_state.1.role_id', 'imp');
        $this->assertSame('washerwoman', $room->fresh()->seat_token_roles[1]);
    }
}
