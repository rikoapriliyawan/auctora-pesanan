<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pesanan', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nama_pelanggan', 100)->nullable();
            $table->unsignedInteger('total');
            $table->string('dibuat_oleh', 50);
            $table->timestamps();
            $table->index('created_at');
        });

        Schema::create('item_pesanan', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('pesanan_id')->constrained('pesanan')->cascadeOnDelete();
            $table->uuid('barang_id');
            $table->string('nama');
            $table->unsignedInteger('harga');
            $table->unsignedInteger('jumlah');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_pesanan');
        Schema::dropIfExists('pesanan');
    }
};
