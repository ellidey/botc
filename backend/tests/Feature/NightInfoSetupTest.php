<?php

namespace Tests\Feature;

use App\Http\Middleware\RefreshSanctumTokenExpiration;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NightInfoSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_storyteller_keeps_the_initial_outsider_count_for_night_x(): void
    {
        $this->withoutMiddleware(RefreshSanctumTokenExpiration::class);
        $storyteller = User::factory()->create();
        $room = Room::query()->create([
            'identifier' => 'night-x-test',
            'creator_id' => $storyteller->id,
            'status' => Room::STATUS_WAIT_FIRST_NIGHT,
            'table_state' => [
                ['id' => 1, 'role_id' => 'xaan'],
                ['id' => 2, 'role_id' => 'saint'],
                [
                    'id' => 3,
                    'role_id' => 'washerwoman',
                    'reminder_tokens' => [['id' => 'drunk:0', 'label' => 'Пьяница', 'role_id' => 'drunk']],
                ],
            ],
        ]);
        $storyteller->forceFill(['room_id' => $room->id, 'table_seat' => 'storyteller'])->save();
        $player = User::factory()->create(['room_id' => $room->id, 'table_seat' => 'seat-2']);
        $roomUrl = '/api/rooms/'.$room->identifier;

        Sanctum::actingAs($storyteller);
        $this->patchJson($roomUrl.'/status', ['status' => 'night:1'])
            ->assertOk()->assertJsonPath('data.setup_outsider_count', 2);
        $this->patchJson($roomUrl.'/seat-token-roles', [
            'seat_token_roles' => [1 => 'xaan', 2 => 'chef', 3 => 'washerwoman'],
        ])->assertOk();
        $this->patchJson($roomUrl.'/chairs', ['table_seat_ids' => [2, 3], 'remove_seat_id' => 1])->assertOk();
        $this->getJson($roomUrl.'/presence')->assertOk()->assertJsonPath('data.room.setup_outsider_count', 2);

        Sanctum::actingAs($player);
        $this->getJson($roomUrl.'/presence')->assertOk()->assertJsonMissingPath('data.room.setup_outsider_count')
            ->assertJsonMissingPath('data.room.table_state.0.setup_outsider_count');
    }
}
