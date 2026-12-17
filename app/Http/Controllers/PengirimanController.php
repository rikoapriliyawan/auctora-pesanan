<?php

namespace App\Http\Controllers;

use App\Support\Problem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PengirimanController extends Controller
{
    private const NEXT = ['dibayar'=>'diproses', 'diproses'=>'dikemas', 'dikemas'=>'dikirim', 'dikirim'=>'selesai'];
    private const STATUS = ['menunggu_pembayaran','dibayar','diproses','dikemas','dikirim','selesai','dibatalkan'];

    private function query()
    {
        return DB::table('detail_online as d')->join('pesanan as p','p.id','=','d.pesanan_id')
            ->where('p.dibuat_oleh','toko-online');
    }

    private function riwayat(string $id)
    {
        return DB::table('riwayat_online')->where('pesanan_id',$id)
            ->orderBy('created_at')->orderByRaw("case status when 'menunggu_pembayaran' then 0 when 'dibayar' then 1 when 'diproses' then 2 when 'dikemas' then 3 when 'dikirim' then 4 when 'selesai' then 5 else 6 end")
            ->get(['status','created_at']);
    }

    private function tidakAda(Request $r)
    {
        return Problem::tidakDitemukan($r,'Pesanan tidak ditemukan','ID pesanan atau nomor WhatsApp tidak cocok, atau pesanan tidak ditemukan.');
    }

    private function normalWa(string $wa): string
    {
        return str_starts_with($wa,'0') ? '62'.substr($wa,1) : $wa;
    }

    public function lacak(Request $r)
    {
        $key=config('checkout.key');
        if (!is_string($key) || strlen($key)<32 || !hash_equals($key,(string)$r->header('X-Checkout-Key'))) {
            return Problem::buat($r,'unauthorized','Unauthorized',401,'Akses internal diperlukan.');
        }
        $d=$r->validate(['id'=>'required|uuid','nomor_wa'=>'required|regex:/^[0-9]{8,16}$/']);
        $p=$this->query()->where('p.id',$d['id'])->first(['p.id','d.nomor_wa','d.status','d.kurir','d.nomor_resi']);
        if (!$p || !hash_equals($this->normalWa($p->nomor_wa),$this->normalWa($d['nomor_wa']))) {
            return $this->tidakAda($r);
        }
        // Data pribadi, alamat dan nominal pembayaran tidak dikirim ke pelacak publik.
        unset($p->nomor_wa);
        return response()->json(['pesanan'=>$p,'riwayat'=>$this->riwayat($p->id)])->header('Cache-Control','no-store');
    }

    public function index(Request $r)
    {
        $d=$r->validate(['status'=>'nullable|in:'.implode(',',self::STATUS),'page'=>'nullable|integer|min:1|max:10000']);
        $q=$this->query();
        if (!empty($d['status'])) $q->where('d.status',$d['status']);
        $p=$q->orderByDesc('p.created_at')->orderBy('p.id')->simplePaginate(25,['p.id','p.nama_pelanggan','p.created_at','d.status','d.kurir','d.nomor_resi']);
        return response()->json(['data'=>$p->items(),'halaman'=>$p->currentPage(),'berikutnya'=>$p->hasMorePages()]);
    }

    public function show(Request $r,string $id)
    {
        $p=$this->query()->where('p.id',$id)->first(['p.id','p.nama_pelanggan','p.total','d.nomor_wa','d.alamat','d.kota','d.kurir','d.nomor_resi','d.status']);
        if (!$p) return $this->tidakAda($r);
        return response()->json(['pesanan'=>$p,'riwayat'=>$this->riwayat($id),'status_berikutnya'=>self::NEXT[$p->status]??null]);
    }

    public function update(Request $r,string $id)
    {
        $d=$r->validate(['status'=>'required|in:diproses,dikemas,dikirim,selesai','nomor_resi'=>'nullable|string|max:100|required_if:status,dikirim']);
        $resi=trim($d['nomor_resi']??'');
        if ($d['status']==='dikirim' && $resi==='') {
            throw \Illuminate\Validation\ValidationException::withMessages(['nomor_resi'=>'Nomor resi wajib diisi.']);
        }
        return DB::transaction(function () use ($r,$id,$d,$resi) {
            $p=DB::table('detail_online')->where('pesanan_id',$id)->lockForUpdate()->first();
            if (!$p || !DB::table('pesanan')->where('id',$id)->where('dibuat_oleh','toko-online')->exists()) return $this->tidakAda($r);
            if ($p->status===$d['status'] && ($d['status']!=='dikirim' || $p->nomor_resi===$resi)) {
                return response()->json(['status'=>$p->status,'duplikat'=>true]);
            }
            if ((self::NEXT[$p->status]??null)!==$d['status']) {
                return Problem::konflik($r,'status-invalid','Status tidak valid','Perubahan status harus mengikuti urutan pengiriman dan pembayaran harus dikonfirmasi.');
            }
            $ubah=['status'=>$d['status'],'updated_at'=>now()];
            if ($d['status']==='dikirim') $ubah['nomor_resi']=$resi;
            DB::table('detail_online')->where('pesanan_id',$id)->update($ubah);
            $checkout=DB::table('checkout_online')->where('id',$id)->lockForUpdate()->first();
            if ($checkout && $checkout->hasil) {
                $hasil=json_decode($checkout->hasil,true,512,JSON_THROW_ON_ERROR);
                $hasil['status']=$d['status'];
                DB::table('checkout_online')->where('id',$id)->update(['hasil'=>json_encode($hasil,JSON_THROW_ON_ERROR),'updated_at'=>now()]);
            }
            DB::table('riwayat_online')->insert(['id'=>(string)Str::uuid(),'pesanan_id'=>$id,'status'=>$d['status'],'created_at'=>now(),'updated_at'=>now()]);
            return response()->json(['status'=>$d['status']]);
        });
    }
}
