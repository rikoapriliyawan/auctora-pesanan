<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PengirimanTest extends TestCase
{
    use RefreshDatabase;

    private function pesanan(string $status='menunggu_pembayaran'): string
    {
        $id=(string)Str::uuid();
        DB::table('pesanan')->insert(['id'=>$id,'nama_pelanggan'=>'Pelanggan Rahasia','total'=>125000,'dibuat_oleh'=>'toko-online','created_at'=>now(),'updated_at'=>now()]);
        DB::table('detail_online')->insert(['pesanan_id'=>$id,'nomor_wa'=>'081234567890','alamat'=>'Alamat Rahasia','kota'=>'Subang','kurir'=>'JNT','ongkir'=>25000,'berat_gram'=>300,'status'=>$status,'created_at'=>now(),'updated_at'=>now()]);
        return $id;
    }

    public function test_admin_memerlukan_jwt(): void
    {
        $this->getJson('/api/v1/admin/pengiriman')->assertUnauthorized();
        $this->patchJson('/api/v1/admin/pengiriman/'.Str::uuid(),['status'=>'diproses'])->assertUnauthorized();
    }

    public function test_status_berurutan_tanpa_riwayat_ganda(): void
    {
        // Pengujian aturan bisnis; autentikasi diuji terpisah.
        $this->withoutMiddleware();
        $id=$this->pesanan();
        $url='/api/v1/admin/pengiriman/'.$id;
        $this->patchJson($url,['status'=>'diproses'])->assertConflict();
        DB::table('detail_online')->where('pesanan_id',$id)->update(['status'=>'dibayar']);
        $this->patchJson($url,['status'=>'dikirim','nomor_resi'=>'JNT123'])->assertConflict();
        $this->patchJson($url,['status'=>'diproses'])->assertOk();
        $this->patchJson($url,['status'=>'diproses'])->assertOk()->assertJsonPath('duplikat',true);
        $this->patchJson($url,['status'=>'dikemas'])->assertOk();
        $this->patchJson($url,['status'=>'dikirim'])->assertUnprocessable();
        $this->patchJson($url,['status'=>'dikirim','nomor_resi'=>'JNT123'])->assertOk();
        $this->patchJson($url,['status'=>'dikirim','nomor_resi'=>'JNT123'])->assertOk();
        $this->patchJson($url,['status'=>'selesai'])->assertOk();
        $this->patchJson($url,['status'=>'diproses'])->assertConflict();
        $this->assertDatabaseHas('detail_online',['pesanan_id'=>$id,'nomor_resi'=>'JNT123','status'=>'selesai']);
        $this->assertSame(4,DB::table('riwayat_online')->where('pesanan_id',$id)->count());
    }

    public function test_lacak_memerlukan_key_dan_identitas_yang_cocok(): void
    {
        config(['checkout.key'=>str_repeat('k',64)]);
        $id=$this->pesanan('dibayar');
        $url='/api/v1/internal/lacak-pesanan';
        $d=['id'=>$id,'nomor_wa'=>'081234567890'];
        $this->postJson($url,$d)->assertUnauthorized();
        $this->withHeader('X-Checkout-Key',str_repeat('k',64));
        $this->postJson($url,['id'=>$id,'nomor_wa'=>'081111111111'])->assertNotFound();
        $this->postJson($url,['id'=>$id,'nomor_wa'=>'6281234567890'])->assertOk()
            ->assertJsonPath('pesanan.status','dibayar')->assertJsonMissingPath('pesanan.nomor_wa')
            ->assertJsonMissingPath('pesanan.alamat')->assertJsonMissingPath('pesanan.nama_pelanggan')
            ->assertJsonMissingPath('pesanan.total');
    }
}
