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
use App\Models\Room;
use App\Models\User;
use App\Services\RoomEventMessageService;
use App\Services\RoomPresenceBroadcaster;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function __construct(
        private readonly RoomPresenceBroadcaster $roomPresenceBroadcaster,
        private readonly RoomEventMessageService $roomEventMessageService,
    ) {
    }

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

        $token = $this->issueAccessToken($user, false);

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
        $remember = $request->boolean('remember');

        $user = User::query()->where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json([
                'message' => 'Неверные учетные данные.',
                'errors' => [
                    'email' => ['Неверный email или пароль.'],
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $token = DB::transaction(function () use ($user, $remember) {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            abort_if($locked->banned_at !== null, 403, 'Аккаунт заблокирован.');
            return $this->issueAccessToken($locked, $remember);
        });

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
        $user = $request->user();
        $previousRoomId = $user?->room_id;
        $previousSeat = $user?->table_seat;
        $room = null;

        if ($previousRoomId !== null) {
            $room = Room::query()
                ->select(['id', 'identifier'])
                ->find($previousRoomId);
        }

        if ($user !== null && ($user->room_id !== null || $user->table_seat !== null)) {
            $user->forceFill([
                'room_id' => null,
                'table_seat' => null,
            ])->save();
        }

        $freshUser = $user?->fresh();
        if ($freshUser !== null && $room !== null) {
            if (is_string($previousSeat) && trim($previousSeat) !== '') {
                $seatLeaveMessage = $this->roomEventMessageService->createSeatLeaveMessage($room, $freshUser, $previousSeat);
                $this->roomPresenceBroadcaster->broadcastSeatLeave($freshUser, $room, $previousSeat);
                if ($seatLeaveMessage !== null) {
                    $this->roomPresenceBroadcaster->broadcastTableMessage($room, $seatLeaveMessage);
                }
            }

            $tableLeaveMessage = $this->roomEventMessageService->createTableLeaveMessage($room, $freshUser);
            $this->roomPresenceBroadcaster->broadcastTableLeave($freshUser, $room, $previousSeat);
            if ($tableLeaveMessage !== null) {
                $this->roomPresenceBroadcaster->broadcastTableMessage($room, $tableLeaveMessage);
            }
        }

        $user?->forceFill(['last_seen_at' => now()])->saveQuietly();
        $user?->currentAccessToken()?->delete();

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

        $freshUser = $user->fresh() ?? $user;
        $this->broadcastProfileUpdateForRoom($freshUser);

        return (new UserResource($freshUser))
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
        $previousAvatar = $user->avatar;

        $path = $request->file('avatar')->store('avatars', 'public');

        if (! is_string($path) || $path === '') {
            return response()->json([
                'message' => 'Не удалось сохранить аватар.',
                'errors' => [
                    'avatar' => ['Не удалось сохранить файл аватара.'],
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user->avatar = '/storage/'.$path;
        $user->save();
        $this->deleteStoredAvatar($previousAvatar);

        $freshUser = $user->fresh() ?? $user;
        $this->broadcastProfileUpdateForRoom($freshUser);

        return (new UserResource($freshUser))
            ->additional(['message' => 'Аватар обновлен.'])
            ->response();
    }

    /**
     * Create sanctum token with sliding expiration by remember mode.
     */
    private function issueAccessToken(User $user, bool $remember): string
    {
        $ttlMinutes = $remember
            ? (int) config('sanctum.remember_me_ttl_minutes', 43_200)
            : (int) config('sanctum.session_ttl_minutes', 60);

        $abilities = $remember ? ['api', 'remember'] : ['api'];
        $expiresAt = now()->addMinutes($ttlMinutes);

        $user->forceFill(['last_seen_at' => now()])->saveQuietly();

        return $user->createToken('auth_token', $abilities, $expiresAt)->plainTextToken;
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

    /**
     * Broadcast profile updates to the room where user is currently present.
     */
    private function broadcastProfileUpdateForRoom(User $user): void
    {
        if ($user->room_id === null) {
            return;
        }

        $room = Room::query()
            ->select(['id', 'identifier'])
            ->find($user->room_id);

        if ($room === null) {
            return;
        }

        $this->roomPresenceBroadcaster->broadcastSync($room, $user);
    }
}
