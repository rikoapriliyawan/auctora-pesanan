<?php

namespace App\Http\Controllers;

use App\Models\Pesanan;
use App\Services\StokClient;
use App\Support\Problem;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PesananController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $aturan = [
            'dari' => ['sometimes', 'date_format:Y-m-d'],
            'sampai' => ['sometimes', 'date_format:Y-m-d'],
        ];
        if ($request->filled('dari')) {
            $aturan['sampai'][] = 'after_or_equal:dari';
        }
        $request->validate($aturan);

        $query = Pesanan::with('item')->orderByDesc('created_at');
        if ($request->filled('dari')) {
            $query->whereDate('created_at', '>=', $request->query('dari'));
        }
        if ($request->filled('sampai')) {
            $query->whereDate('created_at', '<=', $request->query('sampai'));
        }

        return response()->json([
            'data' => $query->get()->map(fn ($p) => $this->bentuk($p))->all(),
        ]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $pesanan = Pesanan::with('item')->find($id);

        if ($pesanan === null) {
            return Problem::tidakDitemukan($request, 'Pesanan tidak ditemukan', "Tidak ada pesanan dengan id {$id}.");
        }

        return response()->json($this->bentuk($pesanan));
    }

    public function store(Request $request, StokClient $stok): JsonResponse
    {
        $data = $request->validate([
            'nama_pelanggan' => ['nullable', 'string', 'max:100'],
            'item' => ['required', 'array', 'min:1', 'max:50'],
            'item.*.barang_id' => ['required', 'uuid', 'distinct'],
            'item.*.jumlah' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        $baris = [];
        $total = 0;

        try {
            foreach ($data['item'] as $i => $it) {
                $barang = $stok->ambil($it['barang_id']);

                if ($barang === null) {
                    return Problem::buat($request, 'barang-tidak-ditemukan', 'Barang tidak ditemukan', 422,
                        "Barang dengan id {$it['barang_id']} tidak ada.",
                        ['errors' => [['field' => "item.{$i}.barang_id", 'pesan' => 'Barang tidak ditemukan.']]]);
                }

                $jumlah = (int) $it['jumlah'];

                if ((int) $barang['stok'] < $jumlah) {
                    return Problem::konflik($request, 'stok-tidak-cukup', 'Stok tidak cukup',
                        "Stok {$barang['nama']} tidak cukup: tersedia {$barang['stok']}, diminta {$jumlah}.");
                }

                $harga = (int) $barang['harga'];
                $total += $harga * $jumlah;
                $baris[] = [
                    'barang_id' => $it['barang_id'],
                    'nama' => $barang['nama'],
                    'harga' => $harga,
                    'jumlah' => $jumlah,
                ];
            }
        } catch (HttpClientException $e) {
            return Problem::buat($request, 'layanan-stok-tidak-tersedia', 'Layanan Stok tidak tersedia', 503,
                'Layanan Stok tidak dapat dihubungi. Coba lagi beberapa saat lagi.');
        }

        $pengguna = $request->attributes->get('pengguna');

        $pesanan = DB::transaction(function () use ($data, $total, $baris, $pengguna) {
            $p = Pesanan::create([
                'nama_pelanggan' => $data['nama_pelanggan'] ?? null,
                'total' => $total,
                'dibuat_oleh' => $pengguna['username'] ?? 'tidak diketahui',
            ]);
            $p->item()->createMany($baris);

            return $p->load('item');
        });

        return response()->json($this->bentuk($pesanan), 201)
            ->header('Location', url("/api/v1/pesanan/{$pesanan->id}"));
    }

    private function bentuk(Pesanan $p): array
    {
        return [
            'id' => $p->id,
            'nama_pelanggan' => $p->nama_pelanggan,
            'total' => $p->total,
            'status' => $p->dibuat_oleh === 'toko-online'
                ? DB::table('detail_online')->where('pesanan_id', $p->id)->value('status')
                : null,
            'dibuat_oleh' => $p->dibuat_oleh,
            'dibuat_pada' => $p->created_at->toIso8601ZuluString(),
            'item' => $p->item->map(fn ($i) => [
                'barang_id' => $i->barang_id,
                'nama' => $i->nama,
                'harga' => $i->harga,
                'jumlah' => $i->jumlah,
                'subtotal' => $i->harga * $i->jumlah,
            ])->values()->all(),
        ];
    }
}
