<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\CourtController;
use App\Http\Controllers\Api\JwtAuthController;
use App\Http\Controllers\Api\PaymentProofController;
use App\Http\Controllers\Api\ProfileController;
use Illuminate\Support\Facades\Route;

// ==================================================
// ORANG 1: JWT Auth, Profile Avatar & Public Courts
// ==================================================

// Public JWT Auth routes
Route::post('/register', [JwtAuthController::class, 'register']);
Route::post('/login', [JwtAuthController::class, 'login']);
Route::post('/admin/login', [JwtAuthController::class, 'adminLogin']);

// Public Courts catalog
Route::get('/courts', [CourtController::class, 'index']);
Route::get('/courts/{id}', [CourtController::class, 'show']);

// Protected JWT routes (Customer & Admin)
Route::middleware('jwt.auth')->group(function () {
    Route::get('/me', [JwtAuthController::class, 'me']);
    Route::post('/refresh', [JwtAuthController::class, 'refresh']);
    Route::post('/logout', [JwtAuthController::class, 'logout']);

    Route::get('/profile', [ProfileController::class, 'show']);
    Route::post('/profile', [ProfileController::class, 'update']);
});

// Protected JWT Admin Courts CRUD
Route::middleware(['jwt.auth', 'jwt.role:admin'])->group(function () {
    Route::post('/admin/courts', [CourtController::class, 'store']);
    Route::match(['post', 'put'], '/admin/courts/{id}', [CourtController::class, 'update']);
    Route::delete('/admin/courts/{id}', [CourtController::class, 'destroy']);
});

// ==================================================
// ORANG 2: Booking, Payment Proof & Private Storage
// (Tambahkan route Orang 2 di bawah sini)
// ==================================================

// Customer (JWT): booking & bukti pembayaran
Route::middleware('jwt.auth')->group(function () {
    Route::get('/bookings', [BookingController::class, 'index']);
    Route::post('/bookings', [BookingController::class, 'store']);
    Route::get('/bookings/{id}', [BookingController::class, 'show'])->whereNumber('id');

    Route::post('/bookings/{id}/payment-proof', [PaymentProofController::class, 'upload'])->whereNumber('id');
    Route::get('/bookings/{id}/payment-proof', [PaymentProofController::class, 'show'])->whereNumber('id');
    Route::get('/bookings/{id}/payment-proof/download', [PaymentProofController::class, 'download'])->whereNumber('id');
});

// Admin (JWT + role admin): dashboard & kelola booking
Route::middleware(['jwt.auth', 'jwt.role:admin'])->prefix('admin')->group(function () {
    Route::get('/dashboard', [AdminController::class, 'dashboard']);
    Route::get('/bookings', [AdminController::class, 'bookings']);
    Route::get('/bookings/{id}', [AdminController::class, 'showBooking'])->whereNumber('id');
    Route::patch('/bookings/{id}/status', [AdminController::class, 'updateStatus'])->whereNumber('id');
});
