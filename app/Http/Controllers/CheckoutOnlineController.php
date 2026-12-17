<?php
namespace App\Http\Controllers;
use App\Models\Pesanan;
use App\Support\Problem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
class CheckoutOnlineController extends Controller {
 public function tarif(){return response()->json(['data'=>DB::table('ongkos_kirim')->where('aktif',true)->orderBy('kota')->get()]);}
 public function admin(){return response()->json(['data'=>DB::table('ongkos_kirim')->orderBy('kota')->get()]);}
 public function simpan(Request $r,?string $id=null){$d=$r->validate(['kota'=>'required|string|max:100','kurir'=>'required|string|max:100','tarif_per_kg'=>'required|integer|min:0|max:1000000','aktif'=>'required|boolean']);if(DB::table('ongkos_kirim')->where('kota',$d['kota'])->where('kurir',$d['kurir'])->when($id,fn($q)=>$q->where('id','!=',$id))->exists())return Problem::konflik($r,'tarif-ganda','Tarif sudah ada','Kota dan kurir sudah terdaftar.');if($id){if(!DB::table('ongkos_kirim')->where('id',$id)->exists())return Problem::tidakDitemukan($r,'Tarif tidak ditemukan','Tarif tidak ditemukan.');DB::table('ongkos_kirim')->where('id',$id)->update($d+['updated_at'=>now()]);}else DB::table('ongkos_kirim')->insert($d+['id'=>(string)Str::uuid(),'created_at'=>now(),'updated_at'=>now()]);return response()->json(['ok'=>true]);}
 public function hapus(Request $r,string $id){if(!DB::table('ongkos_kirim')->where('id',$id)->delete())return Problem::tidakDitemukan($r,'Tarif tidak ditemukan','Tarif tidak ditemukan.');return response()->json(['ok'=>true]);}
 public function store(Request $r){
  $key=config('checkout.key');if(!is_string($key)||strlen($key)<32||!hash_equals($key,(string)$r->header('X-Checkout-Key')))return Problem::buat($r,'unauthorized','Unauthorized',401,'Akses internal diperlukan.');
  $d=$r->validate(['id'=>'required|uuid','nama_pelanggan'=>'required|string|max:100','nomor_wa'=>'required|regex:/^[0-9]{8,16}$/','alamat'=>'required|string|max:1000','tarif_id'=>'required|uuid','item'=>'required|array|min:1|max:20','item.*.id'=>'required|uuid|distinct','item.*.jumlah'=>'required|integer|min:1|max:100']);usort($d['item'],fn($a,$b)=>strcmp($a['id'],$b['id']));$hash=hash('sha256',json_encode($d));
  $pending=DB::transaction(function()use($d,$hash){DB::select('select pg_advisory_xact_lock(hashtext(?))',[$d['id']]);$old=DB::table('checkout_online')->where('id',$d['id'])->first();if($old)return $old;$tarif=DB::table('ongkos_kirim')->where('id',$d['tarif_id'])->where('aktif',true)->first();if(!$tarif)return null;DB::table('checkout_online')->insert(['id'=>$d['id'],'fingerprint'=>$hash,'payload'=>json_encode(['data'=>$d,'tarif'=>$tarif]),'created_at'=>now(),'updated_at'=>now()]);return DB::table('checkout_online')->where('id',$d['id'])->first();});
  if(!$pending||$pending->fingerprint!==$hash)return Problem::konflik($r,'checkout-konflik','Checkout tidak tersedia','Tarif tidak aktif atau data checkout berubah.');if($pending->hasil)return response()->json(json_decode($pending->hasil,true));$tarif=json_decode($pending->payload,true)['tarif'];
  try{$res=Http::acceptJson()->withHeaders(['X-Checkout-Key'=>$key])->timeout(10)->post(rtrim(config('auctora.stok_url'),'/').'/internal/alokasi-online',['id'=>$d['id'],'item'=>$d['item']]);}catch(\Illuminate\Http\Client\ConnectionException $e){return Problem::buat($r,'stok-gagal','Stok tidak tersedia',503,'Ulangi checkout dengan data yang sama.');}
  if(!$res->successful())return Problem::buat($r,'alokasi-gagal','Alokasi gagal',$res->status()===409?409:503,$res->json('detail')??'Ulangi checkout.');$items=$res->json('data');
  return DB::transaction(function()use($d,$tarif,$items){$p=DB::table('checkout_online')->where('id',$d['id'])->lockForUpdate()->first();if($p->hasil)return response()->json(json_decode($p->hasil,true));$subtotal=0;$berat=0;$baris=[];foreach($items as $i){$subtotal+=$i['harga']*$i['jumlah'];$berat+=$i['berat_gram']*$i['jumlah'];unset($i['berat_gram']);$baris[]=$i;}$ongkir=(int)ceil($berat/1000)*$tarif['tarif_per_kg'];$total=$subtotal+$ongkir;
   $pesanan=new Pesanan(['nama_pelanggan'=>$d['nama_pelanggan'],'total'=>$total,'dibuat_oleh'=>'toko-online']);$pesanan->id=$d['id'];$pesanan->save();$pesanan->item()->createMany($baris);DB::table('detail_online')->insert(['pesanan_id'=>$d['id'],'nomor_wa'=>$d['nomor_wa'],'alamat'=>$d['alamat'],'kota'=>$tarif['kota'],'kurir'=>$tarif['kurir'],'ongkir'=>$ongkir,'berat_gram'=>$berat,'created_at'=>now(),'updated_at'=>now()]);DB::table('riwayat_online')->insert(['id'=>(string)Str::uuid(),'pesanan_id'=>$d['id'],'status'=>'menunggu_pembayaran','created_at'=>now(),'updated_at'=>now()]);$hasil=['id'=>$d['id'],'subtotal'=>$subtotal,'ongkir'=>$ongkir,'total'=>$total,'berat_gram'=>$berat,'status'=>'menunggu_pembayaran'];DB::table('checkout_online')->where('id',$d['id'])->update(['hasil'=>json_encode($hasil),'updated_at'=>now()]);return response()->json($hasil,201);});
 }
}
