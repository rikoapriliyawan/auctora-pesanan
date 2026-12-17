<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\TransferStatusController as C;
Route::prefix('v1')->group(function(){Route::get('/internal/transfer/{id}',[C::class,'lihat'])->whereUuid('id');Route::post('/internal/transfer-event',[C::class,'event']);Route::post('/internal/transfer/{id}/batal',[C::class,'batal'])->whereUuid('id');});
