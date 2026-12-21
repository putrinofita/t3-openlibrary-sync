<?php

use App\Http\Controllers\BookController;
use App\Http\Controllers\SyncController;
use App\Http\Controllers\SyncLogController;
use Illuminate\Support\Facades\Route;

// [ASUMSI] Menggunakan Route::apiResource (prefix otomatis `/api` dari `bootstrap/app.php`)
// agar hanya mendaftarkan 5 rute RESTful JSON: index, store, show, update, destroy.
Route::apiResource('books', BookController::class);

// [ASUMSI] Endpoint pemicu sinkronisasi asinkron (202 Accepted) via SyncBooksJob.
Route::post('sync', [SyncController::class, 'store'])->name('sync.store');

// [ASUMSI] Endpoint read-only riwayat sinkronisasi (index & show).
Route::apiResource('sync-logs', SyncLogController::class)->only(['index', 'show']);
