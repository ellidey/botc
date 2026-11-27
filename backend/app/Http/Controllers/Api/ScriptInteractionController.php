<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Script;
use App\Models\ScriptComment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScriptInteractionController extends Controller
{
    public function comments(Request $request, Script $script): JsonResponse
    {
        $this->ensureCommunityScript($script);

        $viewerId = (int) ($request->user()?->id ?? 0);
        $comments = $script->comments()
            ->with('user:id,name,avatar')
            ->latest('created_at')
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (ScriptComment $comment): array => $this->serializeComment($comment, $viewerId))
            ->values();

        return response()->json(['data' => $comments]);
    }

    public function storeComment(Request $request, Script $script): JsonResponse
    {
        $this->ensureCommunityScript($script);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);
        $body = trim($validated['body']);

        if ($body === '') {
            return response()->json(['message' => 'Комментарий не может быть пустым.'], 422);
        }

        $comment = $script->comments()->create([
            'user_id' => $request->user()->id,
            'body' => $body,
        ]);
        $comment->load('user:id,name,avatar');

        return response()->json([
            'data' => $this->serializeComment($comment, (int) $request->user()->id),
            'message' => 'Комментарий добавлен.',
        ], 201);
    }

    public function destroyComment(Request $request, Script $script, ScriptComment $comment): JsonResponse
    {
        $this->ensureCommunityScript($script);

        abort_unless((int) $comment->script_id === (int) $script->id, 404);
        abort_unless((int) $comment->user_id === (int) $request->user()->id, 403);

        $comment->delete();

        return response()->json(['message' => 'Комментарий удалён.']);
    }

    public function like(Request $request, Script $script): JsonResponse
    {
        $this->ensureCommunityScript($script);

        $request->user()->likedScripts()->syncWithoutDetaching([$script->id]);

        return response()->json([
            'data' => [
                'script_id' => (int) $script->id,
                'is_liked' => true,
                'likes_count' => $script->likes()->count(),
            ],
        ]);
    }

    public function unlike(Request $request, Script $script): JsonResponse
    {
        $this->ensureCommunityScript($script);

        $request->user()->likedScripts()->detach($script->id);

        return response()->json([
            'data' => [
                'script_id' => (int) $script->id,
                'is_liked' => false,
                'likes_count' => $script->likes()->count(),
            ],
        ]);
    }

    private function serializeComment(ScriptComment $comment, int $viewerId): array
    {
        return [
            'id' => (int) $comment->id,
            'body' => (string) $comment->body,
            'created_at' => $comment->created_at?->toIso8601String(),
            'can_delete' => $viewerId > 0 && (int) $comment->user_id === $viewerId,
            'user' => $comment->user ? [
                'id' => (int) $comment->user->id,
                'name' => (string) $comment->user->name,
                'avatar' => $comment->user->avatar,
            ] : null,
        ];
    }

    private function ensureCommunityScript(Script $script): void
    {
        abort_if($script->creator_id === null, 404);
    }
}
