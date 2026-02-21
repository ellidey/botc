<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\RoomController;
use Illuminate\Support\Facades\Route;

Route::get('/ping', function () {
    return response()->json([
        'status' => 'ok',
        'message' => 'Laravel API доступен',
        'timestamp' => now()->toIso8601String(),
    ]);
});

Route::prefix('auth')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::patch('/name', [AuthController::class, 'updateName']);
        Route::patch('/email', [AuthController::class, 'updateEmail']);
        Route::patch('/password', [AuthController::class, 'updatePassword']);
        Route::post('/avatar', [AuthController::class, 'updateAvatar']);
    });
});

Route::get('/rooms', [RoomController::class, 'index']);

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/rooms', [RoomController::class, 'store']);
    Route::get('/rooms/{identifier}', [RoomController::class, 'show']);
    Route::patch('/rooms/{identifier}/close', [RoomController::class, 'updateCloseAt']);
});
