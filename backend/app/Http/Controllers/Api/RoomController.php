<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Room\StoreRoomCommonMessageRequest;
use App\Http\Requests\Room\StoreRoomPrivateMessageRequest;
use App\Http\Requests\Room\StoreRoomSeatReleaseRequest;
use App\Http\Requests\Room\StoreRoomStorytellerMessageRequest;
use App\Http\Requests\Room\StoreRoomRequest;
use App\Http\Requests\Room\UpdateRoomCloseRequest;
use App\Http\Requests\Room\UpdateRoomHandRaisedRequest;
use App\Http\Requests\Room\UpdateRoomSeatRequest;
use App\Http\Requests\Room\UpdateRoomSeatsConfigRequest;
use App\Http\Requests\Room\UpdateRoomScriptRequest;
use App\Http\Requests\Room\UpdateRoomTimerRequest;
use App\Http\Resources\RoomResource;
use App\Http\Resources\UserResource;
use App\Models\Room;
use App\Models\Script;
use App\Models\User;
use App\Services\RoomEventMessageService;
use App\Services\RoomPresenceBroadcaster;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class RoomController extends Controller
{
    private const DEFAULT_TABLE_SEAT_IDS = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12];

    public function __construct(
        private readonly RoomPresenceBroadcaster $roomPresenceBroadcaster,
        private readonly RoomEventMessageService $roomEventMessageService,
    ) {
    }

    /**
     * Display a listing of rooms for all users.
     */
    public function index(): AnonymousResourceCollection
    {
        $rooms = Room::query()
            ->with(['creator:id,name,avatar', 'script:id,name,image,description,color'])
            ->where('type', Room::TYPE_PUBLIC)
            ->latest('id')
            ->get();

        return RoomResource::collection($rooms);
    }

    /**
     * Return current active room for authenticated user.
     */
    public function current(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->room_id === null) {
            return response()->json([
                'data' => null,
            ]);
        }

        $room = Room::query()
            ->with(['creator:id,name,avatar', 'script:id,name,image,description,color'])
            ->find($user->room_id);

        if ($room === null) {
            $user->forceFill([
                'room_id' => null,
                'table_seat' => null,
                'hand_raised' => false,
            ])->save();

            return response()->json([
                'data' => null,
            ]);
        }

        return (new RoomResource($room))->response();
    }

    /**
     * Display the specified room by identifier.
     */
    public function show(string $identifier): RoomResource
    {
        $room = Room::query()
            ->with(['creator:id,name,avatar', 'script:id,name,image,description,color,json'])
            ->where('identifier', $identifier)
            ->firstOrFail();

        return new RoomResource($room);
    }

    /**
     * Display available scripts from database.
     */
    public function scripts(): JsonResponse
    {
        $scripts = Script::query()
            ->select(['id', 'name', 'image', 'description', 'color'])
            ->orderBy('id')
            ->get()
            ->map(fn (Script $script) => $this->serializeScriptPayload($script))
            ->filter(fn (mixed $script) => is_array($script))
            ->values()
            ->all();

        return response()->json([
            'data' => $scripts,
        ]);
    }

    /**
     * Return current presence snapshot for the room.
     */
    public function presence(Request $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->select([
                'id',
                'identifier',
                'table_seat_ids',
                'timer_duration_seconds',
                'timer_started_at',
                'timer_ends_at',
                'timer_paused_at',
                'timer_remaining_seconds',
                'timer_pause_on_nominations',
            ])
            ->where('identifier', $identifier)
            ->firstOrFail();

        $user = $request->user();

        if ((int) $user->room_id !== (int) $room->id) {
            return response()->json([
                'message' => 'Вы не находитесь в этой комнате.',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($request->boolean('sync_messages')) {
            $messages = $this->roomEventMessageService->roomMessages($room);
            $this->roomPresenceBroadcaster->broadcastMessageSync($room, $messages);

            $privateMessages = $this->roomEventMessageService->storytellerDirectMessagesForUser($room, $user);
            $this->roomPresenceBroadcaster->broadcastPrivateMessageSync($room, $user, $privateMessages);
        }

        return response()->json([
            'data' => [
                'room' => [
                    'id' => $room->id,
                    'identifier' => $room->identifier,
                    'table_seat_ids' => $this->normalizeRoomSeatIds($room->table_seat_ids),
                    'timer' => $this->serializeRoomTimerPayload($room),
                ],
                'members' => $this->roomPresenceBroadcaster->membersSnapshot($room),
            ],
        ]);
    }

    /**
     * Store a newly created room.
     */
    public function store(StoreRoomRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();
        $firstScriptId = Script::query()
            ->orderBy('id')
            ->value('id');

        if ($firstScriptId === null) {
            return response()->json([
                'message' => 'Не найден ни один сценарий.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $room = Room::query()->create([
            'identifier' => $data['identifier'],
            'type' => $data['type'],
            'script_id' => $firstScriptId,
            'creator_id' => $user->id,
            'table_seat_ids' => self::DEFAULT_TABLE_SEAT_IDS,
        ]);

        $user->forceFill([
            'room_id' => $room->id,
            'table_seat' => 'storyteller',
            'hand_raised' => false,
        ])->save();

        $freshUser = $user->fresh() ?? $user;
        $tableJoinMessage = $this->roomEventMessageService->createTableJoinMessage($room, $freshUser);
        $this->roomPresenceBroadcaster->broadcastTableJoin($freshUser, $room);
        if ($tableJoinMessage !== null) {
            $this->roomPresenceBroadcaster->broadcastTableMessage($room, $tableJoinMessage);
        }

        $seatJoinMessage = $this->roomEventMessageService->createSeatJoinMessage($room, $freshUser, 'storyteller');
        $this->roomPresenceBroadcaster->broadcastSeatJoin($freshUser, $room, 'storyteller');
        if ($seatJoinMessage !== null) {
            $this->roomPresenceBroadcaster->broadcastTableMessage($room, $seatJoinMessage);
        }

        return (new RoomResource($room->load(['creator:id,name,avatar', 'script:id,name,image,description,color'])))
            ->additional(['message' => 'Комната создана.'])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Schedule room closing time.
     */
    public function updateCloseAt(UpdateRoomCloseRequest $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->with(['creator:id,name,avatar', 'script:id,name,image,description,color'])
            ->where('identifier', $identifier)
            ->firstOrFail();

        $closeInMinutes = $request->validated('close_in_minutes');
        $room->closed_at = $closeInMinutes === null
            ? null
            : now()->addMinutes((int) $closeInMinutes);
        $room->save();

        return (new RoomResource($room->fresh(['creator:id,name,avatar', 'script:id,name,image,description,color'])))
            ->additional(['message' => 'Время закрытия комнаты обновлено.'])
            ->response();
    }

    /**
     * Change room script (storyteller only).
     */
    public function updateScript(UpdateRoomScriptRequest $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->select(['id', 'identifier', 'script_id'])
            ->where('identifier', $identifier)
            ->firstOrFail();

        $user = $request->user();

        if ((int) $user->room_id !== (int) $room->id) {
            return response()->json([
                'message' => 'Вы не находитесь в этой комнате.',
            ], Response::HTTP_FORBIDDEN);
        }

        if (trim((string) $user->table_seat) !== 'storyteller') {
            return response()->json([
                'message' => 'Только ведущий может менять сценарий.',
            ], Response::HTTP_FORBIDDEN);
        }

        $scriptId = (int) $request->validated('script_id');
        $script = Script::query()
            ->select(['id', 'name', 'image', 'description', 'color', 'json'])
            ->findOrFail($scriptId);

        if ((int) $room->script_id !== (int) $script->id) {
            $room->forceFill([
                'script_id' => $script->id,
            ])->save();
        }

        $scriptPayload = $this->serializeScriptPayload($script, true);
        $socketScriptPayload = $this->serializeScriptPayload($script, false);
        $this->roomPresenceBroadcaster->broadcastScriptUpdated($room, $socketScriptPayload);

        return response()->json([
            'data' => [
                'script' => $scriptPayload,
            ],
            'message' => 'Сценарий комнаты обновлен.',
        ]);
    }

    /**
     * Start or replace room timer (storyteller only).
     */
    public function updateTimer(UpdateRoomTimerRequest $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->select([
                'id',
                'identifier',
                'creator_id',
                'timer_duration_seconds',
                'timer_started_at',
                'timer_ends_at',
                'timer_paused_at',
                'timer_remaining_seconds',
                'timer_pause_on_nominations',
            ])
            ->where('identifier', $identifier)
            ->firstOrFail();

        $user = $request->user();
        if ((int) $user->room_id !== (int) $room->id) {
            return response()->json([
                'message' => 'Вы не находитесь в этой комнате.',
            ], Response::HTTP_FORBIDDEN);
        }

        if (trim((string) $user->table_seat) !== 'storyteller') {
            return response()->json([
                'message' => 'Только ведущий может управлять таймером.',
            ], Response::HTTP_FORBIDDEN);
        }

        $unit = (string) $request->validated('unit');
        $value = (int) $request->validated('value');
        $pauseOnNominations = (bool) $request->validated('pause_on_nominations', false);
        $durationSeconds = $unit === 'minutes'
            ? (int) max(1, min(86_400, $value * 60))
            : (int) max(1, min(86_400, $value));

        $startedAt = now();
        $endsAt = (clone $startedAt)->addSeconds($durationSeconds);

        $room->forceFill([
            'timer_duration_seconds' => $durationSeconds,
            'timer_started_at' => $startedAt,
            'timer_ends_at' => $endsAt,
            'timer_paused_at' => null,
            'timer_remaining_seconds' => null,
            'timer_pause_on_nominations' => $pauseOnNominations,
        ])->save();

        $timerPayload = $this->serializeRoomTimerPayload($room->fresh() ?? $room);
        $this->roomPresenceBroadcaster->broadcastTimerUpdated($room, $timerPayload);

        return response()->json([
            'data' => [
                'timer' => $timerPayload,
            ],
            'message' => 'Таймер запущен.',
        ]);
    }

    /**
     * Clear current room timer (storyteller only).
     */
    public function clearTimer(Request $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->select([
                'id',
                'identifier',
                'creator_id',
                'timer_duration_seconds',
                'timer_started_at',
                'timer_ends_at',
                'timer_paused_at',
                'timer_remaining_seconds',
                'timer_pause_on_nominations',
            ])
            ->where('identifier', $identifier)
            ->firstOrFail();

        $user = $request->user();
        if ((int) $user->room_id !== (int) $room->id) {
            return response()->json([
                'message' => 'Вы не находитесь в этой комнате.',
            ], Response::HTTP_FORBIDDEN);
        }

        if (trim((string) $user->table_seat) !== 'storyteller') {
            return response()->json([
                'message' => 'Только ведущий может управлять таймером.',
            ], Response::HTTP_FORBIDDEN);
        }

        $room->forceFill([
            'timer_duration_seconds' => null,
            'timer_started_at' => null,
            'timer_ends_at' => null,
            'timer_paused_at' => null,
            'timer_remaining_seconds' => null,
            'timer_pause_on_nominations' => false,
        ])->save();

        $timerPayload = $this->serializeRoomTimerPayload($room->fresh() ?? $room);
        $this->roomPresenceBroadcaster->broadcastTimerUpdated($room, $timerPayload);

        return response()->json([
            'data' => [
                'timer' => $timerPayload,
            ],
            'message' => 'Таймер остановлен.',
        ]);
    }

    /**
     * Update raised hand state for authenticated user in room.
     */
    public function updateHandRaised(
        UpdateRoomHandRaisedRequest $request,
        string $identifier,
    ): JsonResponse {
        $room = Room::query()
            ->select(['id', 'identifier'])
            ->where('identifier', $identifier)
            ->firstOrFail();

        $user = $request->user();
        if ((int) $user->room_id !== (int) $room->id) {
            return response()->json([
                'message' => 'Вы не находитесь в этой комнате.',
            ], Response::HTTP_FORBIDDEN);
        }

        if (trim((string) $user->table_seat) === '') {
            return response()->json([
                'message' => 'Наблюдатели не могут поднимать руку.',
            ], Response::HTTP_FORBIDDEN);
        }

        $nextHandRaised = (bool) $request->validated('hand_raised');
        $currentHandRaised = (bool) ($user->hand_raised ?? false);

        if ($currentHandRaised !== $nextHandRaised) {
            $user->forceFill([
                'hand_raised' => $nextHandRaised,
            ])->save();
        }

        $freshUser = $user->fresh() ?? $user;
        $this->roomPresenceBroadcaster->broadcastHandRaisedUpdated(
            $room,
            $freshUser,
            (bool) ($freshUser->hand_raised ?? false),
        );

        return (new UserResource($freshUser))
            ->additional([
                'message' => $nextHandRaised ? 'Рука поднята.' : 'Рука опущена.',
            ])
            ->response();
    }

    /**
     * Join room by identifier and bind authenticated user to it.
     */
    public function join(Request $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->select(['id', 'identifier', 'creator_id'])
            ->where('identifier', $identifier)
            ->firstOrFail();

        $user = $request->user();
        $previousRoomId = $user->room_id;
        $previousSeat = $user->table_seat;
        $joinedSameRoom = $previousRoomId !== null && (int) $previousRoomId === (int) $room->id;
        $previousRoom = null;

        if ($previousRoomId !== null && ! $joinedSameRoom) {
            $previousRoom = Room::query()
                ->select(['id', 'identifier'])
                ->find($previousRoomId);
        }

        $isStoryteller = (int) $room->creator_id === (int) $user->id;
        $nextSeat = $isStoryteller
            ? 'storyteller'
            : ($joinedSameRoom ? $user->table_seat : null);

        $user->forceFill([
            'room_id' => $room->id,
            'table_seat' => $nextSeat,
            'hand_raised' => $joinedSameRoom ? (bool) ($user->hand_raised ?? false) : false,
        ])->save();

        $freshUser = $user->fresh() ?? $user;
        if ($previousRoom !== null) {
            if (is_string($previousSeat) && trim($previousSeat) !== '') {
                $seatLeaveMessage = $this->roomEventMessageService->createSeatLeaveMessage(
                    $previousRoom,
                    $freshUser,
                    $previousSeat,
                );
                $this->roomPresenceBroadcaster->broadcastSeatLeave(
                    $freshUser,
                    $previousRoom,
                    $previousSeat,
                );
                if ($seatLeaveMessage !== null) {
                    $this->roomPresenceBroadcaster->broadcastTableMessage($previousRoom, $seatLeaveMessage);
                }
            }

            $tableLeaveMessage = $this->roomEventMessageService->createTableLeaveMessage($previousRoom, $freshUser);
            $this->roomPresenceBroadcaster->broadcastTableLeave(
                $freshUser,
                $previousRoom,
                $previousSeat,
            );
            if ($tableLeaveMessage !== null) {
                $this->roomPresenceBroadcaster->broadcastTableMessage($previousRoom, $tableLeaveMessage);
            }
        }

        if ($joinedSameRoom) {
            $this->roomPresenceBroadcaster->broadcastSync($room, $freshUser);
        } else {
            $tableJoinMessage = $this->roomEventMessageService->createTableJoinMessage($room, $freshUser);
            $this->roomPresenceBroadcaster->broadcastTableJoin($freshUser, $room);
            if ($tableJoinMessage !== null) {
                $this->roomPresenceBroadcaster->broadcastTableMessage($room, $tableJoinMessage);
            }

            if (is_string($nextSeat) && trim($nextSeat) !== '') {
                $seatJoinMessage = $this->roomEventMessageService->createSeatJoinMessage($room, $freshUser, $nextSeat);
                $this->roomPresenceBroadcaster->broadcastSeatJoin($freshUser, $room, $nextSeat);
                if ($seatJoinMessage !== null) {
                    $this->roomPresenceBroadcaster->broadcastTableMessage($room, $seatJoinMessage);
                }
            }
        }

        return (new UserResource($freshUser))
            ->additional(['message' => 'Пользователь присоединен к комнате.'])
            ->response();
    }

    /**
     * Send message to common room chat.
     */
    public function sendCommonMessage(StoreRoomCommonMessageRequest $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->select(['id', 'identifier'])
            ->where('identifier', $identifier)
            ->firstOrFail();

        $user = $request->user();
        if ((int) $user->room_id !== (int) $room->id) {
            return response()->json([
                'message' => 'Вы не находитесь в этой комнате.',
            ], Response::HTTP_FORBIDDEN);
        }

        $tableSeat = trim((string) $user->table_seat);
        if ($tableSeat === '') {
            return response()->json([
                'message' => 'Наблюдатели не могут отправлять сообщения в общий чат.',
            ], Response::HTTP_FORBIDDEN);
        }

        $text = (string) $request->validated('text');
        $message = $this->roomEventMessageService->createCommonMessage($room, $user, $text);
        if ($message === null) {
            return response()->json([
                'message' => 'Не удалось отправить сообщение.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->roomPresenceBroadcaster->broadcastCommonMessage($room, $message);

        return response()->json([
            'data' => $message,
            'message' => 'Сообщение отправлено.',
        ], Response::HTTP_CREATED);
    }

    /**
     * Send direct message to storyteller in current room.
     */
    public function sendStorytellerMessage(
        StoreRoomStorytellerMessageRequest $request,
        string $identifier,
    ): JsonResponse {
        $room = Room::query()
            ->select(['id', 'identifier'])
            ->where('identifier', $identifier)
            ->firstOrFail();

        $user = $request->user();
        if ((int) $user->room_id !== (int) $room->id) {
            return response()->json([
                'message' => 'Вы не находитесь в этой комнате.',
            ], Response::HTTP_FORBIDDEN);
        }

        $storyteller = $this->resolveStorytellerForRoom($room);
        if (!$storyteller instanceof User) {
            return response()->json([
                'message' => 'В этой комнате сейчас нет ведущего.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ((int) $storyteller->id === (int) $user->id) {
            return response()->json([
                'message' => 'Ведущий не может отправить сообщение самому себе.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $text = (string) $request->validated('text');
        $message = $this->roomEventMessageService->createDirectMessage($room, $user, $storyteller, $text);
        if ($message === null) {
            return response()->json([
                'message' => 'Не удалось отправить сообщение ведущему.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->roomPresenceBroadcaster->broadcastPrivateMessage(
            $room,
            $message,
            [(int) $user->id, (int) $storyteller->id],
        );

        return response()->json([
            'data' => $message,
            'message' => 'Сообщение ведущему отправлено.',
        ], Response::HTTP_CREATED);
    }
    /**
     * Send direct private message inside room.
     *
     * Allowed:
     * - storyteller -> any room member (except self)
     * - seated player -> neighboring seated player only
     */
    public function sendPrivateMessage(
        StoreRoomPrivateMessageRequest $request,
        string $identifier,
    ): JsonResponse {
        $room = Room::query()
            ->select(['id', 'identifier', 'table_seat_ids'])
            ->where('identifier', $identifier)
            ->firstOrFail();

        $user = $request->user();
        if ((int) $user->room_id !== (int) $room->id) {
            return response()->json([
                'message' => 'Вы не находитесь в этой комнате.',
            ], Response::HTTP_FORBIDDEN);
        }

        $storyteller = $this->resolveStorytellerForRoom($room);
        if (! $storyteller instanceof User) {
            return response()->json([
                'message' => 'В этой комнате сейчас нет ведущего.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $recipientId = (int) $request->validated('recipient_id');
        $recipient = User::query()
            ->select(['id', 'name', 'avatar', 'room_id', 'table_seat'])
            ->where('room_id', $room->id)
            ->where('id', $recipientId)
            ->first();

        if (! $recipient instanceof User) {
            return response()->json([
                'message' => 'Получатель не найден в этой комнате.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ((int) $recipient->id === (int) $user->id) {
            return response()->json([
                'message' => 'Нельзя отправить личное сообщение самому себе.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $senderIsStoryteller = (int) $storyteller->id === (int) $user->id;
        $recipientIsStoryteller = (int) $storyteller->id === (int) $recipient->id;

        if (! $senderIsStoryteller) {
            $senderSeatId = $this->extractSeatNumber($user->table_seat);
            if ($senderSeatId === null) {
                return response()->json([
                    'message' => 'Наблюдатели не могут отправлять личные сообщения игрокам.',
                ], Response::HTTP_FORBIDDEN);
            }

            if ($recipientIsStoryteller) {
                return response()->json([
                    'message' => 'Для сообщений ведущему используйте чат с ведущим.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            $recipientSeatId = $this->extractSeatNumber($recipient->table_seat);
            if ($recipientSeatId === null) {
                return response()->json([
                    'message' => 'Получатель не занимает место за столом.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            if (! $this->areNeighborSeats($room, $senderSeatId, $recipientSeatId)) {
                return response()->json([
                    'message' => 'Личные сообщения между игроками доступны только соседним местам.',
                ], Response::HTTP_FORBIDDEN);
            }
        }

        $text = (string) $request->validated('text');
        $message = $this->roomEventMessageService->createDirectMessage($room, $user, $recipient, $text);
        if ($message === null) {
            return response()->json([
                'message' => 'Не удалось отправить личное сообщение.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $recipientUserIds = [(int) $user->id, (int) $recipient->id];
        if (! $senderIsStoryteller && ! $recipientIsStoryteller) {
            $recipientUserIds[] = (int) $storyteller->id;
        }

        $this->roomPresenceBroadcaster->broadcastPrivateMessage(
            $room,
            $message,
            array_values(array_unique($recipientUserIds)),
        );

        return response()->json([
            'data' => $message,
            'message' => 'Личное сообщение отправлено.',
        ], Response::HTTP_CREATED);
    }

    /**
     * Storyteller releases player seat and moves player to spectators.
     */
    public function releaseSeatForUser(
        StoreRoomSeatReleaseRequest $request,
        string $identifier,
    ): JsonResponse {
        $room = Room::query()
            ->select(['id', 'identifier'])
            ->where('identifier', $identifier)
            ->firstOrFail();

        $user = $request->user();
        if ((int) $user->room_id !== (int) $room->id) {
            return response()->json([
                'message' => 'Вы не находитесь в этой комнате.',
            ], Response::HTTP_FORBIDDEN);
        }

        $storyteller = $this->resolveStorytellerForRoom($room);
        if (! $storyteller instanceof User) {
            return response()->json([
                'message' => 'В этой комнате сейчас нет ведущего.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ((int) $storyteller->id !== (int) $user->id) {
            return response()->json([
                'message' => 'Освобождать места участников может только ведущий.',
            ], Response::HTTP_FORBIDDEN);
        }

        $targetUserId = (int) $request->validated('user_id');
        $targetUser = User::query()
            ->select(['id', 'name', 'avatar', 'room_id', 'table_seat', 'hand_raised'])
            ->where('room_id', $room->id)
            ->where('id', $targetUserId)
            ->first();

        if (! $targetUser instanceof User) {
            return response()->json([
                'message' => 'Участник не найден в этой комнате.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ((int) $targetUser->id === (int) $storyteller->id) {
            return response()->json([
                'message' => 'Место ведущего освобождается через его собственную кнопку.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $previousSeat = $targetUser->table_seat;
        if (! is_string($previousSeat) || trim($previousSeat) === '') {
            return (new UserResource($targetUser->fresh() ?? $targetUser))
                ->additional(['message' => 'Участник уже является наблюдателем.'])
                ->response();
        }

        $targetHandRaised = (bool) ($targetUser->hand_raised ?? false);
        $targetUser->forceFill([
            'table_seat' => null,
            'hand_raised' => false,
        ])->save();

        $freshTargetUser = $targetUser->fresh() ?? $targetUser;
        if ($targetHandRaised) {
            $this->roomPresenceBroadcaster->broadcastHandRaisedUpdated($room, $freshTargetUser, false);
        }
        $seatLeaveMessage = $this->roomEventMessageService->createSeatLeaveMessage(
            $room,
            $freshTargetUser,
            $previousSeat,
        );
        $this->roomPresenceBroadcaster->broadcastSeatLeave(
            $freshTargetUser,
            $room,
            $previousSeat,
        );
        if ($seatLeaveMessage !== null) {
            $this->roomPresenceBroadcaster->broadcastTableMessage($room, $seatLeaveMessage);
        }

        return (new UserResource($freshTargetUser))
            ->additional(['message' => 'Место участника освобождено.'])
            ->response();
    }

    /**
     * Update visible chairs configuration for room table.
     */
    public function updateSeatsConfig(
        UpdateRoomSeatsConfigRequest $request,
        string $identifier,
    ): JsonResponse {
        $room = Room::query()
            ->select(['id', 'identifier', 'creator_id', 'table_seat_ids'])
            ->where('identifier', $identifier)
            ->firstOrFail();

        $user = $request->user();
        if ((int) $user->room_id !== (int) $room->id) {
            return response()->json([
                'message' => 'Вы не находитесь в этой комнате.',
            ], Response::HTTP_FORBIDDEN);
        }

        $isStoryteller = (int) $room->creator_id === (int) $user->id
            || $user->table_seat === 'storyteller';

        if (! $isStoryteller) {
            return response()->json([
                'message' => 'Управлять стульями может только ведущий.',
            ], Response::HTTP_FORBIDDEN);
        }

        $requestedSeatIds = $this->normalizeRoomSeatIds($request->validated('table_seat_ids'));
        $occupiedSeatIds = $this->occupiedRoomSeatIds($room);
        $nextSeatIds = $this->mergeSeatIds($requestedSeatIds, $occupiedSeatIds);

        $room->forceFill([
            'table_seat_ids' => $nextSeatIds,
        ])->save();

        $this->roomPresenceBroadcaster->broadcastSync($room, $user->fresh() ?? $user);

        return response()->json([
            'data' => [
                'room_id' => $room->id,
                'identifier' => $room->identifier,
                'table_seat_ids' => $nextSeatIds,
            ],
            'message' => 'Список стульев обновлен.',
        ]);
    }

    /**
     * Update authenticated user table seat inside room.
     */
    public function updateSeat(UpdateRoomSeatRequest $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->select(['id', 'identifier', 'creator_id'])
            ->where('identifier', $identifier)
            ->firstOrFail();

        $user = $request->user();
        if ((int) $user->room_id !== (int) $room->id) {
            return response()->json([
                'message' => 'Вы не находитесь в этой комнате.',
            ], Response::HTTP_FORBIDDEN);
        }

        if ((int) $room->creator_id === (int) $user->id || $user->table_seat === 'storyteller') {
            return response()->json([
                'message' => 'Рассказчик не может занимать место игрока.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $nextSeat = (string) $request->validated('table_seat');
        $occupiedByAnotherUser = User::query()
            ->where('room_id', $room->id)
            ->where('table_seat', $nextSeat)
            ->where('id', '!=', $user->id)
            ->exists();

        if ($occupiedByAnotherUser) {
            return response()->json([
                'message' => 'Это место уже занято.',
                'errors' => [
                    'table_seat' => ['Это место уже занято другим игроком.'],
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $previousSeat = $user->table_seat;
        if ($previousSeat !== $nextSeat) {
            $user->forceFill([
                'table_seat' => $nextSeat,
            ])->save();

            $freshUser = $user->fresh() ?? $user;
            if (is_string($previousSeat) && trim($previousSeat) !== '') {
                $seatLeaveMessage = $this->roomEventMessageService->createSeatLeaveMessage(
                    $room,
                    $freshUser,
                    $previousSeat,
                );
                $this->roomPresenceBroadcaster->broadcastSeatLeave($freshUser, $room, $previousSeat);
                if ($seatLeaveMessage !== null) {
                    $this->roomPresenceBroadcaster->broadcastTableMessage($room, $seatLeaveMessage);
                }
            }

            $seatJoinMessage = $this->roomEventMessageService->createSeatJoinMessage($room, $freshUser, $nextSeat);
            $this->roomPresenceBroadcaster->broadcastSeatJoin($freshUser, $room, $nextSeat);
            if ($seatJoinMessage !== null) {
                $this->roomPresenceBroadcaster->broadcastTableMessage($room, $seatJoinMessage);
            }
        } else {
            $freshUser = $user->fresh() ?? $user;
        }

        return (new UserResource($freshUser))
            ->additional(['message' => 'Место за столом обновлено.'])
            ->response();
    }

    /**
     * Leave current table seat and stay in room as spectator.
     */
    public function leaveSeat(Request $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->select(['id', 'identifier'])
            ->where('identifier', $identifier)
            ->firstOrFail();

        $user = $request->user();
        if ((int) $user->room_id !== (int) $room->id) {
            return response()->json([
                'message' => 'Вы не находитесь в этой комнате.',
            ], Response::HTTP_FORBIDDEN);
        }

        $previousSeat = $user->table_seat;
        if (!is_string($previousSeat) || trim($previousSeat) === '') {
            $freshUser = $user->fresh() ?? $user;

            return (new UserResource($freshUser))
                ->additional(['message' => 'Вы уже находитесь в наблюдателях.'])
                ->response();
        }

        $handRaisedBeforeLeave = (bool) ($user->hand_raised ?? false);
        $user->forceFill([
            'table_seat' => null,
            'hand_raised' => false,
        ])->save();

        $freshUser = $user->fresh() ?? $user;
        if ($handRaisedBeforeLeave) {
            $this->roomPresenceBroadcaster->broadcastHandRaisedUpdated($room, $freshUser, false);
        }
        $seatLeaveMessage = $this->roomEventMessageService->createSeatLeaveMessage(
            $room,
            $freshUser,
            $previousSeat,
        );
        $this->roomPresenceBroadcaster->broadcastSeatLeave(
            $freshUser,
            $room,
            $previousSeat,
        );
        if ($seatLeaveMessage !== null) {
            $this->roomPresenceBroadcaster->broadcastTableMessage($room, $seatLeaveMessage);
        }

        return (new UserResource($freshUser))
            ->additional(['message' => 'Вы покинули место и стали наблюдателем.'])
            ->response();
    }

    /**
     * Leave room and clear room binding for authenticated user.
     */
    public function leave(Request $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->select(['id', 'identifier'])
            ->where('identifier', $identifier)
            ->firstOrFail();

        $user = $request->user();
        $previousRoomId = $user->room_id;
        $previousSeat = $user->table_seat;

        if ($previousRoomId === null && $previousSeat === null) {
            return (new UserResource($user->fresh()))
                ->additional(['message' => 'Пользователь покинул комнату.'])
                ->response();
        }

        if ($previousRoomId !== null && (int) $previousRoomId !== (int) $room->id) {
            return (new UserResource($user->fresh()))
                ->additional(['message' => 'Пользователь не состоит в указанной комнате.'])
                ->response();
        }

        $roomForBroadcast = $previousRoomId === null ? null : $room;

        $user->forceFill([
            'room_id' => null,
            'table_seat' => null,
            'hand_raised' => false,
        ])->save();

        $freshUser = $user->fresh() ?? $user;
        if ($roomForBroadcast !== null) {
            if (is_string($previousSeat) && trim($previousSeat) !== '') {
                $seatLeaveMessage = $this->roomEventMessageService->createSeatLeaveMessage(
                    $roomForBroadcast,
                    $freshUser,
                    $previousSeat,
                );
                $this->roomPresenceBroadcaster->broadcastSeatLeave(
                    $freshUser,
                    $roomForBroadcast,
                    $previousSeat,
                );
                if ($seatLeaveMessage !== null) {
                    $this->roomPresenceBroadcaster->broadcastTableMessage($roomForBroadcast, $seatLeaveMessage);
                }
            }

            $tableLeaveMessage = $this->roomEventMessageService->createTableLeaveMessage($roomForBroadcast, $freshUser);
            $this->roomPresenceBroadcaster->broadcastTableLeave(
                $freshUser,
                $roomForBroadcast,
                $previousSeat,
            );
            if ($tableLeaveMessage !== null) {
                $this->roomPresenceBroadcaster->broadcastTableMessage($roomForBroadcast, $tableLeaveMessage);
            }
        }

        return (new UserResource($freshUser))
            ->additional(['message' => 'Пользователь покинул комнату.'])
            ->response();
    }

    /**
     * Normalize room chairs list from payload/storage.
     *
     * @param  mixed  $value
     * @return array<int, int>
     */
    private function normalizeRoomSeatIds(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $value = $decoded;
            }
        }

        if (!is_array($value)) {
            return self::DEFAULT_TABLE_SEAT_IDS;
        }

        $uniqueSeatIds = [];

        foreach ($value as $seatId) {
            $parsedSeatId = is_numeric($seatId) ? (int) $seatId : 0;
            if ($parsedSeatId < 1 || $parsedSeatId > 20) {
                continue;
            }

            $uniqueSeatIds[$parsedSeatId] = $parsedSeatId;
        }

        if ($uniqueSeatIds === []) {
            return [];
        }

        ksort($uniqueSeatIds);

        return array_values($uniqueSeatIds);
    }

    /**
     * Parse numeric seat from room user seat value.
     */
    private function extractSeatNumber(mixed $tableSeat): ?int
    {
        $value = strtolower(trim((string) $tableSeat));
        if ($value === '') {
            return null;
        }

        if (preg_match('/^seat[-_\s]?(\d+)$/', $value, $matches) !== 1) {
            if (preg_match('/^(\d+)$/', $value, $matches) !== 1) {
                return null;
            }
        }

        $seatId = (int) ($matches[1] ?? 0);

        return $seatId >= 1 && $seatId <= 20 ? $seatId : null;
    }

    /**
     * List occupied numeric seats in room.
     *
     * @return array<int, int>
     */
    private function occupiedRoomSeatIds(Room $room): array
    {
        $occupiedSeatIds = [];

        User::query()
            ->where('room_id', $room->id)
            ->whereNotNull('table_seat')
            ->pluck('table_seat')
            ->each(function (mixed $tableSeat) use (&$occupiedSeatIds): void {
                $seatId = $this->extractSeatNumber($tableSeat);
                if ($seatId === null) {
                    return;
                }

                $occupiedSeatIds[$seatId] = $seatId;
            });

        if ($occupiedSeatIds === []) {
            return [];
        }

        ksort($occupiedSeatIds);

        return array_values($occupiedSeatIds);
    }

    /**
     * Merge requested chairs with occupied seats and return sorted unique list.
     *
     * @param  array<int, int>  $requestedSeatIds
     * @param  array<int, int>  $occupiedSeatIds
     * @return array<int, int>
     */
    private function mergeSeatIds(array $requestedSeatIds, array $occupiedSeatIds): array
    {
        $merged = [];

        foreach (array_merge($requestedSeatIds, $occupiedSeatIds) as $seatId) {
            $normalizedSeatId = $this->extractSeatNumber($seatId);
            if ($normalizedSeatId === null) {
                continue;
            }

            $merged[$normalizedSeatId] = $normalizedSeatId;
        }

        if ($merged === []) {
            return [];
        }

        ksort($merged);

        return array_values($merged);
    }

    /**
     * Check that two seats are adjacent in current visible chair order.
     */
    private function areNeighborSeats(Room $room, int $leftSeatId, int $rightSeatId): bool
    {
        if ($leftSeatId < 1 || $rightSeatId < 1 || $leftSeatId === $rightSeatId) {
            return false;
        }

        $seatIds = $this->mergeSeatIds(
            $this->normalizeRoomSeatIds($room->table_seat_ids),
            $this->occupiedRoomSeatIds($room),
        );
        $seatCount = count($seatIds);

        if ($seatCount < 2) {
            return false;
        }

        $leftIndex = array_search($leftSeatId, $seatIds, true);
        $rightIndex = array_search($rightSeatId, $seatIds, true);

        if (! is_int($leftIndex) || ! is_int($rightIndex)) {
            return false;
        }

        $previousNeighbor = $seatIds[($leftIndex - 1 + $seatCount) % $seatCount];
        $nextNeighbor = $seatIds[($leftIndex + 1) % $seatCount];

        return $rightSeatId === $previousNeighbor || $rightSeatId === $nextNeighbor;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function serializeScriptPayload(?Script $script, bool $includeJson = false): ?array
    {
        if (! $script instanceof Script) {
            return null;
        }

        $payload = [
            'id' => $script->id,
            'name' => $script->name,
            'image' => $script->image,
            'description' => $script->description,
            'color' => $script->color,
        ];

        if ($includeJson) {
            $payload['json'] = is_array($script->json) ? $script->json : [];
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeRoomTimerPayload(Room $room): array
    {
        $durationSeconds = is_numeric($room->timer_duration_seconds ?? null)
            ? max(0, (int) $room->timer_duration_seconds)
            : null;
        $pauseOnNominations = (bool) ($room->timer_pause_on_nominations ?? false);
        $startedAt = $room->timer_started_at;
        $endsAt = $room->timer_ends_at;
        $pausedAt = $room->timer_paused_at;
        $storedRemainingSeconds = is_numeric($room->timer_remaining_seconds ?? null)
            ? max(0, (int) $room->timer_remaining_seconds)
            : null;

        $status = 'idle';
        $remainingSeconds = null;

        if ($pausedAt !== null && $storedRemainingSeconds !== null) {
            $status = 'paused';
            $remainingSeconds = $storedRemainingSeconds;
        } elseif ($endsAt !== null && $durationSeconds !== null) {
            $status = 'running';
            $remainingSeconds = max(0, (int) now()->diffInSeconds($endsAt, false));
        }

        return [
            'status' => $status,
            'is_active' => $status !== 'idle',
            'duration_seconds' => $durationSeconds,
            'remaining_seconds' => $remainingSeconds,
            'pause_on_nominations' => $pauseOnNominations,
            'started_at' => $startedAt?->toIso8601String(),
            'ends_at' => $endsAt?->toIso8601String(),
            'paused_at' => $pausedAt?->toIso8601String(),
            'server_now' => now()->toIso8601String(),
        ];
    }

    private function resolveStorytellerForRoom(Room $room): ?User
    {
        return User::query()
            ->select(['id', 'name', 'avatar', 'room_id', 'table_seat'])
            ->where('room_id', $room->id)
            ->where('table_seat', 'storyteller')
            ->first();
    }
}
