<?php

use Illuminate\Support\Facades\Route;

Route::get('/ping', function () {
    return response()->json([
        'status' => 'ok',
        'message' => 'Laravel API доступен',
        'timestamp' => now()->toIso8601String(),
    ]);
});
