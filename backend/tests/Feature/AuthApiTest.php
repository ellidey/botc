<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_with_email_name_and_password_confirmation(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'email' => 'user@example.com',
            'name' => 'ZeroOne',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.user.email', 'user@example.com')
            ->assertJsonStructure([
                'message',
                'data' => [
                    'token_type',
                    'access_token',
                    'user' => [
                        'id',
                        'email',
                        'name',
                        'avatar',
                        'email_verified_at',
                    ],
                ],
            ]);
    }

    public function test_register_validation_messages_are_in_russian(): void
    {
        $response = $this->postJson('/api/auth/register', []);

        $response
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Поле email обязательно для заполнения.')
            ->assertJsonPath('errors.name.0', 'Поле имя обязательно для заполнения.')
            ->assertJsonPath('errors.password.0', 'Поле пароль обязательно для заполнения.');
    }

    public function test_user_can_login_by_email_and_password(): void
    {
        $user = User::query()->create([
            'email' => 'user@example.com',
            'name' => 'ZeroOne',
            'password' => 'password123',
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'password123',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.token_type', 'Bearer');
    }

    public function test_user_cannot_login_with_invalid_credentials(): void
    {
        User::query()->create([
            'email' => 'user@example.com',
            'name' => 'ZeroOne',
            'password' => 'password123',
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'user@example.com',
            'password' => 'wrong-password',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonStructure([
                'message',
                'errors' => ['email'],
            ]);
    }

    public function test_authenticated_user_can_get_profile_and_logout(): void
    {
        $user = User::query()->create([
            'email' => 'user@example.com',
            'name' => 'ZeroOne',
            'password' => 'password123',
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/auth/logout')
            ->assertOk();
    }
}
