<?php

use App\Http\Controllers\Api\JwtAuthController;
use Illuminate\Support\Facades\Route;

// Public JWT Auth routes
Route::post('/register', [JwtAuthController::class, 'register']);
Route::post('/login', [JwtAuthController::class, 'login']);
Route::post('/admin/login', [JwtAuthController::class, 'adminLogin']);

// Protected JWT Auth routes
Route::middleware('jwt.auth')->group(function () {
    Route::get('/me', [JwtAuthController::class, 'me']);
    Route::post('/refresh', [JwtAuthController::class, 'refresh']);
    Route::post('/logout', [JwtAuthController::class, 'logout']);
});
