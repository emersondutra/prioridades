<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AlertController;
use App\Http\Controllers\Api\AuditController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ConcessionaireController;
use App\Http\Controllers\Api\DirectorateController;
use App\Http\Controllers\Api\MeetingController;
use App\Http\Controllers\Api\PriorityController;
use App\Http\Controllers\Api\ProcessSearchController;
use App\Http\Controllers\Api\StatusController;
use App\Http\Controllers\Api\TeamController;
use App\Http\Middleware\EnsureTeamMembership;

Route::get('/health', fn () => response()->json(['status' => 'ok']));

Route::prefix('auth')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::put('/password', [AuthController::class, 'changePassword']);
    });
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/teams', [TeamController::class, 'index']);

    Route::middleware(EnsureTeamMembership::class)->group(function (): void {
        Route::post('/teams/{teamId}/members', [TeamController::class, 'addMember']);
        Route::get('/processes/search', ProcessSearchController::class)->middleware('throttle:30,1');
        Route::apiResource('priorities', PriorityController::class);
        Route::apiResource('concessionaires', ConcessionaireController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::apiResource('directorates', DirectorateController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::apiResource('meetings', MeetingController::class);
        Route::apiResource('statuses', StatusController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::get('/alerts/preferences', [AlertController::class, 'preferences']);
        Route::put('/alerts/preferences', [AlertController::class, 'updatePreferences']);
        Route::get('/alerts', [AlertController::class, 'unread']);
        Route::patch('/alerts/{alert}/read', [AlertController::class, 'markRead']);
        Route::get('/audit', [AuditController::class, 'index']);
    });
});
