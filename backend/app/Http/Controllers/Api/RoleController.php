<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Role;
use Illuminate\Http\JsonResponse;

class RoleController extends Controller
{
    public function index(): JsonResponse
    {
        $roles = Role::query()
            ->orderBy('edition')
            ->orderBy('team')
            ->orderBy('name')
            ->get()
            ->map(static fn (Role $role): array => [
                ...$role->only(['id', 'code', 'name', 'team', 'edition', 'alignment', 'description', 'image', 'image_good', 'image_evil']),
                'definition' => $role->toScriptJson(),
            ]);

        return response()->json(['data' => $roles]);
    }
}
