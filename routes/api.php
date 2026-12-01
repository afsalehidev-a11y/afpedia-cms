<?php

use App\Http\Controllers\Api\Admin\ApplicationController;
use App\Http\Controllers\Api\Admin\AudioVideoContentController;
use App\Http\Controllers\Api\Admin\CategoryController;
use App\Http\Controllers\Api\Admin\PageController;
use App\Http\Controllers\Api\Admin\MediaController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/v1/health', fn () => response()->json([
    'status' => 'ok',
    'application' => 'afpedia-cms',
]));

Route::middleware(['auth:sanctum', 'active'])->get('/v1/user', function (Request $request) {
    return response()->json([
        'id' => $request->user()->getKey(),
        'name' => $request->user()->name,
        'email' => $request->user()->email,
    ]);
});

Route::prefix('/v1/admin')->middleware(['auth:sanctum', 'active', 'can:ContentEditors'])->group(function (): void {
    Route::patch('audio-video-content/reorder', [AudioVideoContentController::class, 'reorder']);
    Route::put('categories/{id}/contents', [CategoryController::class, 'syncContents']);
    Route::get('categories/{id}/contents', [CategoryController::class, 'contents']);
    Route::apiResource('categories', CategoryController::class);
    Route::apiResource('audio-video-content', AudioVideoContentController::class);
    Route::apiResource('pages', PageController::class);
    Route::apiResource('applications', ApplicationController::class);
    Route::apiResource('media', MediaController::class)->only(['index', 'store', 'show', 'destroy']);
});
