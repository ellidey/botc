<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\RoomController;
use App\Http\Controllers\Api\RoomModerationController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\ScriptController;
use App\Http\Controllers\Api\ScriptInteractionController;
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

    Route::middleware(['auth:sanctum', 'sanctum.sliding'])->group(function (): void {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::patch('/name', [AuthController::class, 'updateName']);
        Route::patch('/email', [AuthController::class, 'updateEmail']);
        Route::patch('/password', [AuthController::class, 'updatePassword']);
        Route::post('/avatar', [AuthController::class, 'updateAvatar']);
    });
});

Route::get('/rooms', [RoomController::class, 'index']);
Route::get('/scripts', [ScriptController::class, 'index']);
Route::get('/scripts/{script}', [ScriptController::class, 'show']);
Route::get('/scripts/{script}/comments', [ScriptInteractionController::class, 'comments']);
Route::get('/players/{user}', [\App\Http\Controllers\Api\PlayerProfileController::class, 'show'])->whereNumber('user');
Route::get('/players/{user}/presence', [\App\Http\Controllers\Api\PlayerProfileController::class, 'presence'])->whereNumber('user');
Route::get('/roles', [RoleController::class, 'index']);
Route::get('/travelers', [RoomController::class, 'travelers']);
Route::get('/fabled', [RoomController::class, 'fabled']);

Route::middleware(['auth:sanctum', 'sanctum.sliding'])->group(function (): void {
    Route::get('/rooms/current', [RoomController::class, 'current']);
    Route::get('/me/profile', [\App\Http\Controllers\Api\PlayerProfileController::class, 'ownProfile']);
    Route::get('/me/profile/presence', [\App\Http\Controllers\Api\PlayerProfileController::class, 'ownPresence']);
    Route::put('/me/profile/privacy', [\App\Http\Controllers\Api\PlayerProfileController::class, 'savePrivacy']);
    Route::get('/me/profile-library', [\App\Http\Controllers\Api\PlayerProfileController::class, 'library']);
    Route::get('/me/favorite-scripts', [ScriptController::class, 'favorites']);
    Route::post('/rooms', [RoomController::class, 'store']);
    Route::post('/scripts', [ScriptController::class, 'store']);
    Route::put('/scripts/{script}/favorite', [ScriptController::class, 'addFavorite']);
    Route::delete('/scripts/{script}/favorite', [ScriptController::class, 'removeFavorite']);
    Route::put('/scripts/{script}/like', [ScriptInteractionController::class, 'like']);
    Route::delete('/scripts/{script}/like', [ScriptInteractionController::class, 'unlike']);
    Route::post('/scripts/{script}/comments', [ScriptInteractionController::class, 'storeComment']);
    Route::delete('/scripts/{script}/comments/{comment}', [ScriptInteractionController::class, 'destroyComment']);
    Route::put('/scripts/{script}', [ScriptController::class, 'update']);
    Route::delete('/scripts/{script}', [ScriptController::class, 'destroy']);
    Route::get('/rooms/{identifier}', [RoomController::class, 'show']);
    Route::get('/rooms/{identifier}/calls/private', [\App\Http\Controllers\Api\TableMediaController::class, 'privateCalls']);
    Route::post('/rooms/{identifier}/calls/{recipient}', [\App\Http\Controllers\Api\TableMediaController::class, 'invite'])->whereNumber('recipient')->middleware('throttle:12,1');
    Route::post('/rooms/{identifier}/calls/{channel}/answer', [\App\Http\Controllers\Api\TableMediaController::class, 'answer'])->middleware('throttle:30,1');
    Route::post('/rooms/{identifier}/media', \App\Http\Controllers\Api\TableMediaController::class)->middleware('throttle:90,1');
    Route::get('/rooms/{identifier}/presence', [RoomController::class, 'presence']);
    Route::match(['put', 'delete'], '/rooms/{identifier}/table-session', [RoomController::class, 'tableSession']);
    Route::post('/rooms/{identifier}/join', [RoomController::class, 'join']);
    Route::get('/rooms/{identifier}/grimoire-access', [\App\Http\Controllers\Api\GrimoireAccessController::class, 'show']);
    Route::post('/rooms/{identifier}/grimoire-access', [\App\Http\Controllers\Api\GrimoireAccessController::class, 'update']);
    Route::get('/rooms/{identifier}/moderation', [RoomModerationController::class, 'show']);
    Route::post('/rooms/{identifier}/members/{userId}/moderation', [RoomModerationController::class, 'act'])->whereNumber('userId');
    Route::patch('/rooms/{identifier}/storyteller-invitations/{invitationId}', [RoomModerationController::class, 'answer'])->whereNumber('invitationId');
    Route::patch('/rooms/{identifier}/storyteller-state', [RoomModerationController::class, 'updateState']);
    Route::get('/me/table-bans', [RoomModerationController::class, 'bans']);
    Route::delete('/me/table-bans/{userId}', [RoomModerationController::class, 'unban'])->whereNumber('userId');
    Route::get('/rooms/{identifier}/messages/spectators', [RoomController::class, 'spectatorMessages']);
    Route::post('/rooms/{identifier}/messages/spectators', [RoomController::class, 'sendSpectatorMessage']);
    Route::post('/rooms/{identifier}/messages/common', [RoomController::class, 'sendCommonMessage']);
    Route::post('/rooms/{identifier}/messages/storyteller', [RoomController::class, 'sendStorytellerMessage']);
    Route::post('/rooms/{identifier}/messages/private', [RoomController::class, 'sendPrivateMessage']);
    Route::post('/rooms/{identifier}/voice/return-to-table', [RoomController::class, 'returnVoiceParticipantsToTable']);
    Route::post('/rooms/{identifier}/night-info', [RoomController::class, 'storeNightInfo']);
    Route::get('/rooms/{identifier}/night-info/{seatId}', [RoomController::class, 'nightInfoHistory']);
    Route::patch('/rooms/{identifier}/chairs', [RoomController::class, 'updateSeatsConfig']);
    Route::patch('/rooms/{identifier}/chairs/swap', [RoomController::class, 'swapSeatPlayers']);
    Route::patch('/rooms/{identifier}/seat-token-roles', [RoomController::class, 'updateSeatTokenRoles']);
    Route::patch('/rooms/{identifier}/reminder-tokens', [RoomController::class, 'updateSeatReminderTokens']);
    Route::patch('/rooms/{identifier}/script', [RoomController::class, 'updateScript']);
    Route::patch('/rooms/{identifier}/fabled', [RoomController::class, 'updateFabled']);
    Route::patch('/rooms/{identifier}/status', [RoomController::class, 'updateStatus']);
    Route::post('/rooms/{identifier}/first-night', [RoomController::class, 'startFirstNight']);
    Route::patch('/rooms/{identifier}/timer', [RoomController::class, 'updateTimer']);
    Route::delete('/rooms/{identifier}/timer', [RoomController::class, 'clearTimer']);
    Route::patch('/rooms/{identifier}/nomination', [RoomController::class, 'updateNomination']);
    Route::patch('/rooms/{identifier}/nomination/microphone-stage', [RoomController::class, 'updateNominationMicrophoneStage']);
    Route::patch('/rooms/{identifier}/{type}-vote', [RoomController::class, 'updateTableVote'])
        ->where('type', 'boomdandy|fiddler|lilmonsta');
    Route::post('/rooms/{identifier}/nomination/start', [RoomController::class, 'startNominationProcess']);
    Route::post('/rooms/{identifier}/nomination/mark', [RoomController::class, 'toggleNominationMark']);
    Route::patch('/rooms/{identifier}/mark-seat', [RoomController::class, 'toggleMarkedSeat']);
    Route::patch('/rooms/{identifier}/dead-seat', [RoomController::class, 'toggleDeadSeat']);
    Route::patch('/rooms/{identifier}/dead-vote', [RoomController::class, 'useDeadVote']);
    Route::patch('/rooms/{identifier}/dead-vote/toggle', [RoomController::class, 'toggleDeadVote']);
    Route::post('/rooms/{identifier}/grimoire/clear', [RoomController::class, 'clearGrimoire']);
    Route::delete('/rooms/{identifier}/nomination', [RoomController::class, 'clearNomination']);
    Route::patch('/rooms/{identifier}/hand', [RoomController::class, 'updateHandRaised']);
    Route::patch('/rooms/{identifier}/seat', [RoomController::class, 'updateSeat']);
    Route::post('/rooms/{identifier}/seat/release', [RoomController::class, 'releaseSeatForUser']);
    Route::post('/rooms/{identifier}/seat/leave', [RoomController::class, 'leaveSeat']);
    Route::post('/rooms/{identifier}/leave', [RoomController::class, 'leave']);
    Route::patch('/rooms/{identifier}/close', [RoomController::class, 'updateCloseAt']);
});

Route::prefix('admin')->middleware(['auth:sanctum', 'sanctum.sliding', 'can:administer-project'])->group(function (): void {
    Route::get('/users/{user}/access', [AdminController::class, 'access']);
    Route::put('/users/{user}/ban', [AdminController::class, 'ban']);
    Route::delete('/users/{user}/sessions/{session}', [AdminController::class, 'revokeSession'])->whereNumber('session');
    Route::get('/overview', [AdminController::class, 'overview']);
    Route::get('/resources/{resource}', [AdminController::class, 'index']);
    Route::post('/resources/{resource}', [AdminController::class, 'save']);
    Route::get('/resources/{resource}/{id}', [AdminController::class, 'show'])->whereNumber('id');
    Route::put('/resources/{resource}/{id}', [AdminController::class, 'save'])->whereNumber('id');
    Route::delete('/resources/{resource}/{id}', [AdminController::class, 'destroy'])->whereNumber('id');
});
