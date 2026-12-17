<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
class CheckoutOnlineTest extends TestCase {
 use RefreshDatabase;
 public function test_checkout_requires_internal_key():void{$this->postJson('/api/v1/internal/checkout',[])->assertUnauthorized();}
 public function test_admin_tarif_requires_jwt():void{$this->getJson('/api/v1/admin/ongkos-kirim')->assertUnauthorized();}
 public function test_total_dan_retry_checkout():void{
  if(DB::getDriverName()!=='pgsql')$this->markTestSkipped('Memerlukan PostgreSQL.');
  config(['checkout.key'=>str_repeat('a',64),'auctora.stok_url'=>'http://stok.test/api/v1']);$t=(string)Str::uuid();$id=(string)Str::uuid();$v=(string)Str::uuid();$b=(string)Str::uuid();
  DB::table('ongkos_kirim')->insert(['id'=>$t,'kota'=>'Bandung','kurir'=>'Uji','tarif_per_kg'=>15000,'aktif'=>true]);
  Http::fake(['stok.test/*'=>Http::response(['data'=>[['barang_id'=>$b,'nama'=>'Kaos','harga'=>55000,'jumlah'=>2,'berat_gram'=>600]]])]);
  $d=['id'=>$id,'nama_pelanggan'=>'Uji','nomor_wa'=>'628123456789','alamat'=>'Alamat uji','tarif_id'=>$t,'item'=>[['id'=>$v,'jumlah'=>2]]];$h=['X-Checkout-Key'=>str_repeat('a',64)];
  $this->postJson('/api/v1/internal/checkout',$d,$h)->assertCreated()->assertJsonPath('total',140000)->assertJsonPath('ongkir',30000);$this->postJson('/api/v1/internal/checkout',$d,$h)->assertOk()->assertJsonPath('id',$id);$this->assertDatabaseCount('pesanan',1);$this->assertDatabaseCount('item_pesanan',1);Http::assertSentCount(1);
 }
}
