<?php

use App\Http\Controllers\PesananController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::middleware('jwt:operator,pemilik')->group(function () {
        Route::post('/pesanan', [PesananController::class, 'store']);
        Route::get('/pesanan/{id}', [PesananController::class, 'show'])->whereUuid('id');
    });

    Route::middleware('jwt:pemilik')->group(function () {
        Route::get('/pesanan', [PesananController::class, 'index']);
    });
});

require __DIR__.'/checkout.php';

require __DIR__.'/transfer.php';

require __DIR__.'/pengiriman.php';
