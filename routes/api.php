<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CiIngestController;
use App\Http\Controllers\ComponentController;
use App\Http\Controllers\ComponentDocController;
use App\Http\Controllers\JiraBugController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\StatsController;
use App\Http\Controllers\TestCaseController;
use App\Http\Controllers\TestEnvironmentController;
use App\Http\Controllers\TestRunController;
use App\Http\Controllers\UserRoleController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/ci/runs/ingest', [CiIngestController::class, 'store']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    Route::post('/logout', [AuthController::class, 'logout']);

    // Read-only endpoints accessible to admin, member, and viewer
    Route::get('/stats', StatsController::class);
    Route::get('/components', [ComponentController::class, 'index']);
    Route::get('/components/{component}', [ComponentController::class, 'show']);
    Route::get('/components/{component}/docs', [ComponentDocController::class, 'index']);
    Route::get('/components/{component}/test-cases', [TestCaseController::class, 'index']);
    Route::get('/components/{component}/runs', [TestRunController::class, 'index']);
    Route::get('/reviews', [ReviewController::class, 'index']);
    Route::get('/runs', [TestRunController::class, 'globalIndex']);
    Route::get('/runs/{run}', [TestRunController::class, 'show']);
    Route::get('/runs/{run}/artifacts/{artifact}/url', [TestRunController::class, 'artifactUrl']);
    Route::get('/environments', [TestEnvironmentController::class, 'index']);

    // Mutating endpoints restricted to admin and member (viewer receives 403)
    Route::middleware('role:admin,member')->group(function () {
        Route::post('/components', [ComponentController::class, 'store']);
        Route::put('/components/{component}', [ComponentController::class, 'update']);
        Route::patch('/components/{component}', [ComponentController::class, 'update']);

        Route::post('/components/{component}/docs', [ComponentDocController::class, 'store'])->middleware('throttle:ai');
        Route::post('/components/{component}/docs/{doc}/regenerate', [ComponentDocController::class, 'regenerate'])->middleware('throttle:ai');

        Route::post('/components/{component}/test-cases', [TestCaseController::class, 'store']);
        Route::patch('/test-cases/{testCase}', [TestCaseController::class, 'update']);
        Route::delete('/test-cases/{testCase}', [TestCaseController::class, 'destroy']);

        Route::post('/proposals/{proposal}/approve', [ReviewController::class, 'approve']);
        Route::post('/proposals/{proposal}/reject', [ReviewController::class, 'reject']);
        Route::post('/git-syncs/{gitSync}/retry', [ReviewController::class, 'retryGitSync']);

        Route::post('/components/{component}/runs', [TestRunController::class, 'store'])->middleware('throttle:runs');
        Route::post('/runs', [TestRunController::class, 'store'])->middleware('throttle:runs');

        Route::post('/environments', [TestEnvironmentController::class, 'store']);
        Route::put('/environments/{environment}', [TestEnvironmentController::class, 'update']);
        Route::delete('/environments/{environment}', [TestEnvironmentController::class, 'destroy']);

        Route::post('/run-results/{result}/jira-bug', [JiraBugController::class, 'store'])->middleware('throttle:jira');
    });

    // Admin-only endpoints
    Route::middleware('role:admin')->group(function () {
        Route::delete('/components/{component}', [ComponentController::class, 'destroy']);
        Route::get('/users', [UserRoleController::class, 'index']);
        Route::patch('/users/{user}/role', [UserRoleController::class, 'update']);
    });
});
