<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
 Schema::table('pesanan',fn(Blueprint $t)=>$t->unsignedBigInteger('total')->change());
 Schema::create('ongkos_kirim',function(Blueprint $t){$t->uuid('id')->primary();$t->string('kota',100);$t->string('kurir',100);$t->unsignedInteger('tarif_per_kg');$t->boolean('aktif')->default(true);$t->unique(['kota','kurir']);$t->timestamps();});
 Schema::create('checkout_online',function(Blueprint $t){$t->uuid('id')->primary();$t->string('fingerprint',64);$t->json('payload');$t->json('hasil')->nullable();$t->timestamps();});
 Schema::create('detail_online',function(Blueprint $t){$t->foreignUuid('pesanan_id')->primary()->constrained('pesanan')->cascadeOnDelete();$t->string('nomor_wa',20);$t->text('alamat');$t->string('kota');$t->string('kurir');$t->unsignedBigInteger('ongkir');$t->unsignedBigInteger('berat_gram');$t->string('status')->default('menunggu_pembayaran');$t->timestamps();});
 Schema::create('riwayat_online',function(Blueprint $t){$t->uuid('id')->primary();$t->foreignUuid('pesanan_id')->constrained('pesanan')->cascadeOnDelete();$t->string('status');$t->timestamps();});
 }
 public function down():void {foreach(['riwayat_online','detail_online','checkout_online','ongkos_kirim'] as $t)Schema::dropIfExists($t);}
};
