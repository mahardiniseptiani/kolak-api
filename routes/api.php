<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ItemController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\FavoriteController;
use App\Http\Controllers\Api\ProfileController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

// ===== Publik (tanpa login) =====
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/items', [ItemController::class, 'index']);
Route::get('/items/{id}', [ItemController::class, 'show'])->whereNumber('id');

// Foto lewat /api/media agar ikut aturan CORS (dipakai Flutter web)
Route::get('/media/{folder}/{filename}', function (string $folder, string $filename) {
    if (!in_array($folder, ['items', 'profiles'], true)) {
        abort(404);
    }

    $path = $folder . '/' . basename($filename);

    if (!Storage::disk('public')->exists($path)) {
        abort(404);
    }

    return Storage::disk('public')->response($path);
})->where('filename', '[A-Za-z0-9._-]+');

// ===== Wajib login (Sanctum) =====
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    Route::get('/my-items', [ItemController::class, 'myItems']);
    Route::post('/items', [ItemController::class, 'store']);
    Route::put('/items/{id}', [ItemController::class, 'update'])->whereNumber('id');
    Route::delete('/items/{id}', [ItemController::class, 'destroy'])->whereNumber('id');
    
    Route::get('/favorites', [FavoriteController::class, 'index']);
    Route::post('/items/{id}/favorite', [FavoriteController::class, 'store'])->whereNumber('id');
    Route::delete('/items/{id}/favorite', [FavoriteController::class, 'destroy'])->whereNumber('id');
    
        Route::put('/profile', [ProfileController::class, 'update']);
    Route::post('/profile/photo', [ProfileController::class, 'updatePhoto']);

    Route::get('/orders', [OrderController::class, 'index']);
    Route::post('/items/{id}/order', [OrderController::class, 'store'])->whereNumber('id');
    Route::put('/orders/{id}/accept', [OrderController::class, 'accept'])->whereNumber('id');
    Route::put('/orders/{id}/reject', [OrderController::class, 'reject'])->whereNumber('id');
    Route::put('/orders/{id}/cancel', [OrderController::class, 'cancel'])->whereNumber('id');
    Route::put('/orders/{id}/complete', [OrderController::class, 'complete'])->whereNumber('id');
});