<?php
namespace App\Http\Controllers;
use App\Support\Problem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
class TransferStatusController extends Controller {
 private function internal(Request $r):bool {$key=config('checkout.key');return is_string($key)&&strlen($key)>=32&&hash_equals($key,(string)$r->header('X-Checkout-Key'));}
 private function denied(Request $r){return Problem::buat($r,'unauthorized','Unauthorized',401,'Akses internal diperlukan.');}
 public function lihat(Request $r,string $id){if(!$this->internal($r))return $this->denied($r);$p=DB::table('pesanan as p')->join('detail_online as d','d.pesanan_id','=','p.id')->where('p.id',$id)->where('p.dibuat_oleh','toko-online')->first(['p.id','p.total','d.status','d.ongkir']);if(!$p)return Problem::tidakDitemukan($r,'Pesanan tidak ditemukan','Pesanan online tidak ditemukan.');return response()->json($p);}
 public function event(Request $r){
  if(!$this->internal($r))return $this->denied($r);
  $d=$r->validate(['event_id'=>'required|uuid','nama_event'=>'required|in:PembayaranDikonfirmasi','data.pesanan_id'=>'required|uuid','data.pembayaran_id'=>'required|uuid','data.nominal'=>'required|integer|min:1','data.sumber'=>'required|in:toko-online']);
  $id=$d['data']['pesanan_id'];return DB::transaction(function()use($r,$d,$id){
   $detail=DB::table('detail_online')->where('pesanan_id',$id)->lockForUpdate()->first();$p=DB::table('pesanan')->where('id',$id)->first();
   if(!$detail||!$p||$p->dibuat_oleh!=='toko-online')return Problem::tidakDitemukan($r,'Pesanan tidak ditemukan','Pesanan online tidak ditemukan.');
   if((int)$p->total!==(int)$d['data']['nominal'])return Problem::konflik($r,'nominal-salah','Nominal salah','Nominal event tidak sama dengan pesanan.');
   if(in_array($detail->status,['dibayar','diproses','dikemas','dikirim','selesai'],true))return response()->json(['ok'=>true,'duplikat'=>true]);
   if($detail->status!=='menunggu_pembayaran')return Problem::konflik($r,'status-invalid','Status tidak valid','Pesanan tidak dapat ditandai dibayar.');
   DB::table('detail_online')->where('pesanan_id',$id)->update(['status'=>'dibayar','updated_at'=>now()]);
   $checkout=DB::table('checkout_online')->where('id',$id)->lockForUpdate()->first();if($checkout&&$checkout->hasil){$h=json_decode($checkout->hasil,true,512,JSON_THROW_ON_ERROR);$h['status']='dibayar';DB::table('checkout_online')->where('id',$id)->update(['hasil'=>json_encode($h),'updated_at'=>now()]);}
   DB::table('riwayat_online')->insert(['id'=>(string)Str::uuid(),'pesanan_id'=>$id,'status'=>'dibayar','created_at'=>now(),'updated_at'=>now()]);return response()->json(['ok'=>true]);
  });
 }

 public function batal(Request $r,string $id){
  if(!$this->internal($r))return $this->denied($r);
  return DB::transaction(function()use($r,$id){
   $d=DB::table('detail_online')->where('pesanan_id',$id)->lockForUpdate()->first();if(!$d)return Problem::tidakDitemukan($r,'Pesanan tidak ditemukan','Pesanan online tidak ditemukan.');
   if($d->status==='dibatalkan')return response()->json(['status'=>'dibatalkan']);
   if($d->status!=='menunggu_pembayaran')return Problem::konflik($r,'status-invalid','Status tidak valid','Pesanan tidak dapat dibatalkan.');
   DB::table('detail_online')->where('pesanan_id',$id)->update(['status'=>'dibatalkan','updated_at'=>now()]);
   $p=DB::table('checkout_online')->where('id',$id)->lockForUpdate()->first();if($p&&$p->hasil){$h=json_decode($p->hasil,true,512,JSON_THROW_ON_ERROR);$h['status']='dibatalkan';DB::table('checkout_online')->where('id',$id)->update(['hasil'=>json_encode($h),'updated_at'=>now()]);}
   DB::table('riwayat_online')->insert(['id'=>(string)Str::uuid(),'pesanan_id'=>$id,'status'=>'dibatalkan','created_at'=>now(),'updated_at'=>now()]);return response()->json(['status'=>'dibatalkan']);
  });
 }
}
