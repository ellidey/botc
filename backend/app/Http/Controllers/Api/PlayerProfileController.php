<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlayerProfileController extends Controller
{
    private const SECTIONS = ['online', 'last_seen_at', 'game', 'created_at', 'scripts', 'games', 'stats'];

    private function visibility(User $user): array
    {
        return array_replace(array_fill_keys(self::SECTIONS, true), $user->profile_privacy ?? []);
    }

    public function savePrivacy(Request $request): JsonResponse
    {
        $rules = array_fill_keys(self::SECTIONS, ['required', 'boolean']);
        $settings = $request->validate($rules);
        $request->user()->forceFill(['profile_privacy' => $settings])->save();

        return response()->json(['data' => $settings]);
    }

    public function ownProfile(Request $request): JsonResponse
    {
        return $this->profile($request->user(), true);
    }

    public function ownPresence(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->presenceData($request->user(), true)])->header('Cache-Control', 'no-store');
    }

    public function library(Request $request): JsonResponse
    {
        $user = $request->user();
        $favorites = $user->favoriteScripts()->orderByPivot('created_at', 'desc')->get(['scripts.id', 'scripts.name', 'scripts.cover_image']);
        $events = collect();
        foreach ([
            [$user->createdScripts(), 'Опубликован сценарий', 'created_at'],
            [$user->favoriteScripts(), 'Добавлен в избранное', 'script_favorites.created_at'],
            [$user->likedScripts(), 'Поставлен лайк', 'script_likes.created_at'],
        ] as [$query, $action, $date]) {
            foreach ($query->latest($date)->limit(50)->get(['scripts.id', 'scripts.name', "$date as event_date"]) as $script) {
                $events->push(['action' => $action, 'name' => $script->name, 'date' => $script->event_date, 'script_id' => $script->id]);
            }
        }
        foreach (DB::table('player_game_results')->where('user_id', $user->id)->latest('finished_at')->limit(50)->get() as $game) {
            $events->push(['action' => $game->hosted ? 'Проведена партия' : 'Завершена партия', 'name' => $game->script_name, 'date' => $game->finished_at]);
        }

        return response()->json(['data' => [
            'favorites' => $favorites->map->only(['id', 'name', 'cover_image']),
            'activity' => $events->sortByDesc('date')->take(50)->values(),
        ]]);
    }

    private function presenceData(User $user, bool $owner = false): array
    {
        $online = $user->tokens()
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->whereRaw('COALESCE(last_used_at, created_at) >= ?', [now()->subMinutes(3)])
            ->exists();

        $room = $user->room()->whereNull('closed_at')->first();
        $game = null;
        if ($room) {
            $public = $room->type === Room::TYPE_PUBLIC;
            $game = [
                'identifier' => $public || $owner ? $room->identifier : null,
                'name' => $public || $owner ? $room->identifier : 'Закрытый стол',
                'script' => $public || $owner ? ($room->scriptVersion?->name ?? $room->script?->name) : null,
            ];
        }

        $data = ['online' => $online, 'last_seen_at' => $user->last_seen_at?->toIso8601String(), 'game' => $game];
        return $owner ? $data : array_intersect_key($data, array_filter($this->visibility($user)));
    }

    public function presence(User $user): JsonResponse
    {
        return response()->json(['data' => $this->presenceData($user)])->header('Cache-Control', 'no-store');
    }

    public function show(User $user): JsonResponse
    {
        return $this->profile($user, false);
    }

    private function recentGames(User $user, bool $owner): array
    {
        $games = DB::table('player_game_results')->where('user_id', $user->id)
            ->orderByDesc('finished_at')->orderByDesc('id')->limit(5)
            ->get(['game_uuid', 'finished_at', 'script_name', 'winner']);

        if ($games->isEmpty()) {
            return [];
        }

        $members = DB::table('player_game_results as result')
            ->join('users', 'users.id', '=', 'result.user_id')
            ->whereIn('result.game_uuid', $games->pluck('game_uuid'))
            ->where(function ($query) use ($owner, $user) {
                $query->whereRaw("COALESCE(users.profile_privacy->>'games', 'true') = 'true'");
                if ($owner) {
                    $query->orWhere('users.id', $user->id);
                }
            })
            ->orderBy('users.name')->get(['result.game_uuid', 'result.hosted', 'users.id', 'users.name'])
            ->groupBy('game_uuid');

        return $games->map(function ($game) use ($members) {
            $roster = $members->get($game->game_uuid, collect());
            return [
                'id' => $game->game_uuid,
                'finished_at' => $game->finished_at,
                'script' => $game->script_name,
                'winner' => $game->winner,
                'hosts' => $roster->where('hosted', true)->pluck('name'),
                'players' => $roster->where('hosted', false)->map(fn ($player) => ['id' => $player->id, 'name' => $player->name])->values(),
            ];
        })->all();
    }

    private function profile(User $user, bool $owner): JsonResponse
    {
        $scripts = $user->createdScripts()
            ->select(['id', 'name', 'cover_image'])
            ->withCount(['likes', 'comments', 'favoritedBy'])
            ->latest('id')
            ->get();

        $games = DB::table('player_game_results')->where('user_id', $user->id);
        $hourly = (clone $games)->selectRaw("to_char(finished_at, 'YYYY-MM-DD HH24:00') as hour,
            count(*) filter (where not hosted) as played,
            count(*) filter (where hosted) as hosted,
            count(*) filter (where won and not hosted) as wins,
            count(*) filter (where won and winner = 'good' and not hosted) as good,
            count(*) filter (where won and winner = 'evil' and not hosted) as evil,
            count(*) filter (where not hosted and won = (winner = 'good')) as played_good,
            count(*) filter (where not hosted and won = (winner = 'evil')) as played_evil,
            count(*) filter (where hosted and winner = 'good') as host_good,
            count(*) filter (where hosted and winner = 'evil') as host_evil")
            ->groupBy('hour')->orderBy('hour')->get();
        $games->where('hosted', false);
        $ranking = static fn (string $field) => (clone $games)->whereNotNull($field)
            ->selectRaw("$field as label, count(*) as total")->groupBy($field)
            ->orderByDesc('total')->orderBy($field)->limit(3)->get();

        $packs = (clone $games)->leftJoin('scripts', 'scripts.id', '=', 'player_game_results.script_id')
            ->whereNotNull('script_name')
            ->selectRaw('script_id as id, coalesce(scripts.name, script_name) as label, count(*) as total')
            ->groupBy('script_id')->groupByRaw('coalesce(scripts.name, script_name)')
            ->orderByDesc('total')->orderBy('label')->orderBy('script_id')->limit(3)->get();

        $roles = $ranking('role_name');
        $images = DB::table('roles')->whereIn('name', $roles->pluck('label'))->pluck('image', 'name');
        $travelers = DB::table('travelers')->whereIn('name', $roles->pluck('label'))->pluck('image', 'name');
        foreach ($roles as $role) {
            $role->image = $images->get($role->label) ?? $travelers->get($role->label);
        }

        $data = [
            'id' => $user->id,
            'name' => $user->name,
            'avatar' => $user->avatar,
            'presence' => $this->presenceData($user, $owner),
            'created_at' => $user->created_at,
            'scripts' => $scripts,
            'games' => [
                'recent' => ($owner || $this->visibility($user)['games']) ? $this->recentGames($user, $owner) : [],
                'played' => (clone $games)->count(),
                'hourly' => $hourly,
                'wins' => (clone $games)->where('won', true)->count(),
                'roles' => $roles,
                'packs' => $packs,
            ],
            'stats' => [
                'scripts' => $scripts->count(),
                'likes' => $scripts->sum('likes_count'),
                'favorites' => $scripts->sum('favorited_by_count'),
                'comments' => $scripts->sum('comments_count'),
            ],
        ];
        $visibility = $this->visibility($user);
        if ($owner) {
            $data['privacy'] = $visibility;
        } else {
            $data = array_diff_key($data, array_filter($visibility, fn ($visible) => ! $visible));
        }

        return response()->json(['data' => $data])->header('Cache-Control', 'no-store');
    }
}
