<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pesanan extends Model
{
    use HasUuids;

    protected $table = 'pesanan';

    protected $fillable = ['nama_pelanggan', 'total', 'dibuat_oleh'];

    protected function casts(): array
    {
        return ['total' => 'integer'];
    }

    public function item(): HasMany
    {
        return $this->hasMany(ItemPesanan::class, 'pesanan_id');
    }
}
