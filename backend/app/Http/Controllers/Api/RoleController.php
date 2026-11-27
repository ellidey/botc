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
            ->get([
                'id',
                'code',
                'name',
                'team',
                'edition',
                'alignment',
                'description',
                'image',
            ]);

        return response()->json(['data' => $roles]);
    }
}
