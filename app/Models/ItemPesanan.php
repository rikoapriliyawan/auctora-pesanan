<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ItemPesanan extends Model
{
    public $timestamps = false;

    protected $table = 'item_pesanan';

    protected $fillable = ['pesanan_id', 'barang_id', 'nama', 'harga', 'jumlah'];

    protected function casts(): array
    {
        return ['harga' => 'integer', 'jumlah' => 'integer'];
    }
}
