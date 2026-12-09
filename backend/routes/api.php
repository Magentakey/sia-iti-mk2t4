<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Support\ApiResponse;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health-check', fn () => ApiResponse::success([
        'status' => 'ok',
        'time' => now()->toIso8601String(),
    ]));

    // Pembatasan khusus login (5 gagal/menit per akun+IP) ada di AuthController.
    // throttle di sini hanya batas kasar per IP/pengguna.
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:100,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);

        Route::get('/audit-logs', [AuditLogController::class, 'index'])->middleware('permission:audit.read');
    });
});
