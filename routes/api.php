<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ComponentController;
use App\Http\Controllers\StatsController;
use App\Http\Controllers\TestCaseController;
use App\Http\Controllers\TestRunController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/stats', StatsController::class);

    Route::apiResource('components', ComponentController::class);

    Route::get('/components/{component}/test-cases', [TestCaseController::class, 'index']);
    Route::post('/components/{component}/test-cases', [TestCaseController::class, 'store']);
    Route::patch('/test-cases/{testCase}', [TestCaseController::class, 'update']);
    Route::delete('/test-cases/{testCase}', [TestCaseController::class, 'destroy']);

    Route::get('/components/{component}/runs', [TestRunController::class, 'index']);
    Route::post('/components/{component}/runs', [TestRunController::class, 'store']);
    Route::get('/runs/{run}', [TestRunController::class, 'show']);
});
