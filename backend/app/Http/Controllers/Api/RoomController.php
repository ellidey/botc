<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Room\StoreRoomRequest;
use App\Http\Requests\Room\UpdateRoomCloseRequest;
use App\Http\Resources\RoomResource;
use App\Http\Resources\UserResource;
use App\Models\Room;
use App\Models\Script;
use App\Services\RoomPresenceBroadcaster;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class RoomController extends Controller
{
    public function __construct(private readonly RoomPresenceBroadcaster $roomPresenceBroadcaster)
    {
    }

    /**
     * Display a listing of rooms for all users.
     */
    public function index(): AnonymousResourceCollection
    {
        $rooms = Room::query()
            ->with(['creator:id,name,avatar', 'script:id,name,image'])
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
            ->with(['creator:id,name,avatar', 'script:id,name,image'])
            ->find($user->room_id);

        if ($room === null) {
            $user->forceFill([
                'room_id' => null,
                'table_seat' => null,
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
            ->with(['creator:id,name,avatar', 'script:id,name,image,json'])
            ->where('identifier', $identifier)
            ->firstOrFail();

        return new RoomResource($room);
    }

    /**
     * Return current presence snapshot for the room.
     */
    public function presence(Request $request, string $identifier): JsonResponse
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

        return response()->json([
            'data' => [
                'room' => [
                    'id' => $room->id,
                    'identifier' => $room->identifier,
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
        ]);

        $user->forceFill([
            'room_id' => $room->id,
            'table_seat' => 'storyteller',
        ])->save();

        $freshUser = $user->fresh() ?? $user;
        $this->roomPresenceBroadcaster->broadcastJoin($freshUser, $room);

        return (new RoomResource($room->load(['creator:id,name,avatar', 'script:id,name,image'])))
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
            ->with(['creator:id,name,avatar', 'script:id,name,image'])
            ->where('identifier', $identifier)
            ->firstOrFail();

        $closeInMinutes = $request->validated('close_in_minutes');
        $room->closed_at = $closeInMinutes === null
            ? null
            : now()->addMinutes((int) $closeInMinutes);
        $room->save();

        return (new RoomResource($room->fresh(['creator:id,name,avatar', 'script:id,name,image'])))
            ->additional(['message' => 'Время закрытия комнаты обновлено.'])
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
        ])->save();

        $freshUser = $user->fresh() ?? $user;
        if ($previousRoom !== null) {
            $this->roomPresenceBroadcaster->broadcastLeave($freshUser, $previousRoom, $previousSeat);
        }

        if ($joinedSameRoom) {
            $this->roomPresenceBroadcaster->broadcastSync($room, $freshUser);
        } else {
            $this->roomPresenceBroadcaster->broadcastJoin($freshUser, $room);
        }

        return (new UserResource($freshUser))
            ->additional(['message' => 'Пользователь присоединен к комнате.'])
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
        ])->save();

        $freshUser = $user->fresh() ?? $user;
        if ($roomForBroadcast !== null) {
            $this->roomPresenceBroadcaster->broadcastLeave($freshUser, $roomForBroadcast, $previousSeat);
        }

        return (new UserResource($freshUser))
            ->additional(['message' => 'Пользователь покинул комнату.'])
            ->response();
    }
}
