<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\OrderLine;
use App\Models\ShipmentLine;
use App\Support\Kuantitas;
use App\Support\Sisi;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Semua sisa jual beli, dihitung dari dokumen yang berlaku.
 * Dengan tanggal, dokumen batal tetap dihitung sampai tanggal baliknya, sehingga laporan lama tidak berubah.
 */
class Sisa
{
    /** Batasi ke dokumen yang berlaku sekarang, atau yang berlaku pada tanggal tertentu. */
    public static function aktif(Builder $q, string $tabel, ?CarbonInterface $per = null): Builder
    {
        return $per === null ? $q->where("$tabel.status", 'posted')
            : $q->where("$tabel.date", '<=', $per->toDateString())->where(fn ($q) => $q->where("$tabel.status", 'posted')
                ->orWhere(fn ($q) => $q->where("$tabel.status", 'void')->where("$tabel.reversal_date", '>', $per->toDateString())));
    }

    /** Jumlah satu kolom baris dari dokumen berlaku, per baris asalnya. @return Collection<int, string> */
    private static function pakai(string $dokumen, string $kolomAsal, array $id, string $kolom = 'qty'): Collection
    {
        return self::aktif(DB::table($dokumen.'_lines as l')->join($dokumen.'s as d', 'd.id', '=', "l.{$dokumen}_id"), 'd')
            ->whereIn("l.$kolomAsal", $id)->groupBy("l.$kolomAsal")->selectRaw("l.$kolomAsal as asal, SUM(l.$kolom) as n")->pluck('n', 'asal');
    }

    /**
     * Sisa baris pesanan. Barang yang diretur sebelum difakturkan bisa dikirim lagi.
     *
     * @param  Collection<int, OrderLine>  $baris
     * @return Collection<int, int> id => sisa jumlah
     */
    public static function pesanan(Collection $baris): Collection
    {
        $id = $baris->pluck('id')->all();
        $kirim = self::pakai('shipment', 'order_line_id', $id);
        $faktur = self::pakai('invoice', 'order_line_id', $id);
        $retur = self::aktif(DB::table('trade_return_lines as l')->join('trade_returns as d', 'd.id', '=', 'l.trade_return_id'), 'd')
            ->join('shipment_lines as s', 's.id', '=', 'l.shipment_line_id')->whereIn('s.order_line_id', $id)
            ->groupBy('s.order_line_id')->selectRaw('s.order_line_id as asal, SUM(l.qty) as n')->pluck('n', 'asal');

        return $baris->mapWithKeys(fn ($b) => [$b->id => Kuantitas::int($b->qty) - Kuantitas::int($kirim[$b->id] ?? 0) - Kuantitas::int($faktur[$b->id] ?? 0) + Kuantitas::int($retur[$b->id] ?? 0)]);
    }

    /** Nilai pesanan yang belum diterima, untuk menilai penerimaan terakhir. */
    public static function nilaiPesanan(OrderLine $b): int
    {
        $retur = self::aktif(DB::table('trade_return_lines as l')->join('trade_returns as d', 'd.id', '=', 'l.trade_return_id'), 'd')
            ->join('shipment_lines as s', 's.id', '=', 'l.shipment_line_id')->where('s.order_line_id', $b->id)->sum('l.cost');

        return max(0, $b->net - (int) (self::pakai('shipment', 'order_line_id', [$b->id], 'value')[$b->id] ?? 0)
            - (int) (self::pakai('invoice', 'order_line_id', [$b->id], 'net')[$b->id] ?? 0) + (int) $retur);
    }

    /**
     * Sisa baris pengiriman atau penerimaan yang belum difakturkan atau diretur.
     *
     * @param  Collection<int, ShipmentLine>  $baris
     * @return Collection<int, array{0: int, 1: int}> id => [sisa jumlah, sisa nilai]
     */
    public static function kiriman(Collection $baris): Collection
    {
        $id = $baris->pluck('id')->all();
        [$fq, $fc] = [self::pakai('invoice', 'shipment_line_id', $id), self::pakai('invoice', 'shipment_line_id', $id, 'cost')];
        [$rq, $rc] = [self::pakai('trade_return', 'shipment_line_id', $id), self::pakai('trade_return', 'shipment_line_id', $id, 'cost')];

        return $baris->mapWithKeys(fn ($b) => [$b->id => [
            Kuantitas::int($b->qty) - Kuantitas::int($fq[$b->id] ?? 0) - Kuantitas::int($rq[$b->id] ?? 0),
            $b->value - (int) ($fc[$b->id] ?? 0) - (int) ($rc[$b->id] ?? 0),
        ]]);
    }

    /**
     * Sisa baris faktur yang belum diretur.
     *
     * @param  Collection<int, InvoiceLine>  $baris
     * @return Collection<int, array{0: int, 1: int, 2: int, 3: int}> id => [sisa jumlah, sisa nilai bersih, sisa HPP, sisa pajak]
     */
    public static function barisFaktur(Collection $baris): Collection
    {
        $id = $baris->pluck('id')->all();
        [$q, $n, $c, $p] = array_map(fn ($kolom) => self::pakai('trade_return', 'invoice_line_id', $id, $kolom), ['qty', 'net', 'cost', 'tax']);

        return $baris->mapWithKeys(fn ($b) => [$b->id => [Kuantitas::int($b->qty) - Kuantitas::int($q[$b->id] ?? 0), $b->net - (int) ($n[$b->id] ?? 0), $b->cost - (int) ($c[$b->id] ?? 0), $b->tax - (int) ($p[$b->id] ?? 0)]]);
    }

    /** Faktur berlaku beserta sisa tagihannya di kolom `sisa`. */
    public static function tagihan(?Sisi $sisi = null, ?CarbonInterface $per = null): Builder
    {
        $jumlah = fn (Builder $q) => self::aktif($q, 'd', $per);

        $bayar = $jumlah(DB::table('payment_lines as l')->join('payments as d', 'd.id', '=', 'l.payment_id'))->groupBy('l.invoice_id')->selectRaw('l.invoice_id, SUM(l.amount + l.discount + l.withheld) as n');
        $saldo = $jumlah(DB::table('settlements as d'))->groupBy('d.invoice_id')->selectRaw('d.invoice_id, SUM(d.total) as n');
        $retur = $jumlah(DB::table('trade_returns as d'))->whereNotNull('d.invoice_id')->groupBy('d.invoice_id')->selectRaw('d.invoice_id, SUM(d.applied) as n');

        return self::aktif(DB::table('invoices as i'), 'i', $per)->when($sisi, fn ($q) => $q->where('i.kind', $sisi->value))
            ->leftJoinSub($bayar, 'b', 'b.invoice_id', '=', 'i.id')->leftJoinSub($saldo, 's', 's.invoice_id', '=', 'i.id')->leftJoinSub($retur, 'r', 'r.invoice_id', '=', 'i.id')
            ->selectRaw('i.id, i.kind, i.contact_id, i.number, i.reference, i.date, i.due_date, i.total, CAST(i.total AS SIGNED) - COALESCE(b.n, 0) - COALESCE(s.n, 0) - COALESCE(r.n, 0) as sisa');
    }

    /** @param  array<int, int>  $id  @return Collection<int, int> id faktur => sisa tagihan */
    public static function faktur(array $id): Collection
    {
        return self::tagihan()->whereIn('i.id', $id)->get()->mapWithKeys(fn ($r) => [$r->id => (int) $r->sisa]);
    }

    public static function satuFaktur(Invoice $faktur): int
    {
        return self::faktur([$faktur->id])[$faktur->id] ?? 0;
    }

    /**
     * Uang muka dan saldo kredit retur beserta sisanya.
     *
     * @return Collection<int, object{jenis: string, id: int, kind: string, contact_id: int, number: string, date: string, total: int, sisa: int, pajak: int, sisa_pajak: int}>
     */
    public static function saldo(?Sisi $sisi = null, ?int $kontak = null, ?CarbonInterface $per = null): Collection
    {
        $sumber = function (string $jenis, string $tabel, string $kolom) use ($sisi, $kontak, $per) {
            $q = self::aktif(DB::table("$tabel as d"), 'd', $per)->where("d.$kolom", '>', 0)
                ->when($sisi, fn ($q) => $q->where('d.kind', $sisi->value))->when($kontak, fn ($q) => $q->where('d.contact_id', $kontak))
                ->selectRaw("? as jenis, d.id, d.kind, d.contact_id, d.number, d.date, d.$kolom as total", [$jenis]);
            foreach (['settlement', 'refund'] as $n => $pakai) {
                $q->leftJoinSub(self::aktif(DB::table($pakai.'_lines as l')->join($pakai.'s as p', 'p.id', '=', "l.{$pakai}_id"), 'p', $per)
                    ->whereNotNull("l.{$jenis}_id")->groupBy("l.{$jenis}_id")->selectRaw("l.{$jenis}_id as asal, SUM(l.amount) as n, SUM(l.tax) as t"), "p$n", "p$n.asal", '=', 'd.id');
            }

            return $q->selectRaw("CAST(d.$kolom AS SIGNED) - COALESCE(p0.n, 0) - COALESCE(p1.n, 0) as sisa")
                ->selectRaw($jenis === 'payment' ? 'd.deposit_tax as pajak, CAST(d.deposit_tax AS SIGNED) - COALESCE(p0.t, 0) - COALESCE(p1.t, 0) as sisa_pajak' : '0 as pajak, 0 as sisa_pajak')->get();
        };

        return $sumber('payment', 'payments', 'deposit')->concat($sumber('trade_return', 'trade_returns', 'credit'))
            ->each(function ($r) {
                $r->sisa = (int) $r->sisa;
                $r->total = (int) $r->total;
                $r->pajak = (int) $r->pajak;
                $r->sisa_pajak = (int) $r->sisa_pajak;
            })->sortBy('date')->values();
    }
}
