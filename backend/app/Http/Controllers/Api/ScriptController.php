<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Script\StoreScriptRequest;
use App\Models\Fabled;
use App\Models\Role;
use App\Models\Script;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ScriptController extends Controller
{
    public function favorites(Request $request): JsonResponse
    {
        $scriptIds = $request->user()
            ->favoriteScripts()
            ->whereNotNull('scripts.creator_id')
            ->pluck('scripts.id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values();

        return response()->json(['data' => ['script_ids' => $scriptIds]]);
    }

    public function addFavorite(Request $request, Script $script): JsonResponse
    {
        abort_if($script->creator_id === null, 422, 'Стандартные наборы нельзя добавлять в избранное.');

        $request->user()->favoriteScripts()->syncWithoutDetaching([$script->id]);

        return response()->json(['data' => ['script_id' => (int) $script->id, 'is_favorite' => true]]);
    }

    public function removeFavorite(Request $request, Script $script): JsonResponse
    {
        abort_if($script->creator_id === null, 422, 'Стандартные наборы нельзя добавлять в избранное.');

        $request->user()->favoriteScripts()->detach($script->id);

        return response()->json(['data' => ['script_id' => (int) $script->id, 'is_favorite' => false]]);
    }

    public function index(): JsonResponse
    {
        $officialRoleIds = $this->officialRoleIds();
        $scripts = Script::query()
            ->with('creator:id,name,avatar')
            ->withCount(['likes', 'comments', 'favoritedBy as favorites_count'])
            ->latest('created_at')
            ->latest('id')
            ->get()
            ->map(fn (Script $script): array => $this->serializeScript($script, officialRoleIds: $officialRoleIds))
            ->values();

        return response()->json(['data' => $scripts]);
    }

    public function show(Request $request, Script $script): JsonResponse
    {
        $script->load('creator:id,name,avatar');
        $script->loadCount(['likes', 'comments', 'favoritedBy as favorites_count']);
        $version = null;
        if ($request->filled('version_id')) {
            $version = $script->versions()->whereKey((int) $request->query('version_id'))->firstOrFail();
        } elseif ($script->creator_id !== null) {
            $version = $script->versions()->first();
        }

        return response()->json([
            'data' => $this->serializeScript(
                $script,
                includeJson: true,
                officialRoleIds: $this->officialRoleIds(),
                viewerId: $request->user() ? (int) $request->user()->id : null,
                version: $version,
            ),
        ]);
    }

    public function store(StoreScriptRequest $request): JsonResponse
    {
        $data = $request->validated();
        $scriptJson = $data['json'];
        $metadata = $scriptJson[0] ?? [];
        $image = trim((string) ($metadata['image'] ?? ''));
        $image = filter_var($image, FILTER_VALIDATE_URL) ? $image : null;
        $coverPath = $request->file('cover_image')?->storePublicly('scripts/covers', 'public');
        $coverImage = $coverPath ? '/storage/'.$coverPath : null;
        $color = trim((string) ($metadata['color'] ?? ''));
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1 ? $color : null;

        $metadata['name'] = $data['name'];
        $metadata['author'] = $request->user()->name;
        $scriptJson[0] = $metadata;

        $script = Script::query()->create([
            'name' => $data['name'],
            'creator_id' => $request->user()->id,
            'description' => $data['description'] ?? null,
            'image' => $image,
            'cover_image' => $coverImage,
            'color' => $color,
            'json' => $scriptJson,
        ]);

        $script->versions()->create([
            'version' => 1,
            'change_note' => null,
            'name' => $script->name,
            'image' => $script->image,
            'cover_image' => $script->cover_image,
            'description' => $script->description,
            'color' => $script->color,
            'json' => $script->expandedJson(),
        ]);
        $script->load('creator:id,name,avatar');

        return response()->json([
            'data' => $this->serializeScript(
                $script,
                includeJson: true,
                officialRoleIds: $this->officialRoleIds(),
            ),
            'message' => 'Сценарий опубликован.',
        ], 201);
    }

    public function update(StoreScriptRequest $request, Script $script): JsonResponse
    {
        abort_unless($script->creator_id !== null && (int) $script->creator_id === (int) $request->user()->id, 403);

        $data = $request->validated();
        $scriptJson = $data['json'];
        $metadata = $scriptJson[0] ?? [];
        $image = trim((string) ($metadata['image'] ?? ''));
        $image = filter_var($image, FILTER_VALIDATE_URL) ? $image : null;
        $color = trim((string) ($metadata['color'] ?? ''));
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1 ? $color : null;

        $metadata['name'] = $data['name'];
        $metadata['author'] = $request->user()->name;
        $scriptJson[0] = $metadata;

        $coverImage = $script->cover_image;
        if ($request->hasFile('cover_image')) {
            $coverPath = $request->file('cover_image')->storePublicly('scripts/covers', 'public');
            if ($coverPath) {
                $coverImage = '/storage/'.$coverPath;
            }
        } elseif ($request->boolean('remove_cover')) {
            $coverImage = null;
        }

        $script->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'image' => $image,
            'cover_image' => $coverImage,
            'color' => $color,
            'json' => $scriptJson,
        ]);
        $nextVersion = ((int) $script->versions()->max('version')) + 1;
        $script->versions()->create([
            'version' => $nextVersion,
            'change_note' => trim((string) $data['change_note']),
            'name' => $script->name,
            'image' => $script->image,
            'cover_image' => $script->cover_image,
            'description' => $script->description,
            'color' => $script->color,
            'json' => $script->expandedJson(),
        ]);
        $script->load('creator:id,name,avatar');

        return response()->json([
            'data' => $this->serializeScript(
                $script,
                includeJson: true,
                officialRoleIds: $this->officialRoleIds(),
            ),
            'message' => 'Сценарий обновлён.',
        ]);
    }

    public function destroy(\Illuminate\Http\Request $request, Script $script): JsonResponse
    {
        abort_unless($script->creator_id !== null && (int) $script->creator_id === (int) $request->user()->id, 403);

        $this->deleteStoredCover($script->cover_image);
        $script->delete();

        return response()->json(['message' => 'Сценарий удалён.']);
    }

    private function deleteStoredCover(?string $coverImage): void
    {
        $prefix = '/storage/';
        if (is_string($coverImage) && str_starts_with($coverImage, $prefix)) {
            Storage::disk('public')->delete(substr($coverImage, strlen($prefix)));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeScript(
        Script $script,
        bool $includeJson = false,
        array $officialRoleIds = [],
        ?int $viewerId = null,
        ?\App\Models\ScriptVersion $version = null,
    ): array
    {
        $scriptSource = $version ?? $script;
        $scriptJson = $version?->expandedJson() ?? $script->expandedJson();
        $versions = $script->creator_id !== null
            ? $script->versions()->get(['id', 'version', 'change_note', 'created_at'])
            : collect();
        $latestVersion = $versions->first();
        $roles = array_values(array_filter(
            $scriptJson,
            static fn (mixed $role): bool => is_array($role) && isset($role['team']),
        ));
        $teamCounts = [];
        $customRolesCount = 0;

        foreach ($roles as $role) {
            $team = strtolower(trim((string) $role['team']));
            $teamCounts[$team] = ($teamCounts[$team] ?? 0) + 1;

            $roleId = (string) ($role['id'] ?? '');
            if ($roleId !== '' && ! isset($officialRoleIds[$roleId])) {
                $customRolesCount++;
            }
        }

        $stored = $script->json ?? [];
        $editorMode = $stored[0]['editor_mode'] ?? null;
        if (! in_array($editorMode, ['standard', 'advanced'], true)) {
            $editorMode = 'standard';
            foreach ($stored as $entry) {
                if (is_array($entry) && isset($entry['team']) &&
                    (! empty($entry['homebrew']) || ! isset($officialRoleIds[$entry['id'] ?? '']))) {
                    $editorMode = 'advanced';
                    break;
                }
            }
        }

        $payload = [
            'id' => (int) $script->id,
            'name' => (string) $scriptSource->name,
            'description' => (string) ($scriptSource->description ?? ''),
            'image' => $scriptSource->image,
            'cover_image' => $scriptSource->cover_image,
            'color' => $scriptSource->color,
            'version_id' => $version?->id ?? $latestVersion?->id,
            'version' => $version?->version ?? $latestVersion?->version,
            'change_note' => $version?->change_note ?? $latestVersion?->change_note,
            'is_community' => $script->creator_id !== null,
            'creator' => $script->creator ? [
                'id' => (int) $script->creator->id,
                'name' => (string) $script->creator->name,
                'avatar' => $script->creator->avatar,
            ] : null,
            'roles_count' => count($roles),
            'editor_mode' => $editorMode,
            'custom_roles_count' => $customRolesCount,
            'team_counts' => $teamCounts,
            'created_at' => $script->created_at?->toIso8601String(),
            'likes_count' => (int) ($script->likes_count ?? $script->likes()->count()),
            'comments_count' => (int) ($script->comments_count ?? $script->comments()->count()),
            'favorites_count' => (int) ($script->favorites_count ?? $script->favoritedBy()->count()),
            'is_liked' => $viewerId !== null && $script->likes()->where('user_id', $viewerId)->exists(),
        ];

        if ($script->creator_id !== null) {
            $payload['versions'] = $versions
                ->map(static fn ($version): array => [
                    'id' => (int) $version->id,
                    'version' => (int) $version->version,
                    'change_note' => $version->change_note,
                    'created_at' => $version->created_at?->toIso8601String(),
                ])
                ->values()
                ->all();
        }

        if ($includeJson) {
            $payload['json'] = $scriptJson;
        }

        return $payload;
    }

    /**
     * @return array<string, int>
     */
    private function officialRoleIds(): array
    {
        $scriptRoleIds = Script::query()
            ->whereNull('creator_id')
            ->get(['json'])
            ->flatMap(static function (Script $script): array {
                $roles = $script->expandedJson();

                return array_values(array_filter(array_map(
                    static fn (mixed $role): string => is_array($role) ? (string) ($role['id'] ?? '') : '',
                    $roles,
                )));
            });

        $officialFabledIds = Fabled::query()
            ->pluck('image')
            ->map(static function (?string $image): string {
                $path = parse_url((string) $image, PHP_URL_PATH) ?: (string) $image;
                return pathinfo($path, PATHINFO_FILENAME);
            })
            ->push('bootlegger');

        return $scriptRoleIds
            ->merge(Role::query()->pluck('code'))
            ->merge($officialFabledIds)
            ->unique()
            ->flip()
            ->all();
    }
}
