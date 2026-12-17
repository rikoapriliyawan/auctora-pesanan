<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\PengirimanController as C;

Route::prefix('v1')->group(function () {
    Route::post('/internal/lacak-pesanan',[C::class,'lacak'])->middleware('throttle:120,1');
    Route::middleware('jwt:pemilik')->group(function () {
        Route::get('/admin/pengiriman',[C::class,'index']);
        Route::get('/admin/pengiriman/{id}',[C::class,'show'])->whereUuid('id');
        Route::patch('/admin/pengiriman/{id}',[C::class,'update'])->whereUuid('id');
    });
});
