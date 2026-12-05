<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class StokClient
{
    public function ambil(string $barangId): ?array
    {
        $respons = Http::baseUrl(config('auctora.stok_url'))
            ->acceptJson()
            ->timeout(5)
            ->withHeaders(array_filter(['Authorization' => request()->header('Authorization')]))
            ->get("/barang/{$barangId}");

        if ($respons->status() === 404) {
            return null;
        }

        $respons->throw();

        return $respons->json();
    }
}
