<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Room\StoreRoomRequest;
use App\Http\Requests\Room\UpdateRoomCloseRequest;
use App\Http\Resources\RoomResource;
use App\Models\Room;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class RoomController extends Controller
{
    /**
     * Display a listing of rooms for all users.
     */
    public function index(): AnonymousResourceCollection
    {
        $rooms = Room::query()
            ->with('creator:id,name')
            ->latest('id')
            ->get();

        return RoomResource::collection($rooms);
    }

    /**
     * Display the specified room by identifier.
     */
    public function show(string $identifier): RoomResource
    {
        $room = Room::query()
            ->with('creator:id,name')
            ->where('identifier', $identifier)
            ->firstOrFail();

        return new RoomResource($room);
    }

    /**
     * Store a newly created room.
     */
    public function store(StoreRoomRequest $request): JsonResponse
    {
        $data = $request->validated();

        $room = Room::query()->create([
            'identifier' => $data['identifier'],
            'type' => $data['type'],
            'creator_id' => $request->user()->id,
        ]);

        return (new RoomResource($room->load('creator:id,name')))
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
            ->with('creator:id,name')
            ->where('identifier', $identifier)
            ->firstOrFail();

        $closeInMinutes = $request->validated('close_in_minutes');
        $room->closed_at = $closeInMinutes === null
            ? null
            : now()->addMinutes((int) $closeInMinutes);
        $room->save();

        return (new RoomResource($room->fresh('creator:id,name')))
            ->additional(['message' => 'Время закрытия комнаты обновлено.'])
            ->response();
    }
}
