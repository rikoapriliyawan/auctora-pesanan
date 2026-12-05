<?php

namespace Tests\Feature;

use App\Models\Pesanan;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PesananTest extends TestCase
{
    use RefreshDatabase;

    private const KEMEJA = 'a91e3c55-0d4b-4c1a-8e72-6f3b9d1a2c07';
    private const KAOS = 'e5f7a9b1-4d6e-4f80-b1a2-2d3e4f5a6b7c';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.jwt.secret' => str_repeat('k', 64),
            'auctora.stok_url' => 'http://stok.test/api/v1',
        ]);
    }

    private function auth(string $role): array
    {
        $token = JWT::encode([
            'iss' => 'auctora-auth', 'sub' => '1',
            'username' => $role === 'pemilik' ? 'bos' : 'kasir1',
            'role' => $role, 'iat' => time(), 'exp' => time() + 3600,
        ], config('services.jwt.secret'), 'HS256');

        return ['Authorization' => 'Bearer '.$token];
    }

    private function fakeStok(): void
    {
        Http::fake([
            'stok.test/api/v1/barang/'.self::KEMEJA => Http::response(
                ['id' => self::KEMEJA, 'nama' => 'Kemeja Flanel Pria', 'harga' => 92500, 'stok' => 50]),
            'stok.test/api/v1/barang/'.self::KAOS => Http::response(
                ['id' => self::KAOS, 'nama' => 'Kaos Polos', 'harga' => 55000, 'stok' => 3]),
            'stok.test/*' => Http::response(['status' => 404], 404),
        ]);
    }

    private function buatPesanan(string $tanggal): Pesanan
    {
        $p = new Pesanan(['nama_pelanggan' => null, 'total' => 1000, 'dibuat_oleh' => 'kasir1']);
        $p->created_at = $tanggal.' 10:00:00';
        $p->save();

        return $p;
    }

    public function test_tanpa_token_menghasilkan_401(): void
    {
        $this->postJson('/api/v1/pesanan', [])->assertStatus(401);
    }

    public function test_operator_membuat_pesanan_dan_total_dihitung_dari_harga_stok(): void
    {
        $this->fakeStok();

        $res = $this->withHeaders($this->auth('operator'))->postJson('/api/v1/pesanan', [
            'nama_pelanggan' => '@rina_live',
            'item' => [
                ['barang_id' => self::KEMEJA, 'jumlah' => 2],
                ['barang_id' => self::KAOS, 'jumlah' => 1],
            ],
        ]);

        $res->assertCreated()
            ->assertHeader('Location')
            ->assertJsonPath('total', 240000)
            ->assertJsonPath('dibuat_oleh', 'kasir1')
            ->assertJsonPath('item.0.subtotal', 185000);

        $this->assertDatabaseCount('pesanan', 1);
        $this->assertDatabaseCount('item_pesanan', 2);
    }

    public function test_stok_kurang_menghasilkan_409_dan_tidak_menyimpan(): void
    {
        $this->fakeStok();

        $res = $this->withHeaders($this->auth('operator'))->postJson('/api/v1/pesanan', [
            'item' => [['barang_id' => self::KAOS, 'jumlah' => 5]],
        ]);

        $res->assertStatus(409)
            ->assertJsonPath('type', 'https://auctora.example/problems/stok-tidak-cukup');
        $this->assertStringContainsString('Kaos Polos', $res->json('detail'));
        $this->assertDatabaseCount('pesanan', 0);
    }

    public function test_barang_tidak_ada_menghasilkan_422(): void
    {
        $this->fakeStok();

        $this->withHeaders($this->auth('operator'))->postJson('/api/v1/pesanan', [
            'item' => [['barang_id' => '99999999-9999-4999-8999-999999999999', 'jumlah' => 1]],
        ])->assertStatus(422)
            ->assertJsonPath('type', 'https://auctora.example/problems/barang-tidak-ditemukan');
    }

    public function test_item_kosong_menghasilkan_422(): void
    {
        $this->withHeaders($this->auth('operator'))
            ->postJson('/api/v1/pesanan', ['item' => []])
            ->assertStatus(422);
    }

    public function test_layanan_stok_mati_menghasilkan_503(): void
    {
        Http::fake(function () {
            throw new ConnectionException('mati');
        });

        $this->withHeaders($this->auth('operator'))->postJson('/api/v1/pesanan', [
            'item' => [['barang_id' => self::KEMEJA, 'jumlah' => 1]],
        ])->assertStatus(503);
    }

    public function test_detail_pesanan_dan_404(): void
    {
        $p = $this->buatPesanan('2026-12-01');

        $this->withHeaders($this->auth('operator'))->getJson('/api/v1/pesanan/'.$p->id)
            ->assertOk()->assertJsonPath('id', $p->id);

        $res = $this->withHeaders($this->auth('operator'))
            ->getJson('/api/v1/pesanan/99999999-9999-4999-8999-999999999999');
        $res->assertStatus(404);
        $this->assertStringContainsString('application/problem+json', $res->headers->get('Content-Type'));
    }

    public function test_operator_tidak_boleh_melihat_daftar(): void
    {
        $this->withHeaders($this->auth('operator'))->getJson('/api/v1/pesanan')->assertStatus(403);
    }

    public function test_pemilik_melihat_daftar_dengan_filter_tanggal(): void
    {
        $this->buatPesanan('2026-12-01');
        $this->buatPesanan('2026-12-03');
        $this->buatPesanan('2026-12-05');

        $this->withHeaders($this->auth('pemilik'))->getJson('/api/v1/pesanan')
            ->assertOk()->assertJsonCount(3, 'data');

        $this->withHeaders($this->auth('pemilik'))
            ->getJson('/api/v1/pesanan?dari=2026-12-02&sampai=2026-12-04')
            ->assertOk()->assertJsonCount(1, 'data');

        $this->withHeaders($this->auth('pemilik'))
            ->getJson('/api/v1/pesanan?dari=2026-12-04&sampai=2026-12-01')
            ->assertStatus(422);
    }
}
