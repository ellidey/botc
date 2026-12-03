<?php

namespace Tests\Feature;

use App\Http\Middleware\RefreshSanctumTokenExpiration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_filter_sort_and_paginate_before_serialization(): void
    {
        $this->withoutMiddleware(RefreshSanctumTokenExpiration::class);
        $admin = User::factory()->create(['site_role' => 'admin']);
        Sanctum::actingAs($admin);
        User::factory()->count(18)->create(['name' => 'Игрок']);
        $url = '/api/admin/resources/users?'.http_build_query([
            'filters' => ['site_role' => 'user'], 'search' => 'Игрок',
            'sort' => 'id', 'direction' => 'asc', 'page' => 2, 'size' => 15,
        ]);
        $this->getJson($url)->assertOk()->assertJsonPath('total', 18)->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.site_role', 'user')->assertJsonMissingPath('data.0.password');
        $this->getJson('/api/admin/resources/users?sort=password')->assertUnprocessable();
    }

    public function test_admin_can_revoke_a_session_and_ban_then_restore_login(): void
    {
        $this->withoutMiddleware(RefreshSanctumTokenExpiration::class);
        $admin = User::factory()->create(['site_role' => 'admin']);
        $user = User::factory()->create(['password' => 'sample-password']);
        $first = $user->createToken('test')->accessToken;
        $second = $user->createToken('test')->accessToken;
        Sanctum::actingAs($admin);
        $url = '/api/admin/users/'.$user->id;
        $this->getJson($url.'/access')->assertOk()->assertJsonCount(2, 'sessions')
            ->assertJsonMissingPath('sessions.0.token');
        $this->deleteJson($url.'/sessions/'.$first->id)->assertNoContent();
        $this->assertSame([$second->id], $user->tokens()->pluck('id')->all());
        $this->putJson($url.'/ban', ['banned' => true])->assertNoContent();
        $this->assertSame(0, $user->tokens()->count());
        $credentials = ['email' => $user->email, 'password' => 'sample-password'];
        $this->postJson('/api/auth/login', $credentials)->assertForbidden();
        $this->putJson($url.'/ban', ['banned' => false])->assertNoContent();
        $this->postJson('/api/auth/login', $credentials)->assertOk();
    }

    public function test_admin_image_upload_and_removal(): void
    {
        $this->withoutMiddleware(RefreshSanctumTokenExpiration::class);
        \Illuminate\Support\Facades\Storage::fake('public');
        Sanctum::actingAs(User::factory()->create(['site_role' => 'admin']));
        $fields = ['name' => 'Путник', 'description' => 'Описание'];
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6BgAAAABJRU5ErkJggg==');
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('avatar.png', $png);
        $url = '/api/admin/resources/travelers';
        $id = $this->post($url, ['attributes_json' => json_encode($fields), 'artwork' => ['image' => $file]],
            ['Accept' => 'application/json'])->assertOk()->json('id');
        $image = $this->getJson($url.'/'.$id)->assertOk()->json('image');
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists(substr($image, strlen('/storage/')));
        $this->putJson($url.'/'.$id, $fields + ['image' => null])->assertOk();
        $this->getJson($url.'/'.$id)->assertJsonPath('image', null);
    }

    public function test_permissions_dashboard_and_account_management(): void
    {
        $this->withoutMiddleware(RefreshSanctumTokenExpiration::class);
        $url = '/api/admin/resources/users';
        $this->getJson('/api/admin/overview')->assertUnauthorized();
        $member = User::factory()->create();
        Sanctum::actingAs($member);
        $this->postJson($url, ['site_role' => 'admin'])->assertForbidden();
        $admin = User::factory()->create();
        $admin->forceFill(['site_role' => 'admin'])->save();
        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/overview')->assertOk()->assertJsonCount(30, 'days');
        $fields = ['name' => 'Тест', 'site_role' => 'user', 'email' => 'new@example.com'];
        $id = $this->postJson($url, $fields + ['password' => 'test-password'])->assertOk()->json('id');
        $this->getJson($url.'/'.$id)->assertOk()->assertJsonMissingPath('password');
        $fields['site_role'] = 'admin';
        $this->putJson($url.'/'.$id, $fields)->assertOk();
        $this->getJson($url.'?search=new@example.com')->assertOk()->assertJsonPath('data.0.site_role', 'admin');
        $this->deleteJson($url.'/'.$admin->id)->assertUnprocessable();
        $this->deleteJson($url.'/'.$id)->assertNoContent();
    }
}
