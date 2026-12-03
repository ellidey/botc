<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Room, Script, ScriptVersion, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    private const TABLE_FIELDS = [
        'users' => ['email', 'site_role', 'table_seat', 'last_seen_at', 'banned_at'],
        'rooms' => ['type', 'status', 'creator_id', 'script_id'],
        'scripts' => ['creator_id', 'description'],
        'versions' => ['script_id', 'version', 'change_note'],
        'comments' => ['user_id', 'script_id'],
        'roles' => ['code', 'team', 'alignment', 'edition'],
        'travelers' => ['description'],
        'fabled' => ['type', 'description'],
        'messages' => ['room_id', 'sender_id', 'recipient_id'],
        'spectators' => ['room_id', 'sender_id'],
        'night' => ['room_id', 'sender_id', 'recipient_id', 'seat_id'],
    ];

    private const FILTERS = [
        'users' => ['site_role'], 'rooms' => ['type', 'status', 'creator_id', 'script_id'],
        'scripts' => ['creator_id'], 'versions' => ['script_id'], 'comments' => ['script_id', 'user_id'],
        'roles' => ['edition', 'alignment', 'team'], 'fabled' => ['type'],
        'messages' => ['room_id', 'sender_id', 'recipient_id'], 'spectators' => ['room_id', 'sender_id'],
        'night' => ['status', 'room_id', 'recipient_id'],
    ];

    private function resource(string $key): array
    {
        $resource = config('admin')[$key] ?? null;
        abort_unless($resource, 404);
        return $resource;
    }

    public function overview()
    {
        $resources = [];
        foreach (config('admin') as $key => [$model, $title, $label, $fields]) {
            $resources[$key] = compact('title', 'label', 'fields') + [
                'total' => $model::count(),
                'columns' => ['id', $label, ...self::TABLE_FIELDS[$key], 'created_at', 'updated_at'],
                'filters' => self::FILTERS[$key] ?? [],
            ];
        }

        $start = today()->subDays(29);
        $series = [];
        foreach ([
            'users' => ['users', 'created_at'], 'rooms' => ['rooms', 'created_at'],
            'scripts' => ['scripts', 'created_at'], 'games' => ['player_game_results', 'finished_at'],
        ] as $key => [$table, $date]) {
            $count = $key === 'games' ? 'count(distinct game_uuid)' : 'count(*)';
            $series[$key] = DB::table($table)->where($date, '>=', $start)
                ->selectRaw("date($date) as day, $count as total")->groupByRaw("date($date)")
                ->pluck('total', 'day');
        }

        $days = [];
        for ($day = $start->copy(); $day <= today(); $day->addDay()) {
            $point = ['day' => $day->toDateString()];
            foreach ($series as $key => $counts) {
                $point[$key] = (int) $counts->get($point['day'], 0);
            }
            $days[] = $point;
        }

        return [
            'resources' => $resources, 'days' => $days,
            'room_statuses' => Room::orderBy('status')->distinct()->pluck('status'),
            'active_users' => User::where('last_seen_at', '>=', now()->subDay())->count(),
            'at_table' => User::whereNotNull('room_id')->count(),
            'playing' => Room::where(function ($query) {
                $query->where('status', 'like', 'day:%')->orWhere('status', 'like', 'night:%');
            })->count(),
            'authors' => Script::whereNotNull('creator_id')->distinct()->count('creator_id'),
            'outcomes' => DB::table('player_game_results')->selectRaw('winner, count(distinct game_uuid) as total')
                ->groupBy('winner')->pluck('total', 'winner'),
            'likes' => DB::table('script_likes')->count(), 'favorites' => DB::table('script_favorites')->count(),
        ];
    }

    public function index(Request $request, string $resource)
    {
        [$model, , $label, $fields] = $this->resource($resource);
        $query = $model::query();
        $columns = ['id', $label, ...self::TABLE_FIELDS[$resource], 'created_at', 'updated_at'];
        $params = $request->validate([
            'search' => 'nullable|string|max:255',
            'sort' => ['sometimes', Rule::in($columns)],
            'direction' => 'sometimes|in:asc,desc',
            'size' => 'sometimes|integer|in:15,30,60',
            'from' => 'nullable|date_format:Y-m-d',
            'until' => 'nullable|date_format:Y-m-d',
            'filters' => 'nullable|array',
        ]);
        $search = trim($params['search'] ?? '');
        if ($search !== '') {
            $query->where(function ($match) use ($label, $columns, $search) {
                $match->whereLike($label, '%'.$search.'%');
                foreach (array_intersect($columns, ['email', 'code', 'description', 'change_note']) as $field) {
                    $match->orWhereLike($field, '%'.$search.'%');
                }
                if (ctype_digit($search)) $match->orWhere('id', $search);
            });
        }
        foreach ($params['filters'] ?? [] as $field => $value) {
            abort_unless(in_array($field, self::FILTERS[$resource] ?? [], true), 422);
            if ($value !== null && $value !== '') {
                abort_unless(is_scalar($value), 422);
                if (str_ends_with($field, '_id')) abort_unless(ctype_digit((string) $value), 422);
                $query->where($field, $value);
            }
        }
        if (!empty($params['from'])) $query->whereDate('created_at', '>=', $params['from']);
        if (!empty($params['until'])) $query->whereDate('created_at', '<=', $params['until']);
        $sort = $params['sort'] ?? 'id';
        if ($resource === 'scripts') {
            $query->with('creator:id,name');
        }
        $orderColumn = $resource === 'scripts' && $sort === 'creator_id'
            ? User::select('name')->whereColumn('users.id', 'scripts.creator_id')
            : $sort;
        $query->orderBy($orderColumn, $params['direction'] ?? 'desc');
        if ($sort !== 'id') $query->orderByDesc('id');
        return $query->paginate($params['size'] ?? 15, $columns);
    }

    public function access(Request $request, User $user)
    {
        return [
            'banned_at' => $user->banned_at,
            'current' => $request->user()->currentAccessToken()?->id,
            'sessions' => $user->tokens()->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->latest('id')->get(['id', 'created_at', 'last_used_at', 'expires_at']),
        ];
    }

    public function ban(Request $request, User $user)
    {
        $request->validate(['banned' => 'required|boolean']);
        abort_if($user->is($request->user()), 422, 'Нельзя заблокировать свой аккаунт.');
        DB::transaction(function () use ($user, $request) {
            $target = User::lockForUpdate()->findOrFail($user->id);
            $banned = $request->boolean('banned');
            $target->forceFill(['banned_at' => $banned ? now() : null])->save();
            if ($banned) $target->tokens()->delete();
        });
        return response()->noContent();
    }

    public function revokeSession(User $user, int $session)
    {
        $user->tokens()->whereKey($session)->delete();
        return response()->noContent();
    }

    public function show(string $resource, int $id)
    {
        [$model, , , $fields] = $this->resource($resource);
        return $model::findOrFail($id)->only(array_diff(array_keys($fields), ['password']));
    }

    public function save(Request $request, string $resource, ?int $id = null)
    {
        [$model, , , $rules] = $this->resource($resource);
        $uploads = [];
        if ($request->has('attributes_json')) {
            $request->validate(['attributes_json' => 'required|json']);
            $attributes = json_decode($request->input('attributes_json'), true);
            abort_unless(is_array($attributes), 422);
            $allowed = array_intersect(['avatar', 'image', 'image_good', 'image_evil', 'cover_image'], array_keys($rules));
            foreach ($request->file('artwork', []) as $field => $file) {
                abort_unless(in_array($field, $allowed, true), 422);
                $request->validate(["artwork.$field" => 'required|image|mimes:jpeg,png,webp,gif|max:8192']);
                $path = 'admin/images/'.$file->hashName();
                $attributes[$field] = '/storage/'.$path;
                $uploads[$path] = $file;
            }
            $request->merge($attributes);
        }
        try {
            return DB::transaction(function () use ($model, $rules, $request, $id, $uploads) {
                $record = $id ? $model::lockForUpdate()->findOrFail($id) : new $model();
                if ($id && isset($rules['password'])) $rules['password'] = 'sometimes|required|string|min:8|max:72';
                foreach (['email', 'code', 'identifier'] as $unique) {
                    if (isset($rules[$unique])) {
                        $rules[$unique] = [...explode('|', $rules[$unique]), Rule::unique($record->getTable())->ignore($record)];
                    }
                }
                $data = $request->validate($rules);
                if ($record instanceof User && $record->is($request->user())) {
                    abort_if($data['site_role'] !== 'admin', 422, 'Нельзя снять свою роль администратора.');
                }
                if ($record instanceof ScriptVersion) {
                    $script = Script::lockForUpdate()->findOrFail($data['script_id']);
                    abort_if($id && ($record->script_id != $script->id || Room::where('script_version_id', $id)->exists()),
                        422, 'Нельзя переместить версию или изменить версию, выбранную за столом.');
                    if (!$id) $record->version = 1 + (int) $script->versions()->max('version');
                }
                $record->forceFill($data)->save();
                if ($record instanceof Script) {
                    $record->versions()->create([
                        ...$record->only(['name', 'image', 'cover_image', 'description', 'color']),
                        'json' => $record->expandedJson(), 'version' => 1 + (int) $record->versions()->max('version'),
                    ]);
                }
                if ($record instanceof ScriptVersion && $record->version == $script->versions()->max('version')) {
                    $script->update($record->only(['name', 'image', 'cover_image', 'description', 'color', 'json']));
                }
                foreach ($uploads as $file) {
                    if (!$file->storePublicly('admin/images', 'public')) {
                        throw new \RuntimeException('Не удалось сохранить изображение.');
                    }
                }
                return ['id' => $record->id];
            });
        } catch (\Throwable $error) {
            if ($uploads) Storage::disk('public')->delete(array_keys($uploads));
            throw $error;
        }
    }

    public function destroy(Request $request, string $resource, int $id)
    {
        [$model] = $this->resource($resource);
        DB::transaction(function () use ($model, $request, $id) {
            $record = $model::lockForUpdate()->findOrFail($id);
            abort_if($record instanceof User && $record->is($request->user()), 422, 'Нельзя удалить свой аккаунт.');
            if ($record instanceof ScriptVersion) {
                $script = Script::lockForUpdate()->findOrFail($record->script_id);
                abort_if($record->version == $script->versions()->max('version') || Room::where('script_version_id', $id)->exists(),
                    422, 'Нельзя удалить текущую версию или версию, выбранную за столом.');
            }
            if ($record instanceof Script) {
                abort_if(Room::where('script_id', $id)->exists(), 422, 'Сценарий используется за столом.');
            }
            if ($record instanceof Room) {
                abort_if($record->users()->exists(), 422, 'За столом есть участники.');
            }
            $record->delete();
        });
        return response()->noContent();
    }
}
