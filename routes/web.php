<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\CourtController;
use Illuminate\Support\Facades\Route;

// Halaman utama & lapangan
Route::get('/', [CourtController::class, 'tampilHome']);
Route::get('/courts', [CourtController::class, 'tampilDaftarLapangan']);
Route::get('/courts/detail', [CourtController::class, 'tampilDetailLapangan']);

// Autentikasi
Route::get('/register', [AuthController::class, 'showRegister']);
Route::post('/register', [AuthController::class, 'processRegister']);
Route::get('/login', [AuthController::class, 'showLogin']);
Route::post('/login', [AuthController::class, 'processLogin']);
Route::post('/logout', [AuthController::class, 'logout']);

// Login khusus admin
Route::get('/admin/login', [AuthController::class, 'showAdminLogin']);
Route::post('/admin/login', [AuthController::class, 'processAdminLogin']);

// Route yang butuh login
Route::middleware('auth.user')->group(function () {
    Route::get('/booking', [BookingController::class, 'tampilFormBooking']);
    Route::post('/booking/store', [BookingController::class, 'simpanBooking']);
    Route::get('/my-bookings', [BookingController::class, 'tampilRiwayatBooking']);

    Route::get('/profile', [AuthController::class, 'showProfile']);
    Route::post('/profile', [AuthController::class, 'updateProfile']);
});

// Route khusus admin
Route::middleware('auth.admin')->group(function () {
    Route::get('/admin', [AdminController::class, 'tampilDashboard']);
    Route::get('/admin/courts', [AdminController::class, 'tampilKelolaLapangan']);
    Route::post('/admin/courts/store', [AdminController::class, 'simpanLapangan']);
    Route::post('/admin/courts/update', [AdminController::class, 'updateLapangan']);
    Route::post('/admin/courts/delete', [AdminController::class, 'hapusLapangan']);

    Route::get('/admin/bookings', [AdminController::class, 'tampilKelolaBooking']);
    Route::post('/admin/bookings/update-status', [AdminController::class, 'updateStatusBooking']);
});
