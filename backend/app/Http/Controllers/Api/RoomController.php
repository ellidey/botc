<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Room\StoreRoomCommonMessageRequest;
use App\Http\Requests\Room\StoreRoomNightInfoRequest;
use App\Http\Requests\Room\StoreRoomPrivateMessageRequest;
use App\Http\Requests\Room\StoreRoomSeatReleaseRequest;
use App\Http\Requests\Room\StoreRoomStorytellerMessageRequest;
use App\Http\Requests\Room\StoreRoomRequest;
use App\Http\Requests\Room\UpdateRoomCloseRequest;
use App\Http\Requests\Room\UpdateRoomFabledRequest;
use App\Http\Requests\Room\UpdateRoomHandRaisedRequest;
use App\Http\Requests\Room\UpdateRoomSeatRequest;
use App\Http\Requests\Room\UpdateRoomSeatsConfigRequest;
use App\Http\Requests\Room\UpdateRoomScriptRequest;
use App\Http\Requests\Room\UpdateRoomStatusRequest;
use App\Http\Requests\Room\UpdateRoomTimerRequest;
use App\Http\Resources\NightInfoResource;
use App\Http\Resources\RoomResource;
use App\Http\Resources\UserResource;
use App\Models\Fabled;
use App\Models\NightInfo;
use App\Models\Role;
use App\Models\Room;
use App\Models\Script;
use App\Models\ScriptVersion;
use App\Models\Traveler;
use App\Models\User;
use App\Services\RoomEventMessageService;
use App\Services\RoomModerationService;
use App\Services\RoomPresenceBroadcaster;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class RoomController extends Controller
{
    private const DEFAULT_TABLE_SEAT_IDS = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12];
    private const NOMINATION_COUNTDOWN_SECONDS = 3;
    private const NOMINATION_TOKEN_FLIP_ANIMATION_MS = 250;
    private const NOMINATION_TOKEN_FLIP_STAGGER_MS = 50;
    private const NOMINATION_SWEEP_STEP_MS = 600;
    private const NOMINATION_SWEEP_TRANSITION_MS = 500;
    private const TABLE_VOTE_TYPES = ['boomdandy', 'fiddler', 'lilmonsta'];

    public function __construct(
        private readonly RoomPresenceBroadcaster $roomPresenceBroadcaster,
        private readonly RoomEventMessageService $roomEventMessageService,
        private readonly RoomModerationService $moderation,
    ) {
    }

    /**
     * Display a listing of rooms for all users.
     */
    public function index(): AnonymousResourceCollection
    {
        $rooms = Room::query()
            ->with(['creator:id,name,avatar', 'script:id,name,image,description,color', 'scriptVersion:id,script_id,version,name,image,description,color', 'fabled:id,name,image,description,type'])
            ->withCount([
                'users as players_count' => static fn ($query) => $query
                    ->whereNotNull('table_seat')
                    ->where('table_seat', '!=', 'storyteller'),
                'users as spectators_count' => static fn ($query) => $query
                    ->whereNull('table_seat'),
            ])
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
            ->with(['creator:id,name,avatar', 'script:id,name,image,description,color', 'scriptVersion:id,script_id,version,name,image,description,color', 'fabled:id,name,image,description,type'])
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
            ->with(['creator:id,name,avatar', 'script:id,name,image,description,color,json', 'scriptVersion:id,script_id,version,name,image,description,color,json', 'fabled:id,name,image,description,type'])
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
            ->select(['id', 'creator_id', 'name', 'image', 'description', 'color'])
            ->with('versions:id,script_id,version,created_at')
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
     * Display available travelers from database.
     */
    public function travelers(): JsonResponse
    {
        $travelerRoleImages = Role::query()
            ->where('team', 'traveller')
            ->get(['name', 'image_good', 'image_evil'])
            ->keyBy(static fn (Role $role): string => mb_strtolower(trim((string) $role->name)));

        $travelers = Traveler::query()
            ->select(['id', 'name', 'description', 'image'])
            ->orderBy('id')
            ->get()
            ->map(static function (Traveler $traveler) use ($travelerRoleImages): array {
                $roleImages = $travelerRoleImages->get(mb_strtolower(trim((string) $traveler->name)));

                return [
                    'id' => (int) $traveler->id,
                    'name' => (string) $traveler->name,
                    'description' => trim((string) ($traveler->description ?? '')),
                    'image' => is_string($traveler->image) && trim($traveler->image) !== ''
                        ? trim($traveler->image)
                        : null,
                    'image_good' => $roleImages?->image_good,
                    'image_evil' => $roleImages?->image_evil,
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'data' => $travelers,
        ]);
    }

    /**
     * Display available fabled legends from database.
     */
    public function fabled(): JsonResponse
    {
        $fabled = Fabled::query()
            ->select(['id', 'name', 'image', 'description', 'type'])
            ->orderByRaw("CASE WHEN type = ? THEN 0 ELSE 1 END", [Fabled::TYPE_STORYTELLER])
            ->orderBy('id')
            ->get()
            ->map(fn (Fabled $legend): array => $this->serializeFabledPayload($legend))
            ->values()
            ->all();

        return response()->json([
            'data' => $fabled,
        ]);
    }

    /**
     * Return current presence snapshot for the room.
     */
    public function presence(Request $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->with(['fabled:id,name,image,description,type'])
            ->select([
                'id',
                'identifier',
                'creator_id',
                'status',
                'game_uuid',
                'table_state',
                'nomination_state',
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

        $tableState = is_array($room->table_state) ? $room->table_state : [];
        $viewerTableState = $this->filterTableStateForViewer(
            $tableState,
            $user,
            str_starts_with(strtolower(trim((string) $room->status)), 'finished:'),
        );
        if ($user->table_seat !== 'storyteller') {
            $viewerTableState = $room->hideSecretDeadVotes($viewerTableState, $this->extractSeatNumber($user->table_seat));
        }
        $viewerSeatTokenRoles = $this->seatTokenRolesFromTableState($viewerTableState);

        return response()->json([
            'data' => [
                'room' => [
                    'id' => $room->id,
                    'identifier' => $room->identifier,
                    'creator_id' => $room->creator_id,
                    'status' => $room->status,
                    'game_uuid' => $this->normalizeGameUuid($room->game_uuid),
                    ...($user->table_seat === 'storyteller' ? ['setup_outsider_count' => $room->setup_outsider_count] : []),
                    'night_info_seat_ids' => $this->nightInfoSeatIdsForViewer($room, $user),
                    'table_state' => $viewerTableState,
                    'table_seat_ids' => $room->table_seat_ids,
                    'seat_token_roles' => $viewerSeatTokenRoles,
                    'fabled' => $this->serializeRoomFabledPayload($room),
                    'nomination' => $this->serializeRoomNominationPayload($room, $user),
                    'marked_seat_id' => $this->extractSeatNumber($room->marked_seat_id),
                    'marked_seat_ids' => $this->normalizeStoredMarkedSeatIds($room->marked_seat_ids, $room->marked_seat_id),
                    'timer' => $this->serializeRoomTimerPayload($room),
                ],
                'members' => $this->roomPresenceBroadcaster->membersSnapshot($room, $user),
                'moderation' => $this->moderation->snapshot($room, $user),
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
            'table_state' => array_map(
                static fn (int $seatId): array => [
                    'id' => $seatId,
                    'role_id' => null,
                    'grimoire_role_revealed' => false,
                    'is_marked' => false,
                    'is_dead' => false,
                    'is_vote_used' => false,
                ],
                self::DEFAULT_TABLE_SEAT_IDS,
            ),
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

        return (new RoomResource($room->load(['creator:id,name,avatar', 'script:id,name,image,description,color', 'scriptVersion:id,script_id,version,name,image,description,color,json'])))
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
            ->with(['creator:id,name,avatar', 'script:id,name,image,description,color', 'scriptVersion:id,script_id,version,name,image,description,color,json'])
            ->where('identifier', $identifier)
            ->firstOrFail();

        $closeInMinutes = $request->validated('close_in_minutes');
        $room->closed_at = $closeInMinutes === null
            ? null
            : now()->addMinutes((int) $closeInMinutes);
        $room->save();

        return (new RoomResource($room->fresh(['creator:id,name,avatar', 'script:id,name,image,description,color', 'scriptVersion:id,script_id,version,name,image,description,color,json'])))
            ->additional(['message' => 'Время закрытия комнаты обновлено.'])
            ->response();
    }

    /**
     * Change room script (storyteller only).
     */
    public function updateScript(UpdateRoomScriptRequest $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->select(['id', 'identifier', 'script_id', 'script_version_id', 'table_state'])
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
            ->select(['id', 'creator_id', 'name', 'image', 'description', 'color', 'json'])
            ->findOrFail($scriptId);

        $versionId = $request->validated('script_version_id');
        $version = $versionId
            ? ScriptVersion::query()->where('script_id', $script->id)->findOrFail($versionId)
            : $script->versions()->first();
        if ($script->creator_id === null) {
            $version = null;
        }

        if ((int) $room->script_id !== (int) $script->id || (int) ($room->script_version_id ?? 0) !== (int) ($version?->id ?? 0)) {
            DB::transaction(function () use ($room, $script, $version): void {
                $tableState = is_array($room->table_state) ? $room->table_state : [];
                foreach ($tableState as &$seatPayload) {
                    if (is_array($seatPayload)) {
                        $seatPayload['reminder_tokens'] = [];
                    }
                }
                unset($seatPayload);

                $room->forceFill([
                    'script_id' => $script->id,
                    'script_version_id' => $version?->id,
                    'table_state' => $tableState,
                ])->save();

                $selectedJson = $version?->expandedJson() ?? $script->expandedJson();
                $scriptFabledIds = collect($selectedJson)
                    ->filter(static fn (mixed $entry): bool => is_array($entry)
                        && strtolower(trim((string) ($entry['team'] ?? ''))) === 'fabled')
                    ->map(static fn (array $entry): string => strtolower(trim((string) ($entry['id'] ?? ''))))
                    ->filter()
                    ->unique()
                    ->all();

                if ($scriptFabledIds !== []) {
                    $fabledIds = Fabled::query()->get(['id', 'image'])
                        ->filter(static function (Fabled $fabled) use ($scriptFabledIds): bool {
                            $imagePath = parse_url((string) $fabled->image, PHP_URL_PATH) ?: (string) $fabled->image;
                            return in_array(strtolower(pathinfo($imagePath, PATHINFO_FILENAME)), $scriptFabledIds, true);
                        })
                        ->pluck('id')
                        ->map(static fn (mixed $id): int => (int) $id)
                        ->all();

                    if ($fabledIds !== []) {
                        $existingIds = $room->fabled()->pluck('fabled.id')->map(static fn (mixed $id): int => (int) $id)->all();
                        $orderedIds = array_values(array_unique([...$existingIds, ...$fabledIds]));
                        $room->fabled()->syncWithoutDetaching(collect($fabledIds)->mapWithKeys(
                            static fn (int $id): array => [$id => ['position' => array_search($id, $orderedIds, true) + 1]],
                        )->all());
                    }
                }
            });
        }

        $scriptPayload = $this->serializeScriptPayload($script, true, $version);
        $socketScriptPayload = $this->serializeScriptPayload($script, false, $version);
        $this->roomPresenceBroadcaster->broadcastScriptUpdated($room, $socketScriptPayload);
        $freshRoom = $room->fresh([
            'fabled:id,name,image,description,type',
            'script:id,name,image,description,color,json',
            'scriptVersion:id,script_id,version,name,image,description,color,json',
        ]) ?? $room;
        $this->roomPresenceBroadcaster->broadcastSync($freshRoom, $user->fresh() ?? $user);

        return response()->json([
            'data' => [
                'script' => $scriptPayload,
                'fabled' => $this->serializeRoomFabledPayload($freshRoom),
            ],
            'message' => 'Сценарий комнаты обновлен.',
        ]);
    }

    /**
     * Change selected room fabled legends (storyteller only).
     */
    public function updateFabled(UpdateRoomFabledRequest $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->with(['fabled:id,name,image,description,type'])
            ->select(['id', 'identifier'])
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
                'message' => 'Только ведущий может изменять легенды комнаты.',
            ], Response::HTTP_FORBIDDEN);
        }

        $requestedFabledIds = array_values(array_unique(array_map(
            static fn (mixed $value): int => (int) $value,
            $request->validated('fabled_ids', []),
        )));

        $availableFabledIds = Fabled::query()
            ->select(['id'])
            ->whereIn('id', $requestedFabledIds)
            ->get()
            ->pluck('id')
            ->map(static fn (mixed $value): int => (int) $value)
            ->all();

        $availableFabledLookup = array_flip($availableFabledIds);
        $syncPayload = [];

        foreach ($requestedFabledIds as $index => $fabledId) {
            if (! isset($availableFabledLookup[$fabledId])) {
                continue;
            }

            $syncPayload[$fabledId] = [
                'position' => $index + 1,
            ];
        }

        $room->fabled()->sync($syncPayload);

        $freshRoom = $room->fresh(['fabled:id,name,image,description,type']) ?? $room;
        $freshUser = $user->fresh() ?? $user;
        $this->roomPresenceBroadcaster->broadcastSync($freshRoom, $freshUser);

        return response()->json([
            'data' => [
                'fabled' => $this->serializeRoomFabledPayload($freshRoom),
            ],
            'message' => 'Легенды комнаты обновлены.',
        ]);
    }

    /**
     * Change room time-of-day phase (storyteller only).
     */
    public function updateStatus(UpdateRoomStatusRequest $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->with(['fabled:id,name,image'])
            ->select(['id', 'identifier', 'status', 'game_uuid', 'table_state'])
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
                'message' => 'Только ведущий может менять время суток.',
            ], Response::HTTP_FORBIDDEN);
        }

        $currentStatus = strtolower(trim((string) $room->status));
        if ($currentStatus === 'night:first') {
            $currentStatus = Room::STATUS_FIRST_NIGHT;
        }

        $nextStatus = strtolower(trim((string) $request->validated('status')));
        $allowedStatuses = $this->allowedRoomStatusTransitions($currentStatus);

        if (!in_array($nextStatus, $allowedStatuses, true)) {
            return response()->json([
                'message' => 'Недопустимый переход между фазами времени суток.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($currentStatus !== $nextStatus) {
            DB::transaction(function () use ($room, $nextStatus) {
                $lockedRoom = Room::query()->lockForUpdate()->findOrFail($room->id);
                abort_unless($lockedRoom->status === $room->status, 409, 'Фаза игры уже изменилась.');
                if ($nextStatus === Room::STATUS_FIRST_NIGHT && $lockedRoom->status === Room::STATUS_WAIT_FIRST_NIGHT) {
                    $this->recordSetupOutsiderCount($lockedRoom);
                }
                $lockedRoom->status = $nextStatus;
                if (($lockedRoom->nomination_state['type'] ?? null) === 'lilmonsta') {
                    $lockedRoom->nomination_state = null;
                }
                $lockedRoom->save();
                if (str_starts_with($nextStatus, 'finished:')) {
                    $this->recordPlayerResults($lockedRoom, substr($nextStatus, 9));
                    $this->moderation->updateStorytellerState($lockedRoom, ['grimoire_open' => false]);
                }
            });
        }

        $freshRoom = $room->fresh() ?? $room;
        $freshUser = $user->fresh() ?? $user;
        $this->roomPresenceBroadcaster->broadcastSync($freshRoom, $freshUser);
        if ($nextStatus === Room::STATUS_FIRST_NIGHT || str_starts_with($nextStatus, 'finished:')) {
            $this->moderation->notifyStorytellers($freshRoom, 'table');
        }

        return response()->json([
            'data' => [
                'status' => (string) ($freshRoom->status ?? $nextStatus),
                'setup_outsider_count' => $freshRoom->setup_outsider_count,
            ],
            'message' => 'Статус комнаты обновлен.',
        ]);
    }

    private function recordPlayerResults(Room $room, string $winner): void
    {
        $script = $room->scriptVersion ?? $room->script;
        $roles = collect($script?->expandedJson() ?? [])->filter(fn ($role) => is_array($role))->keyBy('id');
        $seats = collect($room->table_state)->keyBy('id');
        $travelers = Traveler::query()->pluck('name', 'id');
        $gameId = $room->game_uuid ?? (string) Str::uuid();
        $finishedAt = now();
        $results = [];

        foreach ($room->users()->get(['id', 'table_seat']) as $player) {
            $seat = $seats->get($this->extractSeatNumber($player->table_seat));
            $hosted = $player->table_seat === 'storyteller';
            if (! $seat && ! $hosted) continue;

            $code = $seat['role_id'] ?? '';
            $role = $roles->get($code, []);
            $roleName = $role['name'] ?? null;
            if (str_starts_with($code, 'traveler:')) {
                $roleName = $travelers->get((int) substr($code, 9));
            }
            if (collect($seat['reminder_tokens'] ?? [])->contains(fn ($token) => is_array($token) && ($token['role_id'] ?? '') === 'drunk')) {
                $role = ['name' => 'Пьяница', 'team' => 'outsider'];
                $roleName = $role['name'];
            }
            $alignment = $seat['role_alignment'] ?? $role['alignment'] ?? match ($role['team'] ?? null) {
                'townsfolk', 'outsider' => 'good',
                'minion', 'demon' => 'evil',
                default => null,
            };
            $results[] = [
                'user_id' => $player->id,
                'game_uuid' => $gameId,
                'script_name' => $script?->name,
                'script_id' => $room->script_id,
                'role_name' => $roleName,
                'won' => in_array($alignment, ['good', 'evil'], true) ? $alignment === $winner : null,
                'hosted' => $hosted,
                'winner' => $winner,
                'finished_at' => $finishedAt,
            ];
        }
        if ($results) DB::table('player_game_results')->insert($results);
    }

    /**
     * Move room phase to first night (storyteller only).
     */
    public function startFirstNight(Request $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->with(['fabled:id,name,image'])
            ->select(['id', 'identifier', 'status', 'game_uuid', 'table_state'])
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
                'message' => 'Только ведущий может менять время суток.',
            ], Response::HTTP_FORBIDDEN);
        }

        $currentStatus = trim((string) $room->status);
        if ($currentStatus === Room::STATUS_WAIT_START) {
            $canStartFromWaitStart = $this->roomHasGardenerFabled($room)
                && $this->roomHasDistributedRoles($room);

            if (! $canStartFromWaitStart) {
                return response()->json([
                    'message' => 'Вы должны раздать роли игрокам для перехода в ночную фазу.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        if ($currentStatus !== Room::STATUS_FIRST_NIGHT) {
            DB::transaction(function () use ($room, $currentStatus) {
                $lockedRoom = Room::query()->lockForUpdate()->findOrFail($room->id);
                if ($lockedRoom->status === Room::STATUS_FIRST_NIGHT) {
                    return;
                }
                abort_unless($lockedRoom->status === $room->status, 409, 'Фаза игры уже изменилась.');
                if (in_array($currentStatus, [Room::STATUS_WAIT_START, Room::STATUS_WAIT_FIRST_NIGHT], true)) {
                    $this->recordSetupOutsiderCount($lockedRoom);
                }
                $lockedRoom->forceFill([
                    'status' => Room::STATUS_FIRST_NIGHT,
                    'game_uuid' => $currentStatus === Room::STATUS_WAIT_START
                        ? $this->createNewGameUuid()
                        : $this->normalizeGameUuid($lockedRoom->game_uuid),
                ])->save();
            });
        }

        $freshRoom = $room->fresh() ?? $room;
        $freshUser = $user->fresh() ?? $user;
        $this->roomPresenceBroadcaster->broadcastSync($freshRoom, $freshUser);
        $this->moderation->notifyStorytellers($freshRoom, 'table');

        return response()->json([
            'data' => [
                'status' => (string) ($freshRoom->status ?? Room::STATUS_FIRST_NIGHT),
                'game_uuid' => $this->normalizeGameUuid($freshRoom->game_uuid),
                'setup_outsider_count' => $freshRoom->setup_outsider_count,
            ],
            'message' => 'Комната переведена в фазу первой ночи.',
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

    public function updateTableVote(Request $request, string $identifier, string $type): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'in:open,vote,start,close'],
            'seat_id' => ['required_if:action,vote', 'integer', 'min:1', 'max:20'],
            'candidate_seat_ids' => ['sometimes', 'array', 'size:2'],
            'candidate_seat_ids.*' => ['integer', 'min:1', 'max:20', 'distinct'],
            'round_id' => ['required_unless:action,open', 'uuid'],
        ]);
        $action = $validated['action'];
        $seatId = (int) ($validated['seat_id'] ?? 0);

        [$room, $payload, $privateRecipients] = DB::transaction(function () use ($request, $identifier, $type, $validated, $action, $seatId) {
            $room = Room::query()->where('identifier', $identifier)->lockForUpdate()->firstOrFail();
            $user = $request->user();
            abort_unless((int) $user->room_id === (int) $room->id, 403, 'Вы не находитесь в этой комнате.');

            if ($action !== 'vote') {
                abort_unless(trim((string) $user->table_seat) === 'storyteller', 403, 'Только ведущий управляет голосованием.');
            }

            $isLilMonsta = $type === 'lilmonsta';
            $privateRecipients = [];
            if ($isLilMonsta) {
                abort_unless(str_starts_with((string) $room->status, 'night:'), 422, 'Малыш Монстр голосует только ночью.');
                $minionSeatIds = $this->lilMonstaMinionSeatIds($room);
                $voters = $this->lilMonstaVoters($room, $minionSeatIds);
                $candidateSeatIds = array_column(array_filter(
                    $room->table_state,
                    static fn (array $seat): bool => ! $seat['is_dead'] && in_array($seat['id'], $minionSeatIds, true),
                ), 'id');
                $privateRecipients = array_merge(
                    array_keys($voters),
                    User::query()->where('room_id', $room->id)->where('table_seat', 'storyteller')->pluck('id')->all(),
                );
            }

            $state = $room->nomination_state;
            if ($action === 'open') {
                abort_if($state !== null, 409, 'Сначала закройте текущее голосование.');
                $targets = $this->visibleRoomSeatIds($room);
                if ($type === 'fiddler') {
                    $hasFiddler = $room->fabled->contains(
                        static fn (Fabled $legend): bool => in_array(Str::lower(trim((string) $legend->name)), ['скрипач', 'fiddler'], true)
                            || pathinfo((string) $legend->image, PATHINFO_FILENAME) === 'fiddler',
                    );
                    abort_unless($hasFiddler, 422, 'На столе нет легенды Скрипача.');
                    $candidates = $this->normalizeRoomSeatIdsPreserveOrder($validated['candidate_seat_ids'] ?? []);
                    abort_unless(count($candidates) === 2 && array_diff($candidates, $targets) === [], 422, 'Выберите два разных места на столе.');
                    $targets = $candidates;
                } elseif ($isLilMonsta) {
                    abort_unless($this->seatHasLilMonstaReminder($room, $seatId), 422, 'На этом месте нет жетона «Демон» Малыша Монстра.');
                    abort_if($candidateSeatIds === [], 422, 'За столом нет живых приспешников.');
                    $targets = $candidateSeatIds;
                } else {
                    $roleId = $room->seat_token_roles[$seatId] ?? '';
                    abort_unless(strtolower($roleId) === 'boomdandy' && in_array($seatId, $targets, true), 422, 'На этом жетоне нет Бумданди.');
                }

                $state = [
                    'type' => $type,
                    'round_id' => (string) Str::uuid(),
                    'revision' => 0,
                    'target_seat_ids' => $targets,
                    'votes' => [],
                    'ends_at' => null,
                ];
                if ($isLilMonsta) {
                    $state['night_status'] = $room->status;
                }
            } else {
                abort_unless(($state['type'] ?? null) === $type
                    && ($state['round_id'] ?? null) === $validated['round_id'], 409, 'Голосование уже закрыто.');
                abort_if($isLilMonsta && ($state['night_status'] ?? null) !== $room->status, 409, 'Голосование уже закрыто.');

                if ($action === 'close') {
                    $state = null;
                } elseif ($action === 'start') {
                    abort_if($state['ends_at'] !== null, 409, 'Отсчёт уже запущен.');
                    $state['ends_at'] = $this->formatIso8601Milliseconds(now()->addSeconds(self::NOMINATION_COUNTDOWN_SECONDS));
                } else {
                    $voterSeatId = $this->extractSeatNumber($user->table_seat);
                    abort_if($voterSeatId === null, 403, 'Голосовать могут только игроки за столом.');
                    if ($isLilMonsta) {
                        abort_unless(($voters[$user->id] ?? null) === $voterSeatId, 403, 'Голосовать могут только приспешники.');
                        abort_unless(in_array($seatId, $candidateSeatIds, true), 422, 'Выберите живого приспешника.');
                    }
                    $endsAt = $this->parseIso8601Milliseconds($state['ends_at']);
                    abort_if($endsAt !== null && $endsAt <= now()->getTimestampMs(), 409, 'Голосование завершено.');
                    abort_unless(
                        in_array($seatId, $state['target_seat_ids'], true)
                            && in_array($seatId, $this->visibleRoomSeatIds($room), true),
                        422,
                        'За это место нельзя голосовать.',
                    );
                    $state['votes'][(int) $user->id] = ['seat_id' => $voterSeatId, 'target_seat_id' => $seatId];
                }
            }

            if ($state !== null) {
                $state['revision']++;
            }
            $room->forceFill(['nomination_state' => $state])->save();

            $payload = $action === 'close'
                ? ['type' => $type, 'round_id' => $validated['round_id'], 'closed' => true]
                : $this->serializeRoomNominationPayload($room, $user);

            return [$room, $payload, $privateRecipients];
        });

        $this->roomPresenceBroadcaster->broadcastNominationUpdated(
            $room, $payload, includeTableState: false, privateRecipients: $type === 'lilmonsta' ? $privateRecipients : null,
        );

        return response()->json(['data' => ['nomination' => $payload]]);
    }

    /**
     * Start or replace current nomination pair (storyteller only).
     */
    public function updateNomination(Request $request, string $identifier): JsonResponse
    {
        $validated = $request->validate([
            'nominator_seat_id' => ['required', 'integer', 'min:1', 'max:20'],
            'nominee_seat_id' => ['required', 'integer', 'min:1', 'max:20'],
        ]);

        $room = Room::query()
            ->select([
                'id',
                'identifier',
                'creator_id',
                'status',
                'table_state',
                'nomination_state',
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
            return response()->json(['message' => 'Вы не находитесь в этой комнате.'], Response::HTTP_FORBIDDEN);
        }

        if (trim((string) $user->table_seat) !== 'storyteller') {
            return response()->json(['message' => 'Только ведущий может управлять номинацией.'], Response::HTTP_FORBIDDEN);
        }
        abort_if(str_starts_with((string) $room->status, 'night:'), 422, 'Ночью номинации недоступны.');


        $nominatorSeatId = (int) $validated['nominator_seat_id'];
        abort_if(in_array($room->nomination_state['type'] ?? null, self::TABLE_VOTE_TYPES, true), 409, 'Сначала закройте текущее голосование.');
        $nomineeSeatId = (int) $validated['nominee_seat_id'];
        $visibleSeatIds = $this->visibleRoomSeatIds($room);
        if (! in_array($nominatorSeatId, $visibleSeatIds, true) || ! in_array($nomineeSeatId, $visibleSeatIds, true)) {
            return response()->json(['message' => 'Одно из мест отсутствует на столе.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $wasSecret = $room->hasSecretNomination();
        $room->forceFill([
            'nomination_state' => [
                'version' => 1,
                'nominator_seat_id' => $nominatorSeatId,
                'nominee_seat_id' => $nomineeSeatId,
                'marked_seat_ids' => $this->normalizeStoredMarkedSeatIds($room->marked_seat_ids, $room->marked_seat_id),
                'microphone_stage' => 'nomination',
                'process' => null,
            ],
        ])->save();

        $timerPayload = $this->pauseRoomTimerForNomination($room);
        if ($timerPayload !== null) {
            $this->roomPresenceBroadcaster->broadcastTimerUpdated($room, $timerPayload);
        }

        $this->resetRaisedHandsForRoom($room, broadcastChanges: ! $wasSecret);
        if ($wasSecret) {
            $this->roomPresenceBroadcaster->broadcastSync($room);
        }

        $nominationPayload = $this->serializeRoomNominationPayload($room->fresh() ?? $room);
        $this->roomPresenceBroadcaster->broadcastNominationUpdated($room, $nominationPayload);

        return response()->json([
            'data' => [
                'nomination' => $nominationPayload,
                'marked_seat_id' => $this->extractSeatNumber($room->marked_seat_id),
                'marked_seat_ids' => $this->normalizeStoredMarkedSeatIds($room->marked_seat_ids, $room->marked_seat_id),
            ],
            'message' => 'Номинация выбрана.',
        ]);
    }

    public function updateNominationMicrophoneStage(Request $request, string $identifier): JsonResponse
    {
        $validated = $request->validate([
            'stage' => ['required', 'in:protection,general'],
        ]);
        $room = Room::query()
            ->select(['id', 'identifier', 'nomination_state'])
            ->where('identifier', $identifier)
            ->firstOrFail();
        $user = $request->user();

        abort_unless((int) $user->room_id === (int) $room->id, Response::HTTP_FORBIDDEN, 'Вы не находитесь в этой комнате.');
        abort_unless(trim((string) $user->table_seat) === 'storyteller', Response::HTTP_FORBIDDEN, 'Только рассказчик может переключать этапы номинации.');

        $nominationState = $this->normalizeStoredNominationState($room->nomination_state);
        abort_if($nominationState === null || isset($nominationState['type']), Response::HTTP_UNPROCESSABLE_ENTITY, 'Сейчас нет активной номинации.');
        $nominationState['microphone_stage'] = $validated['stage'];
        $room->forceFill(['nomination_state' => $nominationState])->save();

        $nomination = $this->serializeRoomNominationPayload($room->fresh() ?? $room);
        $this->roomPresenceBroadcaster->broadcastNominationUpdated($room, $nomination, includeTableState: false);

        return response()->json(['data' => ['nomination' => $nomination]]);
    }

    public function returnVoiceParticipantsToTable(Request $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->select(['id', 'identifier'])
            ->where('identifier', $identifier)
            ->firstOrFail();
        $user = $request->user();

        abort_unless((int) $user->room_id === (int) $room->id, Response::HTTP_FORBIDDEN, 'Вы не находитесь в этой комнате.');
        abort_unless(trim((string) $user->table_seat) === 'storyteller', Response::HTTP_FORBIDDEN, 'Только рассказчик может переместить участников голосовых каналов.');

        $this->roomPresenceBroadcaster->broadcastVoiceReturnRequested($room);

        return response()->json(['message' => 'Участники возвращаются за главный стол.']);
    }

    /**
     * Start nomination process (countdown/sweep) for current nomination (storyteller only).
     */
    public function startNominationProcess(Request $request, string $identifier): JsonResponse
    {
        $validated = $request->validate([
            'with_countdown' => ['nullable', 'boolean'],
            'secret_ballot' => ['sometimes', 'boolean'],
            'sweep_step_ms' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'sweep_transition_ms' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ]);

        $room = Room::query()
            ->select([
                'id',
                'identifier',
                'creator_id',
                'status',
                'table_state',
                'nomination_state',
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
            return response()->json(['message' => 'Вы не находитесь в этой комнате.'], Response::HTTP_FORBIDDEN);
        }

        if (trim((string) $user->table_seat) !== 'storyteller') {
            return response()->json(['message' => 'Только ведущий может управлять номинацией.'], Response::HTTP_FORBIDDEN);
        }
        abort_if(str_starts_with((string) $room->status, 'night:'), 422, 'Ночью номинации недоступны.');


        $nominationState = $this->normalizeStoredNominationState($room->nomination_state);
        if ($nominationState === null) {
            return response()->json(['message' => 'Номинация не выбрана.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $nominatorSeatId = (int) ($nominationState['nominator_seat_id'] ?? 0);
        $nomineeSeatId = (int) ($nominationState['nominee_seat_id'] ?? 0);
        $visibleSeatIds = $this->visibleRoomSeatIds($room);
        if (! in_array($nominatorSeatId, $visibleSeatIds, true) || ! in_array($nomineeSeatId, $visibleSeatIds, true)) {
            return response()->json(['message' => 'Номинация больше невалидна для текущего стола.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $withCountdown = (bool) ($validated['with_countdown'] ?? false);
        $secretBallot = (bool) ($validated['secret_ballot'] ?? false);
        abort_if($secretBallot && ! in_array('organgrinder', $room->seat_token_roles, true), 422, 'На столе нет Шарманщика.');
        $returningToPublicVote = $room->hasSecretNomination() && ! $secretBallot;
        if ($returningToPublicVote) {
            $this->resetRaisedHandsForRoom($room, broadcastChanges: false);
        }
        $requestedSweepStepMs = array_key_exists('sweep_step_ms', $validated)
            ? max(1, (int) $validated['sweep_step_ms'])
            : self::NOMINATION_SWEEP_STEP_MS;
        $requestedSweepTransitionMs = array_key_exists('sweep_transition_ms', $validated)
            ? max(0, (int) $validated['sweep_transition_ms'])
            : self::NOMINATION_SWEEP_TRANSITION_MS;
        $sweepStepMs = max(1, $requestedSweepStepMs);
        $sweepTransitionMs = min($sweepStepMs, $requestedSweepTransitionMs);
        $now = now();
        $tokenFlipSeatIds = $visibleSeatIds;
        $tokenFlipTotalDurationMs = $this->computeNominationTokenFlipTotalDurationMs($tokenFlipSeatIds);
        $sweepSeatIds = $this->buildNominationSweepSeatIds($visibleSeatIds, $nomineeSeatId);
        $deadVoteUsedSeatIdsSnapshot = $this->extractDeadVoteUsedSeatIdsFromTableState($room->table_state);
        $sweepStartsAt = $withCountdown
            ? (clone $now)->addSeconds(self::NOMINATION_COUNTDOWN_SECONDS)
            : (clone $now)->addMilliseconds($tokenFlipTotalDurationMs);

        $nominationState['marked_seat_ids'] = $this->normalizeStoredMarkedSeatIds($room->marked_seat_ids, $room->marked_seat_id);
        $nominationState['dead_vote_used_seat_ids_snapshot'] = $deadVoteUsedSeatIdsSnapshot;
        $nominationState['process'] = [
            'started_at' => $this->formatIso8601Milliseconds($now),
            'with_countdown' => $withCountdown,
            'secret_ballot' => $secretBallot,
            'countdown_seconds' => self::NOMINATION_COUNTDOWN_SECONDS,
            'token_flip_animation_ms' => self::NOMINATION_TOKEN_FLIP_ANIMATION_MS,
            'token_flip_stagger_ms' => self::NOMINATION_TOKEN_FLIP_STAGGER_MS,
            'token_flip_seat_ids' => $tokenFlipSeatIds,
            'sweep_starts_at' => $this->formatIso8601Milliseconds($sweepStartsAt),
            'sweep_step_ms' => $sweepStepMs,
            'sweep_transition_ms' => $sweepTransitionMs,
            'sweep_seat_ids' => $sweepSeatIds,
        ];

        $room->forceFill([
            'nomination_state' => $nominationState,
        ])->save();

        $timerPayload = $this->pauseRoomTimerForNomination($room);
        if ($timerPayload !== null) {
            $this->roomPresenceBroadcaster->broadcastTimerUpdated($room, $timerPayload);
        }

        $nominationPayload = $this->serializeRoomNominationPayload($room->fresh() ?? $room);
        if ($returningToPublicVote) {
            $this->roomPresenceBroadcaster->broadcastSync($room);
        }
        $this->roomPresenceBroadcaster->broadcastNominationUpdated($room, $nominationPayload);

        return response()->json([
            'data' => [
                'nomination' => $nominationPayload,
                'marked_seat_id' => $this->extractSeatNumber($room->marked_seat_id),
                'marked_seat_ids' => $this->normalizeStoredMarkedSeatIds($room->marked_seat_ids, $room->marked_seat_id),
            ],
            'message' => 'Процесс номинации запущен.',
        ]);
    }

    /**
     * Toggle mark on current nomination seat (storyteller only).
     */
    public function toggleNominationMark(Request $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->select(['id', 'identifier', 'creator_id', 'table_state', 'nomination_state'])
            ->where('identifier', $identifier)
            ->firstOrFail();

        $user = $request->user();
        if ((int) $user->room_id !== (int) $room->id) {
            return response()->json(['message' => 'Вы не находитесь в этой комнате.'], Response::HTTP_FORBIDDEN);
        }

        if (trim((string) $user->table_seat) !== 'storyteller') {
            return response()->json(['message' => 'Только ведущий может управлять номинацией.'], Response::HTTP_FORBIDDEN);
        }

        $nominationState = $this->normalizeStoredNominationState($room->nomination_state);
        if ($nominationState === null) {
            return response()->json(['message' => 'Номинация не выбрана.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $currentSeatId = $this->resolveCurrentNominationMarkSeatId($nominationState);
        if ($currentSeatId === null) {
            return response()->json(['message' => 'Нет активного места для отметки.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $markedSeatIds = $this->normalizeStoredMarkedSeatIds($room->marked_seat_ids, $room->marked_seat_id);
        $markedSeatIds = in_array($currentSeatId, $markedSeatIds, true) ? [] : [$currentSeatId];

        $nominationState['marked_seat_ids'] = $markedSeatIds;
        $room->forceFill([
            'nomination_state' => $nominationState,
            'marked_seat_id' => $this->extractSeatNumber($markedSeatIds[0] ?? null),
            'marked_seat_ids' => $markedSeatIds,
        ])->save();

        $nominationPayload = $this->serializeRoomNominationPayload($room->fresh() ?? $room);
        $this->roomPresenceBroadcaster->broadcastNominationUpdated($room, $nominationPayload);

        return response()->json([
            'data' => [
                'nomination' => $nominationPayload,
                'marked_seat_id' => $this->extractSeatNumber($room->marked_seat_id),
                'marked_seat_ids' => $this->normalizeStoredMarkedSeatIds($room->marked_seat_ids, $room->marked_seat_id),
            ],
            'message' => 'Отметка обновлена.',
        ]);
    }

    /**
     * Toggle persistent marked seat (storyteller only).
     */
    public function toggleMarkedSeat(Request $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->select(['id', 'identifier', 'creator_id', 'table_state', 'nomination_state'])
            ->where('identifier', $identifier)
            ->firstOrFail();

        $user = $request->user();
        if ((int) $user->room_id !== (int) $room->id) {
            return response()->json(['message' => 'Вы не находитесь в этой комнате.'], Response::HTTP_FORBIDDEN);
        }

        if (trim((string) $user->table_seat) !== 'storyteller') {
            return response()->json(['message' => 'Только ведущий может управлять меткой.'], Response::HTTP_FORBIDDEN);
        }

        $seatId = $this->extractSeatNumber($request->input('seat_id', $request->input('seatId')));
        if ($seatId === null) {
            return response()->json(['message' => 'Некорректное место для метки.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $markedSeatIds = $this->normalizeStoredMarkedSeatIds($room->marked_seat_ids, $room->marked_seat_id);
        $markedSeatIds = in_array($seatId, $markedSeatIds, true) ? [] : [$seatId];

        $nominationState = $this->normalizeStoredNominationState($room->nomination_state);
        if ($nominationState !== null) {
            $nominationState['marked_seat_ids'] = $markedSeatIds;
        }

        $room->forceFill([
            'nomination_state' => $nominationState,
            'marked_seat_id' => $this->extractSeatNumber($markedSeatIds[0] ?? null),
            'marked_seat_ids' => $markedSeatIds,
        ])->save();

        $freshRoom = $room->fresh() ?? $room;
        $nominationPayload = $this->serializeRoomNominationPayload($freshRoom);
        $this->roomPresenceBroadcaster->broadcastNominationUpdated($freshRoom, $nominationPayload);

        return response()->json([
            'data' => [
                'nomination' => $nominationPayload,
                'marked_seat_id' => $this->extractSeatNumber($freshRoom->marked_seat_id),
                'marked_seat_ids' => $this->normalizeStoredMarkedSeatIds($freshRoom->marked_seat_ids, $freshRoom->marked_seat_id),
            ],
            'message' => 'Метка обновлена.',
        ]);
    }
    /**
     * Toggle dead/alive state for selected seat (storyteller only).
     */
    public function toggleDeadSeat(Request $request, string $identifier): JsonResponse
    {
        return DB::transaction(fn () => $this->changeSeatDeath($request, $identifier));
    }

    private function changeSeatDeath(Request $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->select(['id', 'identifier', 'creator_id', 'table_state', 'status', 'nomination_state'])
            ->where('identifier', $identifier)
            ->lockForUpdate()->firstOrFail();

        $user = $request->user();
        if ((int) $user->room_id !== (int) $room->id) {
            return response()->json([
                'message' => 'Вы не находитесь в этой комнате.',
            ], Response::HTTP_FORBIDDEN);
        }

        if (trim((string) $user->table_seat) !== 'storyteller') {
            return response()->json([
                'message' => 'Только ведущий может менять состояние жизни места.',
            ], Response::HTTP_FORBIDDEN);
        }

        $seatId = $this->extractSeatNumber($request->input('seat_id', $request->input('seatId')));
        if ($seatId === null) {
            return response()->json([
                'message' => 'Некорректное место.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $tableState = is_array($room->table_state) ? $room->table_state : [];
        abort_unless(in_array($seatId, array_column($tableState, 'id'), true), 422, 'Место отсутствует на столе.');
        $key = ['room_id' => $room->id, 'seat_id' => $seatId];
        $pending = DB::table('pending_seat_deaths')->where($key);
        $wasPending = $pending->exists();
        $isNight = str_starts_with((string) $room->status, 'night:');
        $publiclyDead = (bool) collect($tableState)->firstWhere('id', $seatId)['is_dead'];
        if ($wasPending) {
            $pending->delete();
        }
        if ($isNight && ! $publiclyDead) {
            if (! $wasPending) {
                DB::table('pending_seat_deaths')->insert($key);
            }
            DB::afterCommit(fn () => $this->moderation->notifyStorytellers($room));
            return response()->json(['data' => ['table_state' => $tableState]]);
        }
        if ($wasPending) {
            DB::afterCommit(fn () => $this->moderation->notifyStorytellers($room));
        }
        $seatFound = false;
        $seatDead = true;

        foreach ($tableState as &$seatPayload) {
            if (! is_array($seatPayload)) {
                continue;
            }

            $currentSeatId = $this->extractSeatNumber($seatPayload['id'] ?? $seatPayload['seat_id'] ?? null);
            if ($currentSeatId !== $seatId) {
                continue;
            }

            $currentIsDead = (bool) ($seatPayload['is_dead'] ?? $seatPayload['dead'] ?? false);
            $currentIsVoteUsed = (bool) ($seatPayload['is_vote_used'] ?? $seatPayload['vote_used'] ?? false);
            $seatDead = ! $currentIsDead;
            $seatPayload['is_dead'] = $seatDead;
            if ($seatDead) {
                $seatPayload['is_marked'] = false;
            }
            $seatPayload['is_vote_used'] = $seatDead && $currentIsVoteUsed;
            $seatFound = true;
            break;
        }
        unset($seatPayload);

        if (! $seatFound) {
            $tableState[] = [
                'id' => $seatId,
                'role_id' => null,
                'is_marked' => false,
                'is_dead' => true,
                'is_vote_used' => false,
            ];
            $seatDead = true;
        }

        $nomination = $room->nomination_state;
        $clearedNominationMark = $seatDead && in_array($seatId, $nomination['marked_seat_ids'] ?? []);
        if ($clearedNominationMark) {
            $nomination['marked_seat_ids'] = array_values(array_diff($nomination['marked_seat_ids'], [$seatId]));
            $room->nomination_state = $nomination;
        }

        $room->forceFill([
            'table_state' => $tableState,
        ])->save();

        $freshRoom = $room->fresh() ?? $room;
        DB::afterCommit(function () use ($freshRoom, $user, $clearedNominationMark): void {
            $this->roomPresenceBroadcaster->broadcastSync($freshRoom, $user);
            if ($clearedNominationMark) {
                $this->roomPresenceBroadcaster->broadcastNominationUpdated($freshRoom, $this->serializeRoomNominationPayload($freshRoom));
            }
        });

        return response()->json([
            'data' => [
                'seat_id' => $seatId,
                'is_dead' => $seatDead,
                'table_state' => is_array($freshRoom->table_state) ? $freshRoom->table_state : [],
            ],
            'message' => $seatDead ? 'Место убито.' : 'Место воскрешено.',
        ]);
    }
    /**
     * Mark dead seat vote as used (storyteller only).
     */
    public function useDeadVote(Request $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->select(['id', 'identifier', 'table_state', 'nomination_state'])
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
                'message' => 'Только ведущий может отмечать потраченный голос мертвого игрока.',
            ], Response::HTTP_FORBIDDEN);
        }

        $validated = $request->validate([
            'seat_id' => ['required', 'integer', 'min:1', 'max:20'],
        ]);

        $seatId = $this->extractSeatNumber($validated['seat_id'] ?? null);
        if ($seatId === null) {
            return response()->json([
                'message' => 'Некорректное место.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $tableState = is_array($room->table_state) ? $room->table_state : [];
        $seatFound = false;
        $seatUpdated = false;

        foreach ($tableState as &$seatPayload) {
            if (! is_array($seatPayload)) {
                continue;
            }

            $currentSeatId = $this->extractSeatNumber($seatPayload['id'] ?? $seatPayload['seat_id'] ?? null);
            if ($currentSeatId !== $seatId) {
                continue;
            }

            $seatFound = true;
            $isDead = (bool) ($seatPayload['is_dead'] ?? $seatPayload['dead'] ?? false);
            if (! $isDead) {
                return response()->json([
                    'message' => 'Голос можно потратить только у мертвого места.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            $isVoteUsed = (bool) ($seatPayload['is_vote_used'] ?? $seatPayload['vote_used'] ?? false);
            $seatPayload['is_vote_used'] = true;
            $seatUpdated = ! $isVoteUsed;
            break;
        }
        unset($seatPayload);

        if (! $seatFound) {
            return response()->json([
                'message' => 'Место не найдено на столе.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($seatUpdated) {
            $room->forceFill([
                'table_state' => $tableState,
            ])->save();
        }

        $freshRoom = $room->fresh() ?? $room;
        if (! $freshRoom->hasSecretNomination()) {
            $this->roomPresenceBroadcaster->broadcastSync($freshRoom, $user->fresh() ?? $user);
        }

        return response()->json([
            'data' => [
                'seat_id' => $seatId,
                'table_state' => is_array($freshRoom->table_state) ? $freshRoom->table_state : [],
            ],
            'message' => 'Голос мертвого места отмечен как использованный.',
        ]);
    }

    /**
     * Toggle manual dead vote availability for selected dead seat (storyteller only).
     */
    public function toggleDeadVote(Request $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->select(['id', 'identifier', 'table_state'])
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
                'message' => 'Только ведущий может забирать и возвращать мертвый голос.',
            ], Response::HTTP_FORBIDDEN);
        }

        $validated = $request->validate([
            'seat_id' => ['required', 'integer', 'min:1', 'max:20'],
        ]);

        $seatId = $this->extractSeatNumber($validated['seat_id'] ?? null);
        if ($seatId === null) {
            return response()->json([
                'message' => 'Некорректное место.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $tableState = is_array($room->table_state) ? $room->table_state : [];
        $seatFound = false;
        $nextIsVoteUsed = false;

        foreach ($tableState as &$seatPayload) {
            if (! is_array($seatPayload)) {
                continue;
            }

            $currentSeatId = $this->extractSeatNumber($seatPayload['id'] ?? $seatPayload['seat_id'] ?? null);
            if ($currentSeatId !== $seatId) {
                continue;
            }

            $seatFound = true;
            $isDead = (bool) ($seatPayload['is_dead'] ?? $seatPayload['dead'] ?? false);
            if (! $isDead) {
                return response()->json([
                    'message' => 'Управлять мертвым голосом можно только у мертвого места.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            $currentIsVoteUsed = (bool) ($seatPayload['is_vote_used'] ?? $seatPayload['vote_used'] ?? false);
            $nextIsVoteUsed = ! $currentIsVoteUsed;
            $seatPayload['is_vote_used'] = $nextIsVoteUsed;
            break;
        }
        unset($seatPayload);

        if (! $seatFound) {
            return response()->json([
                'message' => 'Место не найдено на столе.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $room->forceFill([
            'table_state' => $tableState,
        ])->save();

        $freshRoom = $room->fresh() ?? $room;
        $this->roomPresenceBroadcaster->broadcastSync($freshRoom, $user->fresh() ?? $user);

        return response()->json([
            'data' => [
                'seat_id' => $seatId,
                'is_vote_used' => $nextIsVoteUsed,
                'table_state' => is_array($freshRoom->table_state) ? $freshRoom->table_state : [],
            ],
            'message' => $nextIsVoteUsed
                ? 'Мертвый голос забран.'
                : 'Мертвый голос возвращен.',
        ]);
    }

    /**
     * Clear current nomination (storyteller only).
     */
    public function clearNomination(Request $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->select([
                'id',
                'identifier',
                'creator_id',
                'table_state',
                'nomination_state',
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
            return response()->json(['message' => 'Вы не находитесь в этой комнате.'], Response::HTTP_FORBIDDEN);
        }

        if (trim((string) $user->table_seat) !== 'storyteller') {
            return response()->json(['message' => 'Только ведущий может управлять номинацией.'], Response::HTTP_FORBIDDEN);
        }

        $wasSecret = $room->hasSecretNomination();
        if ($room->nomination_state !== null) {
            $room->forceFill([
                'nomination_state' => null,
            ])->save();
        }

        $timerPayload = $this->resumeRoomTimerAfterNomination($room);
        if ($timerPayload !== null) {
            $this->roomPresenceBroadcaster->broadcastTimerUpdated($room, $timerPayload);
        }

        $this->resetRaisedHandsForRoom($room, broadcastChanges: ! $wasSecret);
        if ($wasSecret) {
            $this->roomPresenceBroadcaster->broadcastSync($room);
        }

        $this->roomPresenceBroadcaster->broadcastNominationUpdated($room, null);

        return response()->json([
            'data' => [
                'nomination' => null,
                'marked_seat_id' => $this->extractSeatNumber($room->marked_seat_id),
                'marked_seat_ids' => $this->normalizeStoredMarkedSeatIds($room->marked_seat_ids, $room->marked_seat_id),
            ],
            'message' => 'Номинация закрыта.',
        ]);
    }

    /**
     * Clear grimoire state for room (storyteller only).
     */
    public function clearGrimoire(Request $request, string $identifier): JsonResponse
    {
        return DB::transaction(fn () => $this->resetRoomGrimoire($request, $identifier));
    }

    private function resetRoomGrimoire(Request $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->select([
                'id',
                'identifier',
                'status',
                'game_uuid',
                'table_state',
                'nomination_state',
                'timer_duration_seconds',
                'timer_started_at',
                'timer_ends_at',
                'timer_paused_at',
                'timer_remaining_seconds',
                'timer_pause_on_nominations',
            ])
            ->where('identifier', $identifier)
            ->lockForUpdate()
            ->firstOrFail();

        $user = $request->user();
        if ((int) $user->room_id !== (int) $room->id) {
            return response()->json([
                'message' => 'Вы не находитесь в этой комнате.',
            ], Response::HTTP_FORBIDDEN);
        }

        if (trim((string) $user->table_seat) !== 'storyteller') {
            return response()->json([
                'message' => 'Только ведущий может очищать гримуар.',
            ], Response::HTTP_FORBIDDEN);
        }

        $wasSecret = $room->hasSecretNomination();
        if ($wasSecret) {
            $this->resetRaisedHandsForRoom($room, broadcastChanges: false);
        }

        DB::table('pending_seat_deaths')->where('room_id', $room->id)->delete();
        $listeners = DB::table('room_grimoire_access')->where('room_id', $room->id)->where('status', 'accepted')->pluck('user_id');
        DB::table('room_grimoire_access')->where('room_id', $room->id)->delete();
        foreach ($listeners as $listener) {
            app(\App\Services\TableMedia::class)->resetSpectatorVoice($room->id, $listener);
        }

        $nextTableState = array_map(
            static function (array $seatPayload): array {
                return [
                    'id' => (int) ($seatPayload['id'] ?? 0),
                    'role_id' => null,
                    'grimoire_role_revealed' => false,
                    'is_marked' => false,
                    'is_dead' => false,
                    'is_vote_used' => false,
                    'grimoire_revealed' => false,
                    'victory_presentation_dismissed' => false,
                ];
            },
            is_array($room->table_state) ? $room->table_state : [],
        );

        $room->forceFill([
            'status' => Room::STATUS_WAIT_START,
            'game_uuid' => $this->createNewGameUuid(),
            'table_state' => $nextTableState,
            'seat_token_roles' => [],
            'nomination_state' => null,
            'marked_seat_id' => null,
            'marked_seat_ids' => [],
        ])->save();

        $timerPayload = $this->resumeRoomTimerAfterNomination($room);
        $freshRoom = $room->fresh() ?? $room;
        $this->moderation->updateStorytellerState($freshRoom, [
            'grimoire_open' => false,
            'bluff_role_ids' => json_encode([null, null, null]),
        ]);
        DB::afterCommit(function () use ($freshRoom, $timerPayload, $wasSecret): void {
            if ($timerPayload !== null) {
                $this->roomPresenceBroadcaster->broadcastTimerUpdated($freshRoom, $timerPayload);
            }
            $this->moderation->notifyStorytellers($freshRoom);
            if ($wasSecret) {
                $this->roomPresenceBroadcaster->broadcastSync($freshRoom);
            }
            $this->roomPresenceBroadcaster->broadcastGrimoireCleared($freshRoom, Room::STATUS_WAIT_START);
        });

        return response()->json([
            'data' => [
                'room' => [
                    'status' => (string) $freshRoom->status,
                    'game_uuid' => $this->normalizeGameUuid($freshRoom->game_uuid),
                    'table_state' => is_array($freshRoom->table_state) ? $freshRoom->table_state : [],
                    'seat_token_roles' => $this->normalizeRoomSeatTokenRoles($freshRoom->seat_token_roles),
                    'nomination' => null,
                    'marked_seat_id' => $this->extractSeatNumber($freshRoom->marked_seat_id),
                    'marked_seat_ids' => $this->normalizeStoredMarkedSeatIds($freshRoom->marked_seat_ids, $freshRoom->marked_seat_id),
                ],
            ],
            'message' => 'Гримуар очищен.',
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
            ->select(['id', 'identifier', 'table_state'])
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
        $fromNomination = (bool) ($request->validated('from_nomination') ?? false);
        $currentHandRaised = (bool) ($user->hand_raised ?? false);
        $seatId = $this->extractSeatNumber($user->table_seat);
        $seatPayload = collect(is_array($room->table_state) ? $room->table_state : [])->first(
            fn ($seat) => is_array($seat)
                && $this->extractSeatNumber($seat['id'] ?? $seat['seat_id'] ?? null) === $seatId,
        );
        $bansheeHasAbility = is_array($seatPayload) && $this->isBansheeWithAbility($seatPayload);

        if ($nextHandRaised && $fromNomination && $seatId !== null && ! $bansheeHasAbility) {
            foreach (is_array($room->table_state) ? $room->table_state : [] as $seatPayload) {
                if (! is_array($seatPayload)) {
                    continue;
                }

                $currentSeatId = $this->extractSeatNumber($seatPayload['id'] ?? $seatPayload['seat_id'] ?? null);
                if ($currentSeatId !== $seatId) {
                    continue;
                }

                $isDead = (bool) ($seatPayload['is_dead'] ?? $seatPayload['dead'] ?? false);
                $isVoteUsed = (bool) ($seatPayload['is_vote_used'] ?? $seatPayload['vote_used'] ?? false);
                if ($isDead && $isVoteUsed) {
                    return response()->json([
                        'message' => 'Голос этого мертвого игрока уже использован.',
                    ], Response::HTTP_UNPROCESSABLE_ENTITY);
                }

                break;
            }
        }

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
        $session = $request->validate([
            'table_session' => ['required', 'uuid'],
            'previous_session' => ['nullable', 'uuid'],
        ]);
        [$room, $freshUser, $previousRoomId, $previousSeat] = DB::transaction(function () use ($identifier, $request, $session) {
            $room = Room::query()->where('identifier', $identifier)->lockForUpdate()->firstOrFail();
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            $previousRoomId = $user->room_id;
            $previousSeat = $user->table_seat;
            if ((int) $user->room_id !== (int) $room->id) {
                DB::table('room_grimoire_access')->where('room_id', $room->id)->where('user_id', $user->id)->delete();
            }

            abort_unless($this->moderation->canJoin($room, $user), 403, 'Один из рассказчиков добавил вас в банлист.');
            $this->claimTableSession($room, $user, $session['table_session'], $session['previous_session'] ?? null);
            $joinedSameRoom = (int) $previousRoomId === (int) $room->id;
            $isStoryteller = $this->moderation->isStorytellerOnJoin($room, (int) $user->id);
            $user->forceFill([
                'room_id' => $room->id,
                'table_seat' => $isStoryteller ? 'storyteller' : ($joinedSameRoom ? $previousSeat : null),
                'hand_raised' => $joinedSameRoom && $user->hand_raised,
            ])->save();
            return [$room, $user, $previousRoomId, $previousSeat];
        });

        $joinedSameRoom = (int) $previousRoomId === (int) $room->id;
        $nextSeat = $freshUser->table_seat;
        $previousRoom = null;

        if ($previousRoomId !== null && ! $joinedSameRoom) {
            $previousRoom = Room::query()
                ->select(['id', 'identifier'])
                ->find($previousRoomId);
        }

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

    private function claimTableSession(Room $room, User $user, string $session, ?string $previous = null): void
    {
        // Callers hold the user row lock so competing tabs cannot both claim an expired session.
        $cache = Cache::store('database');
        $key = "table-session:{$room->id}:{$user->id}";
        $owner = $cache->get($key);
        abort_if($owner !== null && $owner !== $session && $owner !== $previous, 409,
            'Этот стол уже открыт в другой вкладке или на другом устройстве.');
        $cache->put($key, $session, now()->addMinutes(2));
    }

    public function tableSession(Request $request, string $identifier): \Illuminate\Http\Response
    {
        $session = $request->validate(['table_session' => ['required', 'uuid']])['table_session'];
        DB::transaction(function () use ($identifier, $request, $session) {
            $room = Room::query()->where('identifier', $identifier)->firstOrFail();
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            if ($request->isMethod('delete')) {
                $cache = Cache::store('database');
                $key = "table-session:{$room->id}:{$user->id}";
                if ($cache->get($key) === $session) {
                    $cache->forget($key);
                }
                return;
            }

            abort_unless((int) $user->room_id === (int) $room->id, 403);
            $this->claimTableSession($room, $user, $session);
        });

        return response()->noContent();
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

    private function spectatorChatRoom(Request $request, string $identifier): Room
    {
        $room = Room::query()->where('identifier', $identifier)->firstOrFail();
        $user = $request->user();
        abort_unless((int) $room->id === (int) $user->room_id && in_array($user->table_seat, [null, 'storyteller'], true),
            403, 'Чат доступен зрителям и рассказчикам.');

        return $room;
    }

    public function spectatorMessages(Request $request, string $identifier): JsonResponse
    {
        $room = $this->spectatorChatRoom($request, $identifier);
        return response()->json(['data' => $this->roomEventMessageService->spectatorMessages($room)]);
    }

    public function sendSpectatorMessage(StoreRoomCommonMessageRequest $request, string $identifier): JsonResponse
    {
        $room = $this->spectatorChatRoom($request, $identifier);
        $message = $this->roomEventMessageService->createSpectatorMessage($room, $request->user(), $request->validated('text'));
        $recipients = $room->users()->where(fn ($query) => $query
            ->whereNull('table_seat')->orWhere('table_seat', 'storyteller'))->pluck('id')->all();
        $this->roomPresenceBroadcaster->broadcastPrivateMessage($room, $message, $recipients);

        return response()->json(['data' => $message], 201);
    }

    /**
     * Send direct message to storyteller in current room.
     */
    public function sendStorytellerMessage(
        StoreRoomStorytellerMessageRequest $request,
        string $identifier,
    ): JsonResponse {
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
     * - any member -> a storyteller
     * - seated player -> neighboring seated player
     */
    public function sendPrivateMessage(
        StoreRoomPrivateMessageRequest $request,
        string $identifier,
    ): JsonResponse {
        $room = Room::query()
            ->select(['id', 'identifier', 'table_state', 'creator_id'])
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

        $senderIsStoryteller = $user->table_seat === 'storyteller';
        $recipientIsStoryteller = $recipient->table_seat === 'storyteller';

        if (! $senderIsStoryteller && ! $recipientIsStoryteller) {
            $senderSeatId = $this->extractSeatNumber($user->table_seat);
            if ($senderSeatId === null) {
                return response()->json([
                    'message' => 'Наблюдатели не могут отправлять личные сообщения игрокам.',
                ], Response::HTTP_FORBIDDEN);
            }

            $recipientSeatId = $this->extractSeatNumber($recipient->table_seat);
            if ($recipientSeatId === null) {
                return response()->json([
                    'message' => 'Получатель не занимает место за столом.',
                ], Response::HTTP_FORBIDDEN);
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
     * Store night information sequence for current room game.
     */
    public function storeNightInfo(
        StoreRoomNightInfoRequest $request,
        string $identifier,
    ): JsonResponse {
        $room = Room::query()
            ->select(['id', 'identifier', 'status', 'game_uuid', 'table_state', 'creator_id'])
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

        $roomStatus = strtolower(trim((string) $room->status));
        if (! str_starts_with($roomStatus, 'night:')) {
            return response()->json([
                'message' => 'Ночная информация доступна только в ночную фазу игры.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $gameUuid = $this->normalizeGameUuid($room->game_uuid);
        if ($gameUuid === null) {
            return response()->json([
                'message' => 'Для текущей игры не найден идентификатор партии.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $seatId = (int) $request->validated('seat_id');
        $visibleSeatIds = $this->visibleRoomSeatIds($room);
        if ($visibleSeatIds !== [] && ! in_array($seatId, $visibleSeatIds, true)) {
            return response()->json([
                'message' => 'Указанное место не используется на текущем столе.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $seatUser = User::query()
            ->select(['id', 'name', 'avatar', 'room_id', 'table_seat'])
            ->where('room_id', $room->id)
            ->where(function ($query) use ($seatId): void {
                $query
                    ->where('table_seat', "seat-{$seatId}")
                    ->orWhere('table_seat', (string) $seatId);
            })
            ->first();

        $senderSeatId = $this->extractSeatNumber($user->table_seat);
        $senderIsStoryteller = trim((string) $user->table_seat) === 'storyteller';
        if (! $senderIsStoryteller) {
            if ($senderSeatId === null || $senderSeatId !== $seatId) {
                return response()->json([
                    'message' => 'Игрок может отвечать только за свое место.',
                ], Response::HTTP_FORBIDDEN);
            }
        }

        $recipient = $senderIsStoryteller ? $seatUser : $storyteller;
        if (! $recipient instanceof User) {
            return response()->json([
                'message' => 'Для указанного места сейчас нет игрока.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ((int) $recipient->id === (int) $user->id) {
            return response()->json([
                'message' => 'Нельзя отправить ночную информацию самому себе.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $storedMessages = $this->normalizeStoredNightInfoMessages($request->validated('messages'));
        $hasGrimoireMessage = collect($storedMessages)->contains(
            static fn (array $message): bool => ($message['kind'] ?? '') === 'grimoire',
        );
        if ($hasGrimoireMessage) {
            if (! $senderIsStoryteller) {
                return response()->json([
                    'message' => 'Только ведущий может отправить гримуар.',
                ], Response::HTTP_FORBIDDEN);
            }

            $targetRoleId = strtolower(trim((string) ($this->seatTokenRolesFromTableState($room->table_state)[$seatId] ?? '')));
            if (! in_array($targetRoleId, ['spy', 'widow'], true)) {
                return response()->json([
                    'message' => 'Гримуар можно отправить только Шпиону или Вдове.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            $grimoire = $this->roomGrimoireSnapshot($room);
            foreach ($storedMessages as &$message) {
                if (($message['kind'] ?? '') === 'grimoire') {
                    $message['grimoire'] = $grimoire;
                }
            }
            unset($message);
        }

        $nightInfo = NightInfo::query()->create([
            'room_id' => $room->id,
            'sender_id' => $user->id,
            'recipient_id' => $recipient?->id,
            'seat_id' => $seatId,
            'status' => (string) $room->status,
            'game_uuid' => $gameUuid,
            'messages' => ['cards' => $storedMessages, 'sender_is_storyteller' => $senderIsStoryteller],
        ]);

        $nightInfoResource = new NightInfoResource(
            $nightInfo->loadMissing(['sender:id,name,avatar', 'recipient:id,name,avatar']),
        );
        $nightInfoPayload = $nightInfoResource->resolve();
        $otherStorytellerIds = $room->storytellers()->where('users.id', '!=', $user->id)->pluck('users.id')->all();
        foreach (array_unique([(int) $recipient->id, ...$otherStorytellerIds]) as $recipientId) {
            $this->roomPresenceBroadcaster->broadcastNightInfo($room, (int) $recipientId, $nightInfoPayload);
        }

        return $nightInfoResource
            ->additional([
                'message' => 'Ночная информация сохранена.',
            ])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Return full night-info conversation for one seat in current night.
     */
    public function nightInfoHistory(Request $request, string $identifier, int $seatId): JsonResponse
    {
        $room = Room::query()
            ->select(['id', 'identifier', 'status', 'game_uuid', 'table_state'])
            ->where('identifier', $identifier)
            ->firstOrFail();

        $user = $request->user();
        if ((int) $user->room_id !== (int) $room->id) {
            return response()->json([
                'message' => 'Р’С‹ РЅРµ РЅР°С…РѕРґРёС‚РµСЃСЊ РІ СЌС‚РѕР№ РєРѕРјРЅР°С‚Рµ.',
            ], Response::HTTP_FORBIDDEN);
        }

        $roomStatus = strtolower(trim((string) $room->status));
        if (! str_starts_with($roomStatus, 'night:')) {
            return response()->json([
                'message' => 'РСЃС‚РѕСЂРёСЏ РЅРѕС‡РЅРѕР№ РёРЅС„РѕСЂРјР°С†РёРё РґРѕСЃС‚СѓРїРЅР° С‚РѕР»СЊРєРѕ РІ РЅРѕС‡РЅСѓСЋ С„Р°Р·Сѓ РёРіСЂС‹.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $gameUuid = $this->normalizeGameUuid($room->game_uuid);
        if ($gameUuid === null) {
            return response()->json([
                'message' => 'Р”Р»СЏ С‚РµРєСѓС‰РµР№ РёРіСЂС‹ РЅРµ РЅР°Р№РґРµРЅ РёРґРµРЅС‚РёС„РёРєР°С‚РѕСЂ РїР°СЂС‚РёРё.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $visibleSeatIds = $this->visibleRoomSeatIds($room);
        if ($visibleSeatIds !== [] && ! in_array($seatId, $visibleSeatIds, true)) {
            return response()->json([
                'message' => 'РЈРєР°Р·Р°РЅРЅРѕРµ РјРµСЃС‚Рѕ РЅРµ РёСЃРїРѕР»СЊР·СѓРµС‚СЃСЏ РЅР° С‚РµРєСѓС‰РµРј СЃС‚РѕР»Рµ.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (trim((string) $user->table_seat) !== 'storyteller') {
            $viewerSeatId = $this->extractSeatNumber($user->table_seat);
            if ($viewerSeatId === null || $viewerSeatId !== $seatId) {
                return response()->json([
                    'message' => 'РРіСЂРѕРє РјРѕР¶РµС‚ РїСЂРѕСЃРјР°С‚СЂРёРІР°С‚СЊ С‚РѕР»СЊРєРѕ СЃРІРѕСЋ РЅРѕС‡РЅСѓСЋ РёРЅС„РѕСЂРјР°С†РёСЋ.',
                ], Response::HTTP_FORBIDDEN);
            }
        }

        return response()->json([
            'data' => $this->nightInfoConversationHistory(
                room: $room,
                gameUuid: $gameUuid,
                status: (string) $room->status,
                seatId: $seatId,
                viewer: $user,
            ),
        ]);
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

        if ($user->table_seat !== 'storyteller') {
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

        if ($targetUser->table_seat === 'storyteller') {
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
        $this->broadcastReleasedSeat($room, $freshTargetUser, $previousSeat, $targetHandRaised);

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
            ->select(['id', 'identifier', 'creator_id', 'status', 'game_uuid', 'table_state'])
            ->where('identifier', $identifier)
            ->firstOrFail();

        $user = $request->user();
        if ((int) $user->room_id !== (int) $room->id) {
            return response()->json([
                'message' => 'Вы не находитесь в этой комнате.',
            ], Response::HTTP_FORBIDDEN);
        }

        $isStoryteller = $user->table_seat === 'storyteller';

        if (! $isStoryteller) {
            return response()->json([
                'message' => 'Управлять стульями может только ведущий.',
            ], Response::HTTP_FORBIDDEN);
        }

        $requestedSeatIds = $this->normalizeRoomSeatIdsPreserveOrder($request->validated('table_seat_ids'));
        $removeSeatId = $this->extractSeatNumber($request->validated('remove_seat_id'));
        abort_if($removeSeatId !== null && $user->table_seat !== 'storyteller', 403, 'Удалять места может только ведущий.');
        [$room, $releasedUsers] = DB::transaction(function () use ($room, $requestedSeatIds, $removeSeatId) {
            $room = Room::query()->lockForUpdate()->findOrFail($room->id);
            $releasedUsers = [];

            if ($removeSeatId !== null) {
                $seatedUsers = User::query()->where('room_id', $room->id)->whereNotNull('table_seat')->lockForUpdate()->get();
                foreach ($seatedUsers as $seatedUser) {
                    $seatId = $this->extractSeatNumber($seatedUser->table_seat);
                    if ($seatId !== $removeSeatId) {
                        continue;
                    }
                    $releasedUsers[] = [$seatedUser, (string) $seatedUser->table_seat, (bool) $seatedUser->hand_raised];
                    $seatedUser->forceFill(['table_seat' => null, 'hand_raised' => false])->save();
                }
                $requestedSeatIds = array_values(array_diff($room->table_seat_ids, [$removeSeatId]));
            }

            $nextSeatIds = $this->mergeSeatIds($requestedSeatIds, $this->occupiedRoomSeatIds($room));
            DB::table('pending_seat_deaths')->where('room_id', $room->id)->whereNotIn('seat_id', $nextSeatIds)->delete();
            $room->forceFill(['table_seat_ids' => $nextSeatIds])->save();

            return [$room, $releasedUsers];
        });

        foreach ($releasedUsers as [$releasedUser, $previousSeat, $handRaised]) {
            $this->broadcastReleasedSeat($room, $releasedUser, $previousSeat, $handRaised);
        }
        $this->roomPresenceBroadcaster->broadcastSync($room, $user->fresh() ?? $user);

        return response()->json([
            'data' => [
                'room_id' => $room->id,
                'identifier' => $room->identifier,
                'table_state' => is_array($room->table_state) ? $room->table_state : [],
                'table_seat_ids' => $room->table_seat_ids,
                'seat_token_roles' => $room->seat_token_roles,
            ],
            'message' => 'Список стульев обновлен.',
        ]);
    }

    public function swapSeatPlayers(Request $request, string $identifier): JsonResponse
    {
        $validated = $request->validate([
            'from_seat_id' => ['required', 'integer', 'min:1', 'max:20'],
            'to_seat_id' => ['required', 'integer', 'min:1', 'max:20', 'different:from_seat_id'],
        ]);
        $fromSeatId = (int) $validated['from_seat_id'];
        $toSeatId = (int) $validated['to_seat_id'];
        $user = $request->user();

        $room = DB::transaction(function () use ($identifier, $user, $fromSeatId, $toSeatId) {
            $room = Room::query()->where('identifier', $identifier)->lockForUpdate()->firstOrFail();
            abort_unless((int) $user->room_id === (int) $room->id && $user->table_seat === 'storyteller', 403, 'Перемещать игроков может только ведущий комнаты.');

            $tableState = $room->table_state;
            $seatIndexes = array_flip(array_column($tableState, 'id'));
            abort_unless(isset($seatIndexes[$fromSeatId], $seatIndexes[$toSeatId]), 422, 'Одно из мест отсутствует на столе.');

            $seatedUsers = User::query()->where('room_id', $room->id)->whereNotNull('table_seat')->lockForUpdate()->get();
            foreach ($seatedUsers as $seatedUser) {
                $nextSeatId = match ($this->extractSeatNumber($seatedUser->table_seat)) {
                    $fromSeatId => $toSeatId,
                    $toSeatId => $fromSeatId,
                    default => null,
                };
                if ($nextSeatId !== null) {
                    $seatedUser->forceFill(['table_seat' => 'seat-'.$nextSeatId])->save();
                }
            }

            $pendingDeaths = DB::table('pending_seat_deaths')->where('room_id', $room->id);
            $pendingSeats = (clone $pendingDeaths)->whereIn('seat_id', [$fromSeatId, $toSeatId])->pluck('seat_id');
            if ($pendingSeats->count() === 1) {
                $source = (int) $pendingSeats->first();
                $pendingDeaths->where('seat_id', $source)->update([
                    'seat_id' => $source === $fromSeatId ? $toSeatId : $fromSeatId,
                ]);
                DB::afterCommit(fn () => $this->moderation->notifyStorytellers($room));
            }
            $fromIndex = $seatIndexes[$fromSeatId];
            $toIndex = $seatIndexes[$toSeatId];
            foreach (['role_id', 'is_role_revealed', 'grimoire_role_revealed'] as $field) {
                [$tableState[$fromIndex][$field], $tableState[$toIndex][$field]] = [
                    $tableState[$toIndex][$field],
                    $tableState[$fromIndex][$field],
                ];
            }
            $room->forceFill(['table_state' => $tableState])->save();

            return $room;
        });

        $this->roomPresenceBroadcaster->broadcastSync($room);

        return response()->json([
            'data' => [
                'members' => $this->roomPresenceBroadcaster->membersSnapshot($room),
                'table_state' => $room->table_state,
            ],
        ]);
    }

    private function broadcastReleasedSeat(Room $room, User $user, string $previousSeat, bool $handRaised): void
    {
        if ($handRaised) {
            $this->roomPresenceBroadcaster->broadcastHandRaisedUpdated($room, $user, false);
        }
        $message = $this->roomEventMessageService->createSeatLeaveMessage($room, $user, $previousSeat);
        $this->roomPresenceBroadcaster->broadcastSeatLeave($user, $room, $previousSeat);
        if ($message !== null) {
            $this->roomPresenceBroadcaster->broadcastTableMessage($room, $message);
        }
    }

    /**
     * Update reminder tokens assigned to a table seat (storyteller only).
     */
    public function updateSeatReminderTokens(Request $request, string $identifier): JsonResponse
    {
        $validated = $request->validate([
            'seat_id' => ['required', 'integer', 'min:1', 'max:20'],
            'reminder_tokens' => ['nullable', 'array'],
            'reminder_tokens.*' => ['required'],
            'operation' => ['sometimes', 'in:add,remove'],
            'token_id' => ['required_if:operation,remove', 'string', 'max:160'],
        ]);

        return DB::transaction(fn () => $this->persistSeatReminderTokens($request, $identifier, $validated));
    }

    private function persistSeatReminderTokens(Request $request, string $identifier, array $validated): JsonResponse
    {
        $room = Room::query()
            ->select(['id', 'identifier', 'creator_id', 'table_state'])
            ->where('identifier', $identifier)
            ->lockForUpdate()
            ->firstOrFail();
        $user = $request->user();

        if ((int) $user->room_id !== (int) $room->id) {
            return response()->json(['message' => 'Вы не находитесь в этой комнате.'], Response::HTTP_FORBIDDEN);
        }

        if (trim((string) $user->table_seat) !== 'storyteller') {
            return response()->json(['message' => 'Только ведущий может управлять общими жетонами напоминаний.'], Response::HTTP_FORBIDDEN);
        }

        $seatId = (int) $validated['seat_id'];
        $operation = $validated['operation'] ?? null;
        $tokensById = [];
        foreach ($validated['reminder_tokens'] ?? [] as $index => $rawToken) {
            if (is_string($rawToken)) {
                $label = trim($rawToken);
                $roleId = null;
                $tokenId = $label === '' ? '' : 'legacy:'.$label;
            } elseif (is_array($rawToken)) {
                $label = trim((string) ($rawToken['label'] ?? ''));
                $roleId = isset($rawToken['role_id']) ? trim((string) $rawToken['role_id']) : null;
                $roleId = $roleId === '' ? null : $roleId;
                $tokenId = trim((string) ($rawToken['id'] ?? ''));
                if ($tokenId === '' && $label !== '') {
                    $tokenId = ($roleId ?? 'custom:'.mb_strtolower($label)).':'.$index;
                }
            } else {
                return response()->json(['message' => 'Некорректный жетон напоминания.'], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            if ($label === '' || mb_strlen($label) > 60 || mb_strlen($tokenId) > 160 || ($roleId !== null && mb_strlen($roleId) > 100)) {
                return response()->json(['message' => 'Некорректный жетон напоминания.'], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            $tokensById[$tokenId] = [
                'id' => $tokenId,
                'label' => $label,
                'role_id' => $roleId,
            ];
        }
        $tokens = array_values($tokensById);
        $tableState = is_array($room->table_state) ? $room->table_state : [];
        $requestedTokenIds = array_column($tokens, 'id');
        $requestedLabels = array_column($tokens, 'label');
        $repeatableLabels = ['добро', 'зло'];
        $requestedRepeatableLabels = array_values(array_intersect(
            array_map(static fn (string $label): string => Str::lower(trim($label)), $requestedLabels),
            $repeatableLabels,
        ));

        $tokenIdentity = static function (mixed $token): string {
            if (is_array($token)) {
                $id = trim((string) ($token['id'] ?? ''));
                if ($id !== '') {
                    return $id;
                }
                $label = trim((string) ($token['label'] ?? ''));
                return $label === '' ? '' : 'legacy:'.$label;
            }

            $label = trim((string) $token);
            return $label === '' ? '' : 'legacy:'.$label;
        };

        foreach ($tableState as &$existingSeatPayload) {
            if (! is_array($existingSeatPayload)
                || $this->extractSeatNumber($existingSeatPayload['id'] ?? null) === $seatId
            ) {
                continue;
            }

            $existingTokens = is_array($existingSeatPayload['reminder_tokens'] ?? null)
                ? $existingSeatPayload['reminder_tokens']
                : [];
            $remainingTokens = array_values(array_filter(
                $existingTokens,
                static function (mixed $existingToken) use ($tokenIdentity, $requestedTokenIds, $requestedLabels, $requestedRepeatableLabels): bool {
                    $existingLabel = is_array($existingToken)
                        ? trim((string) ($existingToken['label'] ?? ''))
                        : trim((string) $existingToken);
                    if (in_array(Str::lower($existingLabel), $requestedRepeatableLabels, true)) {
                        return true;
                    }

                    if (in_array($tokenIdentity($existingToken), $requestedTokenIds, true)) {
                        return false;
                    }

                    if (is_string($existingToken)) {
                        return ! in_array(trim($existingToken), $requestedLabels, true);
                    }

                    if (is_array($existingToken) && str_starts_with((string) ($existingToken['id'] ?? ''), 'legacy:')) {
                        return ! in_array(trim((string) ($existingToken['label'] ?? '')), $requestedLabels, true);
                    }

                    return true;
                },
            ));

            if (count($remainingTokens) !== count($existingTokens)) {
                $existingSeatPayload['reminder_tokens'] = $remainingTokens;
            }
        }
        unset($existingSeatPayload);

        $seatFound = false;

        foreach ($tableState as &$seatPayload) {
            if (! is_array($seatPayload) || $this->extractSeatNumber($seatPayload['id'] ?? null) !== $seatId) {
                continue;
            }

            $existingById = array_column($seatPayload['reminder_tokens'] ?? [], null, 'id');
            if ($operation === 'add') {
                $tokens = array_values(array_replace($existingById, $tokensById));
            } elseif ($operation === 'remove') {
                unset($existingById[$validated['token_id']]);
                $tokens = array_values($existingById);
            }
            $seatPayload['reminder_tokens'] = $tokens;
            $seatFound = true;
            break;
        }
        unset($seatPayload);

        if (! $seatFound) {
            return response()->json(['message' => 'Место не найдено на столе.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $room->forceFill(['table_state' => $tableState])->save();
        $freshRoom = $room->fresh() ?? $room;
        DB::afterCommit(function () use ($freshRoom, $user): void {
            $this->roomPresenceBroadcaster->broadcastSync($freshRoom, $user->fresh() ?? $user);
            $this->moderation->notifyStorytellers($freshRoom, 'table');
        });

        return response()->json([
            'data' => [
                'seat_id' => $seatId,
                'reminder_tokens' => $tokens,
                'table_state' => is_array($freshRoom->table_state) ? $freshRoom->table_state : [],
            ],
            'message' => 'Жетоны напоминаний обновлены.',
        ]);
    }

    /**
     * Update distributed seat token roles for room table (storyteller only).
     */
    public function updateSeatTokenRoles(Request $request, string $identifier): JsonResponse
    {
        $validated = $request->validate([
            'seat_token_roles' => ['nullable', 'array'],
            'only_unassigned' => ['sometimes', 'boolean'],
            'changed_seat_ids' => ['sometimes', 'array'],
            'changed_seat_ids.*' => ['integer', 'between:1,20'],
            'set_status_first_night' => ['sometimes', 'boolean'],
            'revealed_seat_ids' => ['sometimes', 'array'],
            'hidden_seat_ids' => ['sometimes', 'array'],
            'grimoire_revealed' => ['sometimes', 'boolean'],
            'grimoire_revealed_seat_ids' => ['sometimes', 'array'],
            'grimoire_reveal_seat_id' => ['sometimes', 'integer', 'between:1,20'],
            'victory_presentation_dismissed' => ['sometimes', 'boolean'],
            'role_alignments' => ['sometimes', 'array'],
            'role_alignments.*' => ['nullable', 'in:neutral,good,evil'],
        ]);

        return DB::transaction(fn () => $this->persistSeatTokenRoles($request, $identifier, $validated));
    }

    private function persistSeatTokenRoles(Request $request, string $identifier, array $validated): JsonResponse
    {
        $room = Room::query()
            ->with(['fabled:id,name,image'])
            ->select(['id', 'identifier', 'creator_id', 'status', 'game_uuid', 'table_state'])
            ->where('identifier', $identifier)
            ->lockForUpdate()
            ->firstOrFail();

        $user = $request->user();
        if ((int) $user->room_id !== (int) $room->id) {
            return response()->json([
                'message' => 'Вы не находитесь в этой комнате.',
            ], Response::HTTP_FORBIDDEN);
        }

        $isStoryteller = $user->table_seat === 'storyteller';
        if (! $isStoryteller) {
            return response()->json([
                'message' => 'Только ведущий может раздавать роли.',
            ], Response::HTTP_FORBIDDEN);
        }

        $onlyUnassigned = (bool) ($validated['only_unassigned'] ?? false);
        $setStatusFirstNight = (bool) ($validated['set_status_first_night'] ?? false)
            && $room->status === Room::STATUS_WAIT_START;
        $storedSeatTokenRoles = $this->normalizeRoomSeatTokenRoles($room->seat_token_roles);
        $seatTokenRoles = array_key_exists('seat_token_roles', $validated)
            ? $this->normalizeRoomSeatTokenRoles($validated['seat_token_roles'])
            : $storedSeatTokenRoles;
        if (isset($validated['changed_seat_ids'])) {
            $changedSeats = array_flip($this->normalizeRoomSeatIds($validated['changed_seat_ids']));
            $seatTokenRoles = array_replace(
                array_diff_key($storedSeatTokenRoles, $changedSeats),
                array_intersect_key($seatTokenRoles, $changedSeats),
            );
            ksort($seatTokenRoles);
        }
        if ($onlyUnassigned) {
            abort_if(
                str_starts_with((string) $room->status, 'finished:')
                    || $seatTokenRoles === []
                    || array_diff(array_keys($seatTokenRoles), $room->table_seat_ids) !== []
                    || array_intersect_key($seatTokenRoles, $storedSeatTokenRoles) !== [],
                409,
                'Состав стола изменился. Можно раздать роли только местам без роли.',
            );
        }
        $revealedSeatIds = $this->normalizeRoomSeatIds($validated['revealed_seat_ids'] ?? []);
        $hiddenSeatIds = $this->normalizeRoomSeatIds($validated['hidden_seat_ids'] ?? []);
        $grimoireRevealedSeatIds = $this->normalizeRoomSeatIds($validated['grimoire_revealed_seat_ids'] ?? []);
        if (isset($validated['grimoire_reveal_seat_id'])) {
            $grimoireRevealedSeatIds = array_values(array_unique([
                ...$grimoireRevealedSeatIds,
                ...array_column(array_filter($room->table_state, fn ($seat) => $seat['grimoire_role_revealed'] ?? false), 'id'),
                (int) $validated['grimoire_reveal_seat_id'],
            ]));
            $validated['grimoire_revealed_seat_ids'] = $grimoireRevealedSeatIds;
        }
        $visibleSeatIds = $this->visibleRoomSeatIds($room);
        if ($visibleSeatIds !== []) {
            $visibleSeatLookup = array_flip($visibleSeatIds);
            $seatTokenRoles = array_filter(
                $seatTokenRoles,
                static fn (int $seatId): bool => isset($visibleSeatLookup[$seatId]),
                ARRAY_FILTER_USE_KEY
            );
            $revealedSeatIds = array_values(array_filter(
                $revealedSeatIds,
                static fn (int $seatId): bool => isset($visibleSeatLookup[$seatId])
            ));
            $hiddenSeatIds = array_values(array_filter(
                $hiddenSeatIds,
                static fn (int $seatId): bool => isset($visibleSeatLookup[$seatId])
            ));
            $grimoireRevealedSeatIds = array_values(array_filter(
                $grimoireRevealedSeatIds,
                static fn (int $seatId): bool => isset($visibleSeatLookup[$seatId])
            ));
        }

        $gardenerActive = $this->roomHasGardenerFabled($room);
        $keepRolesHiddenForGardener = $setStatusFirstNight && $gardenerActive && $revealedSeatIds === [];
        if ($keepRolesHiddenForGardener) {
            $hiddenSeatIds = array_values(array_unique([
                ...$hiddenSeatIds,
                ...array_keys($seatTokenRoles),
            ]));
            $revealedSeatIds = [];
        }

        $tableState = is_array($room->table_state) ? $room->table_state : [];
        $roleAlignments = [];
        foreach (($validated['role_alignments'] ?? []) as $seatKey => $alignment) {
            $seatId = $this->extractSeatNumber($seatKey);
            if ($seatId !== null && ($alignment === null || in_array($alignment, ['neutral', 'good', 'evil'], true))) {
                $roleAlignments[$seatId] = $alignment;
            }
        }
        $revealedSeatLookup = array_flip($revealedSeatIds);
        $hiddenSeatLookup = array_flip($hiddenSeatIds);
        foreach ($tableState as &$seatPayload) {
            if (! is_array($seatPayload)) {
                continue;
            }

            $seatId = $this->extractSeatNumber($seatPayload['id'] ?? null);
            if ($seatId === null) {
                continue;
            }

            $previousRoleId = trim((string) ($seatPayload['role_id'] ?? ''));
            if (array_key_exists($seatId, $seatTokenRoles)) {
                $seatPayload['role_id'] = $seatTokenRoles[$seatId];
            } elseif ($onlyUnassigned) {
                continue;
            } else {
                $seatPayload['role_id'] = null;
                unset($seatPayload['role_alignment']);
                $seatPayload['is_role_revealed'] = false;
                continue;
            }

            if ($previousRoleId !== trim((string) $seatPayload['role_id'])) {
                unset($seatPayload['role_alignment']);
            }
            if (array_key_exists($seatId, $roleAlignments)) {
                if ($roleAlignments[$seatId] === null) {
                    unset($seatPayload['role_alignment']);
                } else {
                    $seatPayload['role_alignment'] = $roleAlignments[$seatId];
                }
            }

            if (isset($revealedSeatLookup[$seatId])) {
                $seatPayload['is_role_revealed'] = true;
                continue;
            }

            if (isset($hiddenSeatLookup[$seatId])) {
                $seatPayload['is_role_revealed'] = false;
                continue;
            }

            $seatPayload['is_role_revealed'] = (bool) ($seatPayload['is_role_revealed'] ?? false);
        }
        unset($seatPayload);

        $shouldResetGrimoireRevealState = $setStatusFirstNight
            || (! $onlyUnassigned && $seatTokenRoles !== $storedSeatTokenRoles
                && ! array_key_exists('victory_presentation_dismissed', $validated));
        $nextGrimoireRevealState = array_key_exists('grimoire_revealed', $validated)
            ? (bool) $validated['grimoire_revealed']
            : ($shouldResetGrimoireRevealState ? false : null);
        $nextVictoryPresentationDismissed = array_key_exists('victory_presentation_dismissed', $validated)
            ? (bool) $validated['victory_presentation_dismissed']
            : ($shouldResetGrimoireRevealState ? false : null);
        $shouldClearIndividualGrimoireReveals = $nextGrimoireRevealState === false || $shouldResetGrimoireRevealState;
        if (($nextGrimoireRevealState !== null || $nextVictoryPresentationDismissed !== null || $grimoireRevealedSeatIds !== [] || $shouldClearIndividualGrimoireReveals) && $tableState !== []) {
            foreach ($tableState as &$seatPayload) {
                if (is_array($seatPayload)) {
                    if ($nextGrimoireRevealState !== null) {
                        $seatPayload['grimoire_revealed'] = false;
                    }
                    if ($shouldClearIndividualGrimoireReveals) {
                        $seatPayload['grimoire_role_revealed'] = false;
                    }
                    if ($nextVictoryPresentationDismissed !== null) {
                        $seatPayload['victory_presentation_dismissed'] = false;
                    }
                    $seatId = $this->extractSeatNumber($seatPayload['id'] ?? null);
                    if ($seatId !== null && trim((string) ($seatPayload['role_id'] ?? '')) !== ''
                        && in_array($seatId, $grimoireRevealedSeatIds, true)) {
                        $seatPayload['grimoire_role_revealed'] = true;
                    }
                }
            }
            unset($seatPayload);
            $firstSeatKey = array_key_first($tableState);
            if ($firstSeatKey !== null && is_array($tableState[$firstSeatKey])) {
                if ($nextGrimoireRevealState !== null) {
                    $tableState[$firstSeatKey]['grimoire_revealed'] = $nextGrimoireRevealState;
                }
                if ($nextGrimoireRevealState === true) {
                    foreach ($tableState as &$seatPayload) {
                        if (is_array($seatPayload) && trim((string) ($seatPayload['role_id'] ?? '')) !== '') {
                            $seatPayload['grimoire_role_revealed'] = true;
                        }
                    }
                    unset($seatPayload);
                }
                if ($nextVictoryPresentationDismissed !== null) {
                    $tableState[$firstSeatKey]['victory_presentation_dismissed'] = $nextVictoryPresentationDismissed;
                }
            }
        }

        $nextStatus = $room->status;
        $nextGameUuid = $this->normalizeGameUuid($room->game_uuid);
        if ($setStatusFirstNight && $seatTokenRoles !== [] && ! $keepRolesHiddenForGardener) {
            $nextStatus = Room::STATUS_WAIT_FIRST_NIGHT;
            $nextGameUuid = $this->createNewGameUuid();
        }

        $room->forceFill([
            'table_state' => $tableState,
            'status' => $nextStatus,
            'game_uuid' => $nextGameUuid,
        ])->save();

        $dealtSeatIds = match (true) {
            $gardenerActive && $setStatusFirstNight => array_values(array_intersect($revealedSeatIds, array_keys($seatTokenRoles))),
            $onlyUnassigned && ! $gardenerActive => array_keys($seatTokenRoles),
            default => [],
        };
        $roleDeal = $dealtSeatIds !== [] ? [
            'id' => (string) Str::uuid(),
            'seat_ids' => $dealtSeatIds,
        ] : null;
        DB::afterCommit(fn () => $this->roomPresenceBroadcaster->broadcastSync($room, $user->fresh() ?? $user, $roleDeal));

        return response()->json([
            'data' => [
                'room_id' => $room->id,
                'identifier' => $room->identifier,
                'status' => (string) ($room->status ?? ''),
                'game_uuid' => $this->normalizeGameUuid($room->game_uuid),
                'table_state' => is_array($room->table_state) ? $room->table_state : [],
                'seat_token_roles' => $this->normalizeRoomSeatTokenRoles($room->seat_token_roles),
                'role_deal' => $roleDeal,
            ],
            'message' => 'Роли мест на столе обновлены.',
        ]);
    }

    /**
     * Update authenticated user table seat inside room.
     */
    public function updateSeat(UpdateRoomSeatRequest $request, string $identifier): JsonResponse
    {
        $room = Room::query()
            ->select(['id', 'identifier', 'creator_id', 'table_state'])
            ->where('identifier', $identifier)
            ->firstOrFail();

        $user = $request->user();
        if ((int) $user->room_id !== (int) $room->id) {
            return response()->json([
                'message' => 'Вы не находитесь в этой комнате.',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($user->table_seat === 'storyteller') {
            return response()->json([
                'message' => 'Рассказчик не может занимать место игрока.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $hasEverReceivedGrimoire = DB::table('room_grimoire_access')
            ->where('room_id', $room->id)
            ->where('user_id', $user->id)
            ->where('was_granted', true)
            ->exists();
        abort_unless(
            ! $hasEverReceivedGrimoire,
            Response::HTTP_FORBIDDEN,
            'До очистки гримуара нельзя занимать место.',
        );

        $nextSeat = (string) $request->validated('table_seat');
        abort_unless(
            in_array($this->extractSeatNumber($nextSeat), array_slice($room->table_seat_ids, 0, 12), true),
            422,
            'Это место недоступно для посадки.',
        );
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
        if ($previousSeat === 'storyteller') {
            $this->moderation->invitations($room)->where('invitee_id', $user->id)->where('status', 'accepted')->delete();
        }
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
     * Resolve allowed status transitions from current room status.
     *
     * @return array<int, string>
     */
    private function allowedRoomStatusTransitions(string $currentStatus): array
    {
        $status = strtolower(trim($currentStatus));
        if ($status === 'night:first') {
            $status = Room::STATUS_FIRST_NIGHT;
        }

        if ($status === Room::STATUS_WAIT_START) {
            return [];
        }

        if ($status === Room::STATUS_WAIT_FIRST_NIGHT) {
            return [Room::STATUS_FIRST_NIGHT];
        }

        if (preg_match('/^night:(\d+)$/', $status, $matches) === 1) {
            $nightNumber = (int) ($matches[1] ?? 0);
            if ($nightNumber < 1) {
                return [];
            }

            $allowed = [
                sprintf('day:%d', $nightNumber),
                'finished:good',
                'finished:evil',
            ];

            if ($nightNumber === 1) {
                $allowed[] = Room::STATUS_WAIT_FIRST_NIGHT;
            } else {
                $allowed[] = sprintf('day:%d', $nightNumber - 1);
            }

            return $allowed;
        }

        if (preg_match('/^day:(\d+)$/', $status, $matches) === 1) {
            $dayNumber = (int) ($matches[1] ?? 0);
            if ($dayNumber < 1) {
                return [];
            }

            return [
                sprintf('night:%d', $dayNumber + 1),
                sprintf('night:%d', $dayNumber),
                'finished:good',
                'finished:evil',
            ];
        }

        return [];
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
     * Normalize seat token roles map from payload/storage.
     *
     * @param  mixed  $value
     * @return array<int, string>
     */
    private function normalizeRoomSeatTokenRoles(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $value = $decoded;
            }
        }

        if (! is_array($value)) {
            return [];
        }

        $normalizedMap = [];

        foreach ($value as $seatKey => $roleId) {
            $seatId = $this->extractSeatNumber($seatKey);
            if ($seatId === null) {
                continue;
            }

            $normalizedRoleId = trim((string) $roleId);
            if ($normalizedRoleId === '') {
                continue;
            }

            $normalizedMap[$seatId] = $normalizedRoleId;
        }

        if ($normalizedMap === []) {
            return [];
        }

        ksort($normalizedMap);
        return $normalizedMap;
    }

    /**
     * Filter table state visibility for current viewer.
     *
     * Storyteller sees full roles map.
     * Regular players see role only on their own seat.
     * Spectators see table without roles.
     *
     * @param  array<int, array<string, mixed>>  $tableState
     * @return array<int, array<string, mixed>>
     */
    private function filterTableStateForViewer(array $tableState, User $viewer, bool $revealAllRoles = false): array
    {
        $tableState = array_map(static function (array $seat): array {
            unset($seat['setup_outsider_count']);
            return $seat;
        }, $tableState);
        $isTravelerRoleId = static function (mixed $roleId): bool {
            $normalizedRoleId = strtolower(trim((string) $roleId));
            return $normalizedRoleId !== '' && str_starts_with($normalizedRoleId, 'traveler:');
        };
        $grimoireRolesRevealed = collect($tableState)->contains(
            static fn (array $seat): bool => (bool) ($seat['grimoire_revealed'] ?? false),
        );
        $revealEveryRole = $revealAllRoles || $grimoireRolesRevealed;
        $isStoryteller = strtolower(trim((string) $viewer->table_seat)) === 'storyteller';
        $hasDrunkReminder = static function (array $seat): bool {
            foreach (($seat['reminder_tokens'] ?? []) as $token) {
                if (! is_array($token)) {
                    continue;
                }

                $roleId = strtolower(trim((string) ($token['role_id'] ?? '')));
                $label = Str::lower(trim((string) ($token['label'] ?? '')));
                if ($roleId === 'drunk' || $label === 'пьяница') {
                    return true;
                }
            }

            return false;
        };
        $applyDrunkGrimoireRole = function (array $seat) use ($hasDrunkReminder, $revealEveryRole): array {
            $seat['has_banshee_ability'] = $this->isBansheeWithAbility($seat);
            if (($revealEveryRole || (bool) ($seat['grimoire_role_revealed'] ?? false)) && $hasDrunkReminder($seat)) {
                $seat['role_id'] = 'drunk';
                $seat['role_alignment'] = 'good';
                $seat['is_role_revealed'] = true;
            }

            return $seat;
        };

        if ($isStoryteller) {
            return array_values(array_map($applyDrunkGrimoireRole, $tableState));
        }

        if ($revealEveryRole) {
            return array_values(array_map(
                static function (array $seat) use ($applyDrunkGrimoireRole): array {
                    $seat = $applyDrunkGrimoireRole($seat);
                    unset($seat['reminder_tokens']);
                    return $seat;
                },
                $tableState,
            ));
        }

        $viewerSeatId = $this->extractSeatNumber($viewer->table_seat);
        if ($viewerSeatId === null) {
            return array_values(array_map(
                static function (array $seat) use ($isTravelerRoleId, $applyDrunkGrimoireRole): array {
                    $nextSeat = $seat;
                    $isGrimoireRoleRevealed = (bool) ($nextSeat['grimoire_role_revealed'] ?? false);
                    $nextSeat = $applyDrunkGrimoireRole($nextSeat);
                    unset($nextSeat['reminder_tokens']);
                    unset($nextSeat['grimoire_revealed']);
                    unset($nextSeat['victory_presentation_dismissed']);
                    unset($nextSeat['role_alignment']);
                    if (! $isGrimoireRoleRevealed && ! $isTravelerRoleId($nextSeat['role_id'] ?? null)) {
                        $nextSeat['role_id'] = null;
                    }

                    return $nextSeat;
                },
                $tableState,
            ));
        }

        return array_values(array_map(
            static function (array $seat) use ($viewerSeatId, $isTravelerRoleId, $applyDrunkGrimoireRole): array {
                $nextSeat = $seat;
                $isGrimoireRoleRevealed = (bool) ($nextSeat['grimoire_role_revealed'] ?? false);
                $nextSeat = $applyDrunkGrimoireRole($nextSeat);
                unset($nextSeat['reminder_tokens']);
                unset($nextSeat['grimoire_revealed']);
                unset($nextSeat['victory_presentation_dismissed']);
                $seatId = is_numeric($nextSeat['id'] ?? null) ? (int) $nextSeat['id'] : 0;
                $isTraveler = $isTravelerRoleId($nextSeat['role_id'] ?? null);
                $isRoleRevealed = (bool) ($nextSeat['is_role_revealed'] ?? $nextSeat['role_revealed'] ?? false);
                if ($seatId !== $viewerSeatId || (! $isRoleRevealed && ! $isTraveler && ! $isGrimoireRoleRevealed)) {
                    unset($nextSeat['role_alignment']);
                }
                if (($seatId !== $viewerSeatId || ! $isRoleRevealed) && ! $isTraveler && ! $isGrimoireRoleRevealed) {
                    $nextSeat['role_id'] = null;
                }

                return $nextSeat;
            },
            $tableState,
        ));
    }

    /**
     * Build seat token role map from table state.
     *
     * @param  array<int, array<string, mixed>>  $tableState
     * @return array<int, string>
     */
    private function seatTokenRolesFromTableState(array $tableState): array
    {
        $seatTokenRoles = [];

        foreach ($tableState as $seatPayload) {
            if (! is_array($seatPayload)) {
                continue;
            }

            $seatId = $this->extractSeatNumber($seatPayload['id'] ?? null);
            if ($seatId === null) {
                continue;
            }

            $roleId = trim((string) ($seatPayload['role_id'] ?? ''));
            if ($roleId === '') {
                continue;
            }

            $seatTokenRoles[$seatId] = $roleId;
        }

        if ($seatTokenRoles === []) {
            return [];
        }

        ksort($seatTokenRoles);
        return $seatTokenRoles;
    }

    /**
     * Normalize room chairs list from payload/storage preserving original order.
     *
     * @param  mixed  $value
     * @return array<int, int>
     */
    private function normalizeRoomSeatIdsPreserveOrder(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $value = $decoded;
            }
        }

        if (! is_array($value)) {
            return [];
        }

        $seenSeatIds = [];
        $orderedSeatIds = [];

        foreach ($value as $seatId) {
            $parsedSeatId = $this->extractSeatNumber($seatId);
            if ($parsedSeatId === null || isset($seenSeatIds[$parsedSeatId])) {
                continue;
            }

            $seenSeatIds[$parsedSeatId] = true;
            $orderedSeatIds[] = $parsedSeatId;
        }

        return $orderedSeatIds;
    }

    /**
     * Normalize persistent marked seats from storage (supports legacy single mark).
     *
     * @return array<int, int>
     */
    private function normalizeStoredMarkedSeatIds(mixed $markedSeatIdsValue, mixed $legacyMarkedSeatId = null): array
    {
        $normalizedSeatIds = $this->normalizeRoomSeatIds($markedSeatIdsValue);
        if ($normalizedSeatIds !== []) {
            return [$normalizedSeatIds[0]];
        }

        $legacySeatId = $this->extractSeatNumber($legacyMarkedSeatId);
        return $legacySeatId === null ? [] : [$legacySeatId];
    }

    /**
     * A dead Banshee with this reminder keeps its vote and contributes two votes.
     *
     * @param  array<string, mixed>  $seatPayload
     */
    private function isBansheeWithAbility(array $seatPayload): bool
    {
        if (strtolower(trim((string) ($seatPayload['role_id'] ?? $seatPayload['role'] ?? ''))) !== 'banshee') {
            return false;
        }

        foreach (is_array($seatPayload['reminder_tokens'] ?? null) ? $seatPayload['reminder_tokens'] : [] as $token) {
            if (! is_array($token)) {
                continue;
            }

            if (mb_strtolower(trim((string) ($token['label'] ?? ''))) === 'есть способность') {
                return true;
            }
        }

        return false;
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

        return array_values($merged);
    }

    /**
     * Build current visible seat ids for room (configured + occupied).
     *
     * @return array<int, int>
     */
    private function visibleRoomSeatIds(Room $room): array
    {
        return $this->mergeSeatIds(
            $room->table_seat_ids,
            $this->occupiedRoomSeatIds($room),
        );
    }

    /**
     * @param  mixed  $value
     * @return array<int, int>
     */
    private function extractDeadVoteUsedSeatIdsFromTableState(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $value = $decoded;
            }
        }

        if (! is_array($value)) {
            return [];
        }

        $usedSeatIds = [];
        foreach ($value as $seatPayload) {
            if (! is_array($seatPayload)) {
                continue;
            }

            $seatId = $this->extractSeatNumber($seatPayload['id'] ?? $seatPayload['seat_id'] ?? null);
            if ($seatId === null) {
                continue;
            }

            $isDead = (bool) ($seatPayload['is_dead'] ?? $seatPayload['dead'] ?? false);
            $isVoteUsed = (bool) ($seatPayload['is_vote_used'] ?? $seatPayload['vote_used'] ?? false);
            if ($isDead && $isVoteUsed) {
                $usedSeatIds[$seatId] = $seatId;
            }
        }

        if ($usedSeatIds === []) {
            return [];
        }

        ksort($usedSeatIds);
        return array_values($usedSeatIds);
    }

    /**
     * @param  mixed  $value
     * @return array<string, mixed>|null
     */
    private function normalizeStoredNominationState(mixed $value): ?array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $value = $decoded;
            }
        }

        if (! is_array($value)) {
            return null;
        }

        $nominatorSeatId = $this->extractSeatNumber($value['nominator_seat_id'] ?? null);
        $nomineeSeatId = $this->extractSeatNumber($value['nominee_seat_id'] ?? null);
        if ($nominatorSeatId === null || $nomineeSeatId === null) {
            return null;
        }

        $normalized = [
            'version' => 1,
            'nominator_seat_id' => $nominatorSeatId,
            'nominee_seat_id' => $nomineeSeatId,
            'marked_seat_ids' => $this->normalizeRoomSeatIds($value['marked_seat_ids'] ?? []),
            'dead_vote_used_seat_ids_snapshot' => $this->normalizeRoomSeatIds($value['dead_vote_used_seat_ids_snapshot'] ?? []),
            'microphone_stage' => in_array($value['microphone_stage'] ?? null, ['protection', 'general'], true)
                ? $value['microphone_stage']
                : 'nomination',
            'process' => null,
        ];

        $process = $value['process'] ?? null;
        if (! is_array($process)) {
            return $normalized;
        }

        $tokenFlipSeatIds = $this->normalizeRoomSeatIdsPreserveOrder($process['token_flip_seat_ids'] ?? []);
        $sweepSeatIds = $this->normalizeRoomSeatIdsPreserveOrder($process['sweep_seat_ids'] ?? []);
        $tokenFlipAnimationMs = is_numeric($process['token_flip_animation_ms'] ?? null)
            ? max(0, (int) $process['token_flip_animation_ms'])
            : self::NOMINATION_TOKEN_FLIP_ANIMATION_MS;
        $tokenFlipStaggerMs = is_numeric($process['token_flip_stagger_ms'] ?? null)
            ? max(0, (int) $process['token_flip_stagger_ms'])
            : self::NOMINATION_TOKEN_FLIP_STAGGER_MS;
        $sweepStepMs = is_numeric($process['sweep_step_ms'] ?? null)
            ? max(1, (int) $process['sweep_step_ms'])
            : self::NOMINATION_SWEEP_STEP_MS;
        $sweepTransitionMs = is_numeric($process['sweep_transition_ms'] ?? null)
            ? max(0, (int) $process['sweep_transition_ms'])
            : self::NOMINATION_SWEEP_TRANSITION_MS;
        $countdownSeconds = is_numeric($process['countdown_seconds'] ?? null)
            ? max(0, (int) $process['countdown_seconds'])
            : self::NOMINATION_COUNTDOWN_SECONDS;

        $startedAt = is_string($process['started_at'] ?? null) ? trim((string) $process['started_at']) : '';
        $sweepStartsAt = is_string($process['sweep_starts_at'] ?? null) ? trim((string) $process['sweep_starts_at']) : '';
        if ($startedAt === '' || $sweepStartsAt === '') {
            return $normalized;
        }

        $normalized['process'] = [
            'started_at' => $startedAt,
            'with_countdown' => (bool) ($process['with_countdown'] ?? false),
            'secret_ballot' => (bool) ($process['secret_ballot'] ?? false),
            'countdown_seconds' => $countdownSeconds,
            'token_flip_animation_ms' => $tokenFlipAnimationMs,
            'token_flip_stagger_ms' => $tokenFlipStaggerMs,
            'token_flip_seat_ids' => $tokenFlipSeatIds,
            'sweep_starts_at' => $sweepStartsAt,
            'sweep_step_ms' => $sweepStepMs,
            'sweep_transition_ms' => $sweepTransitionMs,
            'sweep_seat_ids' => $sweepSeatIds,
        ];

        return $normalized;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function serializeRoomNominationPayload(Room $room, ?User $viewer = null): ?array
    {
        $state = $room->nomination_state;
        if (($state['type'] ?? null) === 'lilmonsta') {
            if ($viewer === null || ($state['night_status'] ?? null) !== $room->status
                || ($viewer->table_seat !== 'storyteller' && !isset($this->lilMonstaVoters($room)[$viewer->id]))) {
                return null;
            }
        }
        if (in_array($state['type'] ?? null, self::TABLE_VOTE_TYPES, true)) {
            return [
                'type' => $state['type'],
                'round_id' => $state['round_id'],
                'revision' => $state['revision'],
                'target_seat_ids' => $state['target_seat_ids'],
                'votes' => (object) $state['votes'],
                'ends_at' => $state['ends_at'],
                'server_now' => $this->formatIso8601Milliseconds(now()),
                ...array_intersect_key($state, ['night_status' => true]),
            ];
        }

        $nominationState = $this->normalizeStoredNominationState($room->nomination_state);
        if ($nominationState === null) {
            return null;
        }

        $nominationState['server_now'] = $this->formatIso8601Milliseconds(now());

        return $nominationState;
    }

    /** @return list<int> */
    private function lilMonstaMinionSeatIds(Room $room): array
    {
        $rolesBySeat = $room->seat_token_roles;
        $minionCodes = Role::query()->where('team', 'minion')->whereIn('code', array_values($rolesBySeat))->pluck('code')->all();
        return array_keys(array_filter(
            $rolesBySeat,
            static fn (string $role): bool => in_array($role, $minionCodes, true),
        ));
    }

    /**
     * @param  list<int>|null  $minionSeatIds
     * @return array<int, int> User ids mapped to their current Minion seats.
     */
    private function lilMonstaVoters(Room $room, ?array $minionSeatIds = null): array
    {
        $minionSeatIds ??= $this->lilMonstaMinionSeatIds($room);
        $voters = [];
        foreach (User::query()->where('room_id', $room->id)->whereNotNull('table_seat')->get(['id', 'table_seat']) as $player) {
            $seatId = $this->extractSeatNumber($player->table_seat);
            if (in_array($seatId, $minionSeatIds, true)) {
                $voters[$player->id] = $seatId;
            }
        }

        return $voters;
    }

    private function seatHasLilMonstaReminder(Room $room, int $seatId): bool
    {
        $seat = collect($room->table_state)->firstWhere('id', $seatId);
        return collect($seat['reminder_tokens'] ?? [])->contains(static function (mixed $token): bool {
            if (! is_array($token) || Str::lower(trim((string) ($token['label'] ?? ''))) !== 'демон') {
                return false;
            }

            $ownerId = strtolower(trim((string) ($token['role_id'] ?? '')));
            return $ownerId === 'lilmonsta'
                || ($ownerId === '' && str_starts_with(strtolower((string) ($token['id'] ?? '')), 'lilmonsta:'));
        });
    }

    /**
     * @param  array<int, int>  $visibleSeatIds
     * @return array<int, int>
     */
    private function buildNominationSweepSeatIds(array $visibleSeatIds, int $nomineeSeatId): array
    {
        $normalizedVisibleSeatIds = $this->normalizeRoomSeatIdsPreserveOrder($visibleSeatIds);
        if ($normalizedVisibleSeatIds === []) {
            return [];
        }

        $startIndex = array_search($nomineeSeatId, $normalizedVisibleSeatIds, true);
        if (! is_int($startIndex)) {
            return $normalizedVisibleSeatIds;
        }

        $ordered = [];
        $seatCount = count($normalizedVisibleSeatIds);
        for ($offset = 0; $offset < $seatCount; $offset++) {
            $ordered[] = $normalizedVisibleSeatIds[($startIndex + $offset) % $seatCount];
        }

        return $ordered;
    }

    /**
     * @param  array<int, int>  $seatIds
     */
    private function computeNominationTokenFlipTotalDurationMs(array $seatIds): int
    {
        $count = count($this->normalizeRoomSeatIds($seatIds));
        if ($count <= 0) {
            return 0;
        }

        return self::NOMINATION_TOKEN_FLIP_ANIMATION_MS
            + (($count - 1) * self::NOMINATION_TOKEN_FLIP_STAGGER_MS)
            + 20;
    }

    /**
     * @param  array<string, mixed>  $nominationState
     */
    private function resolveCurrentNominationMarkSeatId(array $nominationState): ?int
    {
        return $this->extractSeatNumber($nominationState['nominee_seat_id'] ?? null);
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
            $room->table_seat_ids,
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
    private function serializeScriptPayload(?Script $script, bool $includeJson = false, ?ScriptVersion $version = null): ?array
    {
        if (! $script instanceof Script) {
            return null;
        }

        $source = $version ?? $script;
        $payload = [
            'id' => $script->id,
            'name' => $source->name,
            'image' => $source->image,
            'description' => $source->description,
            'color' => $source->color,
            'version_id' => $version?->id,
            'version' => $version?->version,
        ];

        if ($includeJson) {
            $payload['json'] = $version?->expandedJson() ?? $script->expandedJson();
        }

        if ($script->creator_id !== null && $script->relationLoaded('versions')) {
            $payload['versions'] = $script->versions->map(static fn (ScriptVersion $item): array => [
                'id' => (int) $item->id,
                'version' => (int) $item->version,
                'change_note' => $item->change_note,
                'created_at' => $item->created_at?->toIso8601String(),
            ])->values()->all();
        }

        return $payload;
    }

    private function roomHasGardenerFabled(Room $room): bool
    {
        $room->loadMissing('fabled:id,name,image');

        foreach ($room->fabled as $fabled) {
            if (! $fabled instanceof Fabled) {
                continue;
            }

            $normalizedName = Str::lower(trim((string) $fabled->name));
            $normalizedImage = Str::lower(trim((string) ($fabled->image ?? '')));

            if (
                $normalizedName === 'садовник'
                || $normalizedName === 'gardener'
                || str_contains($normalizedImage, '/gardener.')
                || str_ends_with($normalizedImage, 'gardener.webp')
            ) {
                return true;
            }
        }

        return false;
    }

    private function recordSetupOutsiderCount(Room $room): void
    {
        $seats = $room->table_state;
        if ($seats === [] || $room->setup_outsider_count !== null) {
            return;
        }

        $outsiders = Role::query()->where('team', 'outsider')->whereIn('code', array_values($room->seat_token_roles))
            ->pluck('code')->all();
        $seats[0]['setup_outsider_count'] = count(array_filter($seats, static function (array $seat) use ($outsiders): bool {
            return in_array($seat['role_id'], $outsiders, true)
                || collect($seat['reminder_tokens'])->contains(static fn (array $token): bool => (
                    ($token['role_id'] ?? null) === 'drunk' || Str::lower((string) $token['label']) === 'пьяница'
                ));
        }));
        $room->table_state = $seats;
    }

    private function roomHasDistributedRoles(Room $room): bool
    {
        $seatTokenRoles = $this->normalizeRoomSeatTokenRoles($room->seat_token_roles);
        if ($seatTokenRoles === []) {
            return false;
        }

        $visibleSeatIds = $this->visibleRoomSeatIds($room);
        if ($visibleSeatIds === []) {
            return false;
        }

        return count($seatTokenRoles) >= count($visibleSeatIds);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeFabledPayload(Fabled $fabled): array
    {
        return [
            'id' => (int) $fabled->id,
            'name' => trim((string) $fabled->name),
            'image' => is_string($fabled->image) && trim($fabled->image) !== '' ? trim($fabled->image) : null,
            'description' => trim((string) ($fabled->description ?? '')),
            'type' => trim((string) $fabled->type),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function serializeRoomFabledPayload(Room $room): array
    {
        $room->loadMissing('fabled');

        return $room->fabled
            ->map(fn (Fabled $fabled): array => $this->serializeFabledPayload($fabled))
            ->values()
            ->all();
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
            $remainingMilliseconds = max(0, (int) now()->diffInMilliseconds($endsAt, false));
            $remainingSeconds = max(0, (int) ceil($remainingMilliseconds / 1000));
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

    private function createNewGameUuid(): string
    {
        return (string) Str::uuid();
    }

    private function normalizeGameUuid(mixed $value): ?string
    {
        $gameUuid = trim((string) $value);
        return $gameUuid !== '' ? $gameUuid : null;
    }

    /**
     * Return seats that already received storyteller night info in current night.
     *
     * Visible only to the storyteller to avoid leaking hidden game data.
     *
     * @return array<int, int>
     */
    private function nightInfoSeatIdsForViewer(Room $room, User $viewer): array
    {
        if (trim((string) $viewer->table_seat) !== 'storyteller') {
            return [];
        }

        $roomStatus = strtolower(trim((string) $room->status));
        if (! str_starts_with($roomStatus, 'night:')) {
            return [];
        }

        $gameUuid = $this->normalizeGameUuid($room->game_uuid);
        if ($gameUuid === null) {
            return [];
        }

        return NightInfo::query()
            ->where('room_id', $room->id)
            ->where('game_uuid', $gameUuid)
            ->where('status', (string) $room->status)
            ->where(function ($query) use ($room): void {
                $query->where('messages->sender_is_storyteller', true)
                    ->orWhereIn('sender_id', $room->storytellers()->select('users.id')->getQuery());
            })
            ->whereNotNull('recipient_id')
            ->whereNotNull('seat_id')
            ->orderBy('seat_id')
            ->distinct()
            ->pluck('seat_id')
            ->map(fn (mixed $seatId): int => (int) $seatId)
            ->filter(fn (int $seatId): bool => $seatId >= 1 && $seatId <= 20)
            ->values()
            ->all();
    }

    /**
     * Return full night-info history for one seat in the current night.
     *
     * @return array<int, array<string, mixed>>
     */
    private function nightInfoConversationHistory(Room $room, string $gameUuid, string $status, int $seatId, User $viewer): array
    {
        return NightInfoResource::collection(
            NightInfo::query()
                ->with(['sender:id,name,avatar', 'recipient:id,name,avatar'])
                ->where('room_id', $room->id)
                ->where('game_uuid', $gameUuid)
                ->where('status', $status)
                ->where('seat_id', $seatId)
                ->when($viewer->table_seat !== 'storyteller', fn ($query) => $query
                    ->where(fn ($participants) => $participants
                        ->where('sender_id', $viewer->id)
                        ->orWhere('recipient_id', $viewer->id)))
                ->orderBy('id')
                ->get(),
        )->resolve();
    }

    /**
     * @param  array<int, mixed>  $messages
     * @return array<int, array<string, mixed>>
     */
    private function normalizeStoredNightInfoMessages(array $messages): array
    {
        $normalizedMessages = [];

        foreach ($messages as $message) {
            if (! is_array($message)) {
                continue;
            }

            $kind = trim((string) ($message['kind'] ?? ''));
            $label = trim((string) ($message['label'] ?? ''));
            if ($kind === '' || $label === '') {
                continue;
            }

            $normalizedMessages[] = [
                'id' => trim((string) ($message['id'] ?? '')) ?: null,
                'kind' => $kind,
                'label' => $label,
                'icon' => trim((string) ($message['icon'] ?? '')) ?: null,
                'imageSrc' => trim((string) ($message['imageSrc'] ?? '')) ?: null,
                'tone' => trim((string) ($message['tone'] ?? '')) ?: null,
                'lineBreak' => isset($message['lineBreak']) ? (bool) $message['lineBreak'] : null,
            ];
        }

        return $normalizedMessages;
    }

    /**
     * Capture the storyteller's current grimoire for a private night message.
     *
     * @return array{seats: array<int, array{seat_id: int, seat_number: int, role_id: string|null, reminder_tokens: array<int, array{id: string|null, label: string, role_id: string|null}>}>}
     */
    private function roomGrimoireSnapshot(Room $room): array
    {
        $seats = [];
        foreach ($room->table_state as $index => $seat) {
            if (! is_array($seat)) {
                continue;
            }

            $seatId = $this->extractSeatNumber($seat['id'] ?? null);
            if ($seatId === null) {
                continue;
            }

            $reminderTokens = [];
            foreach (($seat['reminder_tokens'] ?? []) as $token) {
                if (is_string($token)) {
                    $label = trim($token);
                    if ($label !== '') {
                        $reminderTokens[] = ['id' => null, 'label' => $label, 'role_id' => null];
                    }
                    continue;
                }

                if (! is_array($token)) {
                    continue;
                }

                $label = trim((string) ($token['label'] ?? ''));
                if ($label === '') {
                    continue;
                }

                $reminderTokens[] = [
                    'id' => trim((string) ($token['id'] ?? '')) ?: null,
                    'label' => $label,
                    'role_id' => trim((string) ($token['role_id'] ?? '')) ?: null,
                ];
            }

            $roleId = trim((string) ($seat['role_id'] ?? '')) ?: null;
            if ($roleId === null && $reminderTokens === []) {
                continue;
            }

            $seats[] = [
                'seat_id' => $seatId,
                'seat_number' => $index + 1,
                'role_id' => $roleId,
                'reminder_tokens' => $reminderTokens,
            ];
        }

        return ['seats' => $seats];
    }

    private function formatIso8601Milliseconds(\DateTimeInterface $value): string
    {
        return $value->format('Y-m-d\TH:i:s.vP');
    }

    private function parseIso8601Milliseconds(mixed $value): ?int
    {
        $raw = is_string($value) ? trim($value) : '';
        if ($raw === '') {
            return null;
        }

        try {
            $date = new \DateTimeImmutable($raw);
        } catch (\Throwable) {
            return null;
        }

        return ((int) $date->format('U') * 1000) + (int) $date->format('v');
    }

    private function resolveStorytellerForRoom(Room $room): ?User
    {
        return User::query()
            ->select(['id', 'name', 'avatar', 'room_id', 'table_seat'])
            ->where('room_id', $room->id)
            ->where('table_seat', 'storyteller')
            ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [(int) $room->creator_id])
            ->orderBy('id')
            ->first();
    }

    private function resetRaisedHandsForRoom(Room $room, bool $broadcastChanges = true): void
    {
        if ($room->id === null) {
            return;
        }

        $raisedUsers = User::query()
            ->select(['id', 'room_id', 'hand_raised'])
            ->where('room_id', $room->id)
            ->where('hand_raised', true)
            ->get();

        if ($raisedUsers->isEmpty()) {
            return;
        }

        User::query()
            ->whereKey($raisedUsers->pluck('id')->all())
            ->update(['hand_raised' => false]);

        if ($broadcastChanges) {
            foreach ($raisedUsers as $raisedUser) {
                $this->roomPresenceBroadcaster->broadcastHandRaisedUpdated($room, $raisedUser, false);
            }
        }
    }

    /**
     * Pause running timer when nomination is active and pause-on-nominations is enabled.
     *
     * @return array<string, mixed>|null
     */
    private function pauseRoomTimerForNomination(Room $room): ?array
    {
        if (! (bool) ($room->timer_pause_on_nominations ?? false)) {
            return null;
        }

        if ($room->timer_paused_at !== null) {
            return null;
        }

        $endsAt = $room->timer_ends_at;
        if ($endsAt === null) {
            return null;
        }

        $remainingMilliseconds = max(0, (int) now()->diffInMilliseconds($endsAt, false));
        if ($remainingMilliseconds <= 0) {
            return null;
        }
        $remainingSeconds = max(0, (int) ceil($remainingMilliseconds / 1000));

        $room->forceFill([
            'timer_paused_at' => now(),
            'timer_remaining_seconds' => $remainingSeconds,
            'timer_ends_at' => null,
        ])->save();

        return $this->serializeRoomTimerPayload($room->fresh() ?? $room);
    }

    /**
     * Resume paused timer when nomination is finished.
     *
     * @return array<string, mixed>|null
     */
    private function resumeRoomTimerAfterNomination(Room $room): ?array
    {
        if (! (bool) ($room->timer_pause_on_nominations ?? false)) {
            return null;
        }

        if ($room->timer_paused_at === null) {
            return null;
        }

        $remainingSeconds = is_numeric($room->timer_remaining_seconds ?? null)
            ? max(0, (int) $room->timer_remaining_seconds)
            : 0;

        $resumeAt = now();
        $room->forceFill([
            'timer_paused_at' => null,
            'timer_remaining_seconds' => null,
            'timer_ends_at' => (clone $resumeAt)->addSeconds($remainingSeconds),
        ])->save();

        return $this->serializeRoomTimerPayload($room->fresh() ?? $room);
    }
}










