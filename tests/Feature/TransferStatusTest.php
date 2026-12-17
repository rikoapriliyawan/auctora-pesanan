<?php
namespace Tests\Feature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
class TransferStatusTest extends TestCase {
 use RefreshDatabase;
 public function test_event_updates_once():void {
  config(['checkout.key'=>str_repeat('k',64)]);$id=(string)Str::uuid();
  DB::table('pesanan')->insert(['id'=>$id,'nama_pelanggan'=>'Uji','total'=>225000,'dibuat_oleh'=>'toko-online','created_at'=>now(),'updated_at'=>now()]);
  DB::table('detail_online')->insert(['pesanan_id'=>$id,'nomor_wa'=>'081234567890','alamat'=>'Uji','kota'=>'Subang','kurir'=>'Uji','ongkir'=>25000,'berat_gram'=>500,'created_at'=>now(),'updated_at'=>now()]);
  $event=['event_id'=>(string)Str::uuid(),'nama_event'=>'PembayaranDikonfirmasi','data'=>['pesanan_id'=>$id,'pembayaran_id'=>(string)Str::uuid(),'nominal'=>225000,'sumber'=>'toko-online']];
  $url='/api/v1/internal/transfer-event';$this->postJson($url,$event)->assertUnauthorized();$this->withHeader('X-Checkout-Key',str_repeat('k',64));
  $this->postJson($url,$event)->assertOk();$this->postJson($url,$event)->assertOk();$this->assertDatabaseHas('detail_online',['pesanan_id'=>$id,'status'=>'dibayar']);$this->assertDatabaseCount('riwayat_online',1);
 }

 public function test_cancel_once():void {
  config(['checkout.key'=>str_repeat('k',64)]);$id=(string)Str::uuid();
  DB::table('pesanan')->insert(['id'=>$id,'nama_pelanggan'=>'Uji','total'=>225000,'dibuat_oleh'=>'toko-online','created_at'=>now(),'updated_at'=>now()]);
  DB::table('detail_online')->insert(['pesanan_id'=>$id,'nomor_wa'=>'081234567890','alamat'=>'Uji','kota'=>'Subang','kurir'=>'Uji','ongkir'=>25000,'berat_gram'=>500,'created_at'=>now(),'updated_at'=>now()]);
  $this->withHeader('X-Checkout-Key',str_repeat('k',64));$url='/api/v1/internal/transfer/'.$id.'/batal';$this->postJson($url)->assertOk();$this->postJson($url)->assertOk();$this->assertDatabaseHas('detail_online',['pesanan_id'=>$id,'status'=>'dibatalkan']);$this->assertDatabaseCount('riwayat_online',1);
 }
}
