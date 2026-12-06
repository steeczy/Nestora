<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\KamarController;
use App\Http\Controllers\PublicController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Publik — tanpa autentikasi
|--------------------------------------------------------------------------
| SRS §6.1.a.6: Calon Penghuni dapat mengajukan reservasi tanpa akun.
*/
Route::get('/', [PublicController::class, 'beranda'])->name('beranda');

/*
|--------------------------------------------------------------------------
| Autentikasi (FR-01)
|--------------------------------------------------------------------------
*/
Route::get('/login', [AuthController::class, 'showLogin'])->middleware('guest')->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('guest');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

/*
|--------------------------------------------------------------------------
| Pengelola Kost (§5.1.2.3c)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:pengelola'])->prefix('pengelola')->name('pengelola.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::resource('kamar', KamarController::class);
});
