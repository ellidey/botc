<?php

namespace Tests\Feature;

use App\Events\RoomPresence\RoomModerationUpdated;
use App\Events\RoomPresence\RoomNightInfoSent;
use App\Events\RoomPresence\RoomPrivateMessageSent;
use App\Http\Middleware\RefreshSanctumTokenExpiration;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoomModerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(RefreshSanctumTokenExpiration::class);
    }

    public function test_only_one_active_table_session_per_user_and_room(): void
    {
        [$room, $host] = $this->makeTable('single-session');
        Sanctum::actingAs($host);
        $url = '/api/rooms/'.$room->identifier;
        $first = ['table_session' => (string) Str::uuid()];
        $second = ['table_session' => (string) Str::uuid()];
        $this->postJson($url.'/join', $first)->assertOk();
        $this->postJson($url.'/join', $second)->assertConflict();
        $this->putJson($url.'/table-session', $first)->assertNoContent();
        $this->postJson($url.'/join', $second + ['previous_session' => $first['table_session']])->assertOk();
        $this->deleteJson($url.'/table-session', $first)->assertNoContent();
        $this->putJson($url.'/table-session', $first)->assertConflict();
        $this->deleteJson($url.'/table-session', $second)->assertNoContent();
        $this->postJson($url.'/join', $first)->assertOk();
        $this->travel(3)->minutes();
        $this->postJson($url.'/join', $second)->assertOk();
    }

    public function test_media_tokens_require_the_active_session_and_limit_access_by_seat(): void
    {
        config(['services.livekit.url' => 'ws://localhost:7880', 'services.livekit.key' => 'test',
            'services.livekit.secret' => 'test-secret']);
        [$room, $host] = $this->makeTable('media-table');
        $viewer = User::factory()->create(['room_id' => $room->id]);
        Sanctum::actingAs($viewer);
        $url = '/api/rooms/'.$room->identifier;
        $session = ['table_session' => (string) Str::uuid()];
        $this->postJson($url.'/media', $session + ['channel' => 'video'])->assertConflict();
        $this->postJson($url.'/join', $session)->assertOk();
        $this->postJson($url.'/media', $session + ['channel' => 'monastery'])->assertForbidden();
        $claims = function (string $channel) use ($url, $session) {
            $token = $this->postJson($url.'/media', $session + ['channel' => $channel])->assertOk()->json('token');
            return json_decode(base64_decode(strtr(explode('.', $token)[1], '-_', '+/')), true);
        };
        $this->assertFalse($claims('video')['video']['canPublish']);
        $this->assertSame("table-{$room->id}-table", $claims('table')['video']['room']);
        $voice = $claims('spectators');
        $this->assertSame("table-{$room->id}-spectators", $voice['video']['room']);
        $this->assertSame((string) $viewer->id, $voice['sub']);
        $this->assertSame(['microphone'], $voice['video']['canPublishSources']);

        Sanctum::actingAs($host);
        $this->postJson($url.'/join', $session)->assertOk();
        $this->assertSame(['camera'], $claims('video')['video']['canPublishSources']);
        $this->assertTrue($claims('monastery')['video']['canPublish']);
        $this->postJson($url.'/media', $session + ['channel' => 'another-table'])->assertForbidden();
        $this->postJson($url.'/leave')->assertOk();
        $this->postJson($url.'/media', $session + ['channel' => 'video'])->assertForbidden();
    }

    public function test_invitee_can_become_a_storyteller_and_share_private_table_state(): void
    {
        Event::fake([RoomModerationUpdated::class]);
        [$room, $host] = $this->makeTable('shared-table');
        $invitee = User::factory()->create(['room_id' => $room->id, 'table_seat' => 'seat-1', 'hand_raised' => true]);
        $player = User::factory()->create(['room_id' => $room->id, 'table_seat' => 'seat-2']);
        $url = '/api/rooms/'.$room->identifier;

        Sanctum::actingAs($player);
        $this->postJson($url.'/members/'.$invitee->id.'/moderation', ['action' => 'invite'])->assertForbidden();

        Sanctum::actingAs($host);
        $this->patchJson($url.'/storyteller-state', [
            'bluff_role_ids' => ['washerwoman', null, null],
            'grimoire_open' => true,
        ])->assertOk();
        $this->postJson($url.'/members/'.$invitee->id.'/moderation', ['action' => 'invite'])
            ->assertOk()->assertJsonPath('data.pending_user_ids', [$invitee->id]);
        Event::assertDispatched(RoomModerationUpdated::class, fn ($event) =>
            collect($event->broadcastOn())->contains(fn ($channel) => $channel->name === 'private-user.chat.'.$invitee->id)
        );

        Sanctum::actingAs($invitee);
        $invitationId = $this->getJson($url.'/presence')->assertOk()
            ->assertJsonPath('data.moderation.invitation.inviter_name', $host->name)
            ->assertJsonPath('data.moderation.storyteller_state', null)
            ->json('data.moderation.invitation.id');

        Sanctum::actingAs($player);
        $this->getJson($url.'/moderation')->assertOk()->assertJsonPath('data.invitation', null);
        $this->patchJson($url.'/storyteller-invitations/'.$invitationId, ['accepted' => true])->assertConflict();

        Sanctum::actingAs($invitee);
        $this->patchJson($url.'/storyteller-invitations/'.$invitationId, ['accepted' => true])
            ->assertOk()
            ->assertJsonPath('data.user.table_seat', 'storyteller')
            ->assertJsonPath('data.user.hand_raised', false)
            ->assertJsonPath('data.storyteller_state.grimoire_open', true);

        Sanctum::actingAs($invitee->fresh());
        $this->patchJson($url.'/storyteller-state', ['bluff_slot' => 1, 'bluff_role_id' => 'librarian'])
            ->assertOk()->assertJsonPath('data.bluff_role_ids', ['washerwoman', 'librarian', null]);
        $this->patchJson($url.'/seat-token-roles', [
            'changed_seat_ids' => [1],
            'seat_token_roles' => [1 => 'imp'],
        ])->assertOk();
        $this->postJson($url.'/leave')->assertOk();
        $this->postJson($url.'/join', ['table_session' => '0f952f30-eba7-48f6-8a40-911cebb926ef'])->assertOk()->assertJsonPath('data.table_seat', 'storyteller');

        Sanctum::actingAs($host);
        $this->patchJson($url.'/seat-token-roles', [
            'changed_seat_ids' => [2],
            'seat_token_roles' => [2 => 'librarian'],
        ])->assertOk();
        $this->getJson($url.'/presence')->assertOk()
            ->assertJsonPath('data.moderation.storyteller_state.bluff_role_ids.1', 'librarian')
            ->assertJsonPath('data.room.table_state.0.role_id', 'imp')
            ->assertJsonPath('data.room.table_state.1.role_id', 'librarian');
    }

    public function test_kick_allows_rejoining_and_a_personal_ban_applies_across_tables(): void
    {
        [$room, $host] = $this->makeTable('moderated-table');
        [$otherRoom] = $this->makeTable('other-moderated-table');
        $cohost = User::factory()->create(['room_id' => $room->id, 'table_seat' => 'storyteller']);
        $player = User::factory()->create(['room_id' => $room->id, 'table_seat' => 'seat-1', 'hand_raised' => true]);
        $url = '/api/rooms/'.$room->identifier;
        $moderationUrl = $url.'/members/'.$player->id.'/moderation';

        Sanctum::actingAs($cohost);
        $this->postJson($moderationUrl, ['action' => 'kick'])->assertOk();
        $this->assertNull($player->fresh()->room_id);
        $this->assertFalse($player->fresh()->hand_raised);

        Sanctum::actingAs($player->fresh());
        $this->postJson($url.'/join', ['table_session' => '0f952f30-eba7-48f6-8a40-911cebb926ef'])->assertOk();

        Sanctum::actingAs($cohost);
        $this->postJson($moderationUrl, ['action' => 'ban'])->assertOk();
        $this->getJson('/api/me/table-bans')->assertOk()->assertJsonPath('data.0.id', $player->id);

        Sanctum::actingAs($host);
        $this->deleteJson('/api/me/table-bans/'.$player->id)->assertOk();

        Sanctum::actingAs($player->fresh());
        $this->postJson($url.'/join', ['table_session' => '0f952f30-eba7-48f6-8a40-911cebb926ef'])->assertForbidden();
        $this->postJson('/api/rooms/'.$otherRoom->identifier.'/join', ['table_session' => '0f952f30-eba7-48f6-8a40-911cebb926ef'])->assertOk();

        $cohost->update(['room_id' => $otherRoom->id]);
        Sanctum::actingAs($player->fresh());
        $this->postJson('/api/rooms/'.$otherRoom->identifier.'/join', ['table_session' => '0f952f30-eba7-48f6-8a40-911cebb926ef'])->assertForbidden();

        Sanctum::actingAs($cohost->fresh());
        $this->deleteJson('/api/me/table-bans/'.$player->id)->assertOk();
        Sanctum::actingAs($player->fresh());
        $this->postJson('/api/rooms/'.$otherRoom->identifier.'/join', ['table_session' => '0f952f30-eba7-48f6-8a40-911cebb926ef'])->assertOk();
    }

    public function test_storytellers_share_reminders_and_night_information_with_each_other(): void
    {
        Event::fake([RoomModerationUpdated::class, RoomNightInfoSent::class]);
        [$room, $host] = $this->makeTable('shared-night');
        $room->update(['status' => Room::STATUS_FIRST_NIGHT, 'game_uuid' => (string) Str::uuid()]);
        $cohost = User::factory()->create(['room_id' => $room->id, 'table_seat' => 'storyteller']);
        $player = User::factory()->create(['room_id' => $room->id, 'table_seat' => 'seat-1']);
        $spectator = User::factory()->create(['room_id' => $room->id]);
        $url = '/api/rooms/'.$room->identifier;

        Sanctum::actingAs($host);
        $this->patchJson($url.'/reminder-tokens', [
            'operation' => 'add',
            'seat_id' => 1,
            'reminder_tokens' => [['id' => 'a', 'label' => 'Первый']],
        ])->assertOk();
        Sanctum::actingAs($cohost);
        $this->patchJson($url.'/reminder-tokens', [
            'operation' => 'add',
            'seat_id' => 1,
            'reminder_tokens' => [['id' => 'b', 'label' => 'Второй']],
        ])->assertOk()->assertJsonCount(2, 'data.reminder_tokens');
        $this->patchJson($url.'/reminder-tokens', [
            'operation' => 'remove', 'seat_id' => 1, 'token_id' => 'a',
        ])->assertOk()->assertJsonPath('data.reminder_tokens.0.id', 'b');
        $this->postJson($url.'/night-info', [
            'seat_id' => 1, 'messages' => [['kind' => 'text', 'label' => 'Откройте глаза']],
        ])->assertCreated()->assertJsonPath('data.sender_is_storyteller', true);

        Event::assertDispatched(RoomNightInfoSent::class, fn ($event) => $event->userId === $host->id);
        Event::assertDispatched(RoomNightInfoSent::class, fn ($event) => $event->userId === $player->id);
        Event::assertNotDispatched(RoomNightInfoSent::class, fn ($event) => $event->userId === $spectator->id);

        Sanctum::actingAs($host);
        $this->getJson($url.'/presence')->assertOk()
            ->assertJsonPath('data.room.night_info_seat_ids', [1])
            ->assertJsonPath('data.room.table_state.0.reminder_tokens.0.id', 'b');
        $this->getJson($url.'/night-info/1')->assertOk()->assertJsonPath('data.0.sender_id', $cohost->id);

        Sanctum::actingAs($player);
        $this->getJson($url.'/presence')->assertOk()
            ->assertJsonMissingPath('data.room.table_state.0.reminder_tokens');
        $this->postJson($url.'/night-info', [
            'seat_id' => 1, 'messages' => [['kind' => 'text', 'label' => 'Готово']],
        ])->assertCreated()->assertJsonPath('data.sender_is_storyteller', false);
        Event::assertDispatched(RoomNightInfoSent::class, fn ($event) => $event->userId === $cohost->id);
    }

    public function test_removed_storyteller_remains_a_spectator_after_rejoining(): void
    {
        [$room, $creator] = $this->makeTable('remove-storyteller');
        $creator->update(['hand_raised' => true]);
        $cohost = User::factory()->create(['room_id' => $room->id, 'table_seat' => 'storyteller']);
        $spectator = User::factory()->create(['room_id' => $room->id]);
        $url = '/api/rooms/'.$room->identifier;
        $removeCreator = $url.'/members/'.$creator->id.'/moderation';

        Sanctum::actingAs($spectator);
        $this->postJson($removeCreator, ['action' => 'remove-storyteller'])->assertForbidden();

        Sanctum::actingAs($cohost);
        $this->postJson($removeCreator, ['action' => 'remove-storyteller'])->assertOk();
        $creator->refresh();
        $this->assertEquals($room->id, $creator->room_id);
        $this->assertNull($creator->table_seat);
        $this->assertFalse($creator->hand_raised);
        $this->postJson($url.'/members/'.$cohost->id.'/moderation', ['action' => 'remove-storyteller'])
            ->assertUnprocessable();

        Sanctum::actingAs($creator);
        $this->postJson($url.'/join', ['table_session' => '0f952f30-eba7-48f6-8a40-911cebb926ef'])->assertOk()->assertJsonPath('data.table_seat', null);
        $this->getJson($url.'/presence')->assertOk()->assertJsonPath('data.moderation.storyteller_state', null);
        $this->patchJson($url.'/seat-token-roles', ['seat_token_roles' => [1 => 'imp']])->assertForbidden();

        Sanctum::actingAs($cohost);
        $this->postJson($removeCreator, ['action' => 'invite'])->assertOk();
        Sanctum::actingAs($creator->fresh());
        $this->postJson($url.'/join', ['table_session' => '0f952f30-eba7-48f6-8a40-911cebb926ef'])->assertOk()->assertJsonPath('data.table_seat', null);
        $invitationId = $this->getJson($url.'/moderation')->assertOk()->json('data.invitation.id');
        $this->patchJson($url.'/storyteller-invitations/'.$invitationId, ['accepted' => true])
            ->assertOk()->assertJsonPath('data.user.table_seat', 'storyteller');
    }

    public function test_spectator_chat_has_a_separate_audience_and_history(): void
    {
        [$room, $host] = $this->makeTable('spectator-chat');
        $spectator = User::factory()->create(['room_id' => $room->id]);
        $player = User::factory()->create(['room_id' => $room->id, 'table_seat' => 'seat-1']);
        $cohost = User::factory()->create(['room_id' => $room->id, 'table_seat' => 'storyteller']);
        $otherSpectator = User::factory()->create(['room_id' => $room->id]);
        $url = '/api/rooms/'.$room->identifier.'/messages';
        Event::fake([RoomPrivateMessageSent::class]);

        Sanctum::actingAs($spectator);
        $this->postJson($url.'/spectators', ['text' => 'Здравствуйте'])->assertCreated();
        Event::assertDispatched(RoomPrivateMessageSent::class, fn ($event) =>
            in_array($spectator->id, $event->userIds) && in_array($host->id, $event->userIds)
            && ! in_array($player->id, $event->userIds));
        $this->postJson($url.'/storyteller', ['text' => 'Основному ведущему'])->assertCreated();
        $this->postJson($url.'/private', ['recipient_id' => $cohost->id, 'text' => 'Второму ведущему'])->assertCreated();
        Event::assertDispatched(RoomPrivateMessageSent::class, fn ($event) =>
            $event->userIds === [$spectator->id, $cohost->id]);
        foreach ([$player, $otherSpectator] as $recipient) {
            $this->postJson($url.'/private', ['recipient_id' => $recipient->id, 'text' => 'Личное'])->assertForbidden();
        }

        Sanctum::actingAs($host);
        $this->getJson($url.'/spectators')->assertOk()->assertJsonPath('data.0.text', 'Здравствуйте');
        $this->postJson($url.'/private', ['recipient_id' => $spectator->id, 'text' => 'Ответ'])->assertCreated();
        $this->postJson($url.'/private', ['recipient_id' => $otherSpectator->id, 'text' => 'Другому зрителю'])->assertCreated();

        $history = app(\App\Services\RoomEventMessageService::class)->storytellerDirectMessagesForUser($room, $spectator);
        $this->assertEqualsCanonicalizing(['Основному ведущему', 'Второму ведущему', 'Ответ'], array_column($history, 'text'));

        Sanctum::actingAs($player);
        $this->postJson($url.'/private', ['recipient_id' => $spectator->id, 'text' => 'Личное'])->assertForbidden();
        $this->getJson($url.'/spectators')->assertForbidden();
        $this->postJson($url.'/spectators', ['text' => 'Тест'])->assertForbidden();
        $this->assertDatabaseMissing('messages', ['text' => 'Здравствуйте']);
    }

    public function test_grimoire_requests_can_be_resolved_once_and_access_revoked(): void
    {
        [$room, $host] = $this->makeTable('grimoire-access');
        $viewer = User::factory()->create(['room_id' => $room->id]);
        $cohost = User::factory()->create(['room_id' => $room->id, 'table_seat' => 'storyteller']);
        $url = '/api/rooms/'.$room->identifier.'/grimoire-access';

        Sanctum::actingAs($viewer);
        $this->postJson($url, ['action' => 'request'])->assertOk()->assertJsonPath('data.granted', false);
        $this->postJson($url, ['action' => 'accept', 'user_id' => $viewer->id])->assertForbidden();

        Sanctum::actingAs($host);
        $id = $this->getJson($url)->assertOk()->json('data.requests.0.id');
        $this->postJson($url, ['action' => 'decline', 'user_id' => $viewer->id, 'request_id' => $id])->assertOk();
        Sanctum::actingAs($cohost);
        $this->postJson($url, ['action' => 'accept', 'user_id' => $viewer->id, 'request_id' => $id])->assertConflict();

        Sanctum::actingAs($viewer);
        $this->postJson($url, ['action' => 'request'])->assertOk()->assertJsonPath('data.status', 'pending');
        Sanctum::actingAs($host);
        $this->postJson($url, ['action' => 'accept', 'user_id' => $viewer->id])->assertOk();
        Sanctum::actingAs($viewer);
        $this->getJson($url)->assertOk()->assertJsonPath('data.granted', true);
        Sanctum::actingAs($cohost);
        $this->postJson($url, ['action' => 'revoke', 'user_id' => $viewer->id])->assertOk();
        Sanctum::actingAs($viewer);
        $this->getJson($url)->assertOk()->assertJsonPath('data.granted', false)->assertJsonPath('data.messages', []);
    }

    public function test_night_death_stays_private_until_announced_and_nomination_resumes_by_day(): void
    {
        [$room, $host] = $this->makeTable('night-death');
        $room->update(['status' => 'night:1']);
        $player = User::factory()->create(['room_id' => $room->id, 'table_seat' => 'seat-1']);
        $url = '/api/rooms/'.$room->identifier;
        $nomination = ['nominator_seat_id' => 1, 'nominee_seat_id' => 1];

        Sanctum::actingAs($host);
        $this->patchJson($url.'/nomination', $nomination)->assertUnprocessable();
        $this->patchJson($url.'/dead-seat', ['seat_id' => 1])->assertOk();
        $this->getJson($url.'/moderation')->assertJsonPath('data.pending_death_seats.0', 1);
        Sanctum::actingAs($player);
        $this->getJson($url.'/moderation')->assertJsonMissingPath('data.pending_death_seats');
        $this->assertFalse($room->fresh()->table_state[0]['is_dead']);

        $room->update(['status' => 'day:1']);
        Sanctum::actingAs($host);
        $this->assertFalse($room->fresh()->table_state[0]['is_dead']);
        $this->patchJson($url.'/dead-seat', ['seat_id' => 1])->assertOk()->assertJsonPath('data.is_dead', true);
        $this->getJson($url.'/moderation')->assertJsonPath('data.pending_death_seats', []);
        $this->patchJson($url.'/nomination', $nomination)->assertOk();
    }

    private function makeTable(string $identifier): array
    {
        $host = User::factory()->create();
        $room = Room::query()->create([
            'identifier' => $identifier,
            'creator_id' => $host->id,
            'table_seat_ids' => [1, 2],
        ]);
        $host->update(['room_id' => $room->id, 'table_seat' => 'storyteller']);

        return [$room, $host];
    }
}
