<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\UpdateAvatarRequest;
use App\Http\Requests\Auth\UpdateEmailRequest;
use App\Http\Requests\Auth\UpdateNameRequest;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Http\Resources\AuthResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    /**
     * Register a new user.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::query()->create([
            'email' => $data['email'],
            'name' => $data['name'],
            'password' => $data['password'],
        ]);

        $token = $user->createToken('auth_token')->plainTextToken;

        return (new AuthResource([
            'access_token' => $token,
            'user' => $user,
        ]))
            ->additional(['message' => 'Регистрация выполнена успешно.'])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Authenticate user by email and password.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::query()->where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json([
                'message' => 'Неверные учетные данные.',
                'errors' => [
                    'email' => ['Неверный email или пароль.'],
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return (new AuthResource([
            'access_token' => $token,
            'user' => $user,
        ]))
            ->additional(['message' => 'Вход выполнен успешно.'])
            ->response();
    }

    /**
     * Return current authenticated user.
     */
    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    /**
     * Revoke current access token.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Вы вышли из аккаунта.',
        ]);
    }

    /**
     * Update current user name.
     */
    public function updateName(UpdateNameRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        if ($user->name !== $data['name']) {
            $user->name = $data['name'];
            $user->save();
        }

        return (new UserResource($user->fresh()))
            ->additional(['message' => 'Ник обновлен.'])
            ->response();
    }

    /**
     * Update current user email.
     */
    public function updateEmail(UpdateEmailRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        if ($user->email !== $data['email']) {
            $user->email = $data['email'];
            $user->email_verified_at = null;
            $user->save();
        }

        return (new UserResource($user->fresh()))
            ->additional(['message' => 'Email обновлен.'])
            ->response();
    }

    /**
     * Update current user password.
     */
    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        if (! Hash::check($data['current_password'], $user->password)) {
            return response()->json([
                'message' => 'Неверный текущий пароль.',
                'errors' => [
                    'current_password' => ['Введен неверный текущий пароль.'],
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user->password = $data['password'];
        $user->save();

        return response()->json([
            'message' => 'Пароль обновлен.',
        ]);
    }

    /**
     * Update current user avatar.
     */
    public function updateAvatar(UpdateAvatarRequest $request): JsonResponse
    {
        $user = $request->user();
        $this->deleteStoredAvatar($user->avatar);

        $path = $request->file('avatar')->store('avatars', 'public');
        $user->avatar = '/storage/'.$path;
        $user->save();

        return (new UserResource($user->fresh()))
            ->additional(['message' => 'Аватар обновлен.'])
            ->response();
    }

    /**
     * Remove previous avatar from local storage.
     */
    private function deleteStoredAvatar(?string $avatarUrl): void
    {
        if (! $avatarUrl) {
            return;
        }

        $parsedPath = parse_url($avatarUrl, PHP_URL_PATH);
        $path = is_string($parsedPath) && $parsedPath !== '' ? $parsedPath : $avatarUrl;

        if (! Str::startsWith($path, '/storage/')) {
            return;
        }

        $storagePath = Str::after($path, '/storage/');

        if ($storagePath === '') {
            return;
        }

        Storage::disk('public')->delete($storagePath);
    }
}
