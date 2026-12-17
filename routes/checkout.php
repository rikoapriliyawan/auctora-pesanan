<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\CheckoutOnlineController as C;
Route::prefix('v1')->group(function(){Route::get('/ongkos-kirim',[C::class,'tarif']);Route::post('/internal/checkout',[C::class,'store'])->middleware('throttle:30,1');Route::middleware('jwt:pemilik')->group(function(){Route::get('/admin/ongkos-kirim',[C::class,'admin']);Route::post('/admin/ongkos-kirim',[C::class,'simpan']);Route::patch('/admin/ongkos-kirim/{id}',[C::class,'simpan'])->whereUuid('id');Route::delete('/admin/ongkos-kirim/{id}',[C::class,'hapus'])->whereUuid('id');});});
