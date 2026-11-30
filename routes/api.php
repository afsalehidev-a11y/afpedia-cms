<?php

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
