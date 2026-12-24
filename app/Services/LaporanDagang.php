<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Contact;
use App\Models\Item;
use App\Models\Jenis;
use App\Support\Kuantitas;
use App\Support\Sisi;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Laporan piutang, utang, penjualan, dan pembelian, dengan bentuk yang sama seperti App\Services\Laporan. */
class LaporanDagang
{
    /** Sisa tagihan menurut lama lewat jatuh tempo. Totalnya sama dengan akun piutang atau utang. */
    public function umur(Sisi $sisi, CarbonImmutable $per): array
    {
        $faktur = Sisa::tagihan($sisi, $per)->get()->filter(fn ($f) => (int) $f->sisa !== 0)->groupBy('contact_id');
        $kredit = Sisa::saldo($sisi, null, $per)->where('jenis', 'trade_return')->groupBy('contact_id')->map(fn ($s) => $s->sum('sisa'));
        $total = array_fill(0, 7, 0);
        $baris = [];
        foreach (Contact::whereIn('id', $faktur->keys()->merge($kredit->filter()->keys()))->orderBy('name')->get() as $k) {
            $kolom = array_fill(0, 7, 0);
            foreach ($faktur[$k->id] ?? [] as $f) {
                $lewat = (int) CarbonImmutable::parse($f->due_date)->diffInDays($per, false);
                $kolom[match (true) {
                    $lewat <= 0 => 0, $lewat <= 30 => 1, $lewat <= 60 => 2, $lewat <= 90 => 3, default => 4
                }] += (int) $f->sisa;
            }
            $kolom[5] = -($kredit[$k->id] ?? 0);
            $kolom[6] = array_sum(array_slice($kolom, 0, 6));
            $baris[] = $this->baris([$k->name, ...$kolom], $this->tautanKartu($sisi, $k->id, null, $per));
            $total = array_map(fn ($a, $b) => $a + $b, $total, $kolom);
        }
        $baris[] = $this->total(['Total', ...$total]);

        return ['judul' => $sisi->jual() ? 'Umur piutang' : 'Umur utang', 'periode' => 'Per '.tanggal($per), 'baris' => $baris, 'total' => $total[6],
            'kolom' => [$sisi->kontak(), '#Belum jatuh tempo', '#1-30 hari', '#31-60 hari', '#61-90 hari', '#Lebih 90 hari', '#Kredit retur', '#Total']];
    }

    /** Semua yang menambah dan mengurangi piutang atau utang satu kontak, langsung dari jurnal. */
    public function kartu(Sisi $sisi, ?Contact $kontak, CarbonImmutable $dari, CarbonImmutable $sampai): array
    {
        $kosong = ['judul' => ($sisi->jual() ? 'Kartu piutang' : 'Kartu utang').($kontak ? ' '.$kontak->name : ''), 'periode' => tanggal($dari).' sampai '.tanggal($sampai),
            'kolom' => ['Tanggal', 'Nomor', 'Keterangan', '#Bertambah', '#Berkurang', '#Sisa'], 'baris' => []];
        if (! $kontak) {
            return $kosong;
        }

        [$tambah, $kurang] = $sisi->jual() ? ['l.debit', 'l.credit'] : ['l.credit', 'l.debit'];
        $q = fn () => DB::table('journal_lines as l')->join('journals as j', 'j.id', '=', 'l.journal_id')->where('l.account_id', Account::system($sisi->tagihan())->id)
            ->where(function (Builder $q) use ($sisi, $kontak) {
                foreach (Jenis::cases() as $j) {
                    if ($j->sisi() === $sisi && $j->tahap() !== 'pesanan') {
                        $q->orWhere(fn ($q) => $q->where('j.source_type', $j->value)->whereIn('j.source_id', DB::table((new ($j->model()))->getTable())->where('contact_id', $kontak->id)->select('id')));
                    }
                }
            });
        $sisa = (int) $q()->where('j.date', '<', $dari->toDateString())->sum(DB::raw("CAST($tambah AS SIGNED) - CAST($kurang AS SIGNED)"));
        $baris = [$this->baris([null, null, 'Saldo awal', null, null, $sisa])];
        $t = $k = 0;
        foreach ($q()->whereBetween('j.date', [$dari->toDateString(), $sampai->toDateString()])->orderBy('j.date')->orderBy('j.id')
            ->selectRaw("j.date, j.number, j.memo, j.source_type, j.source_id, $tambah as tambah, $kurang as kurang")->get() as $r) {
            $sisa += $r->tambah - $r->kurang;
            $t += $r->tambah;
            $k += $r->kurang;
            $jenis = Jenis::from($r->source_type);
            $baris[] = $this->baris([CarbonImmutable::parse($r->date)->format('d/m/Y'), $r->number, $jenis->nama().($r->memo ? ', '.$r->memo : ''), (int) $r->tambah, (int) $r->kurang, $sisa], route('dokumen.show', [$jenis->slug(), $r->source_id]));
        }
        $baris[] = $this->total([null, null, 'Total dan sisa akhir', $t, $k, $sisa]);

        return ['baris' => $baris, 'total' => $sisa] + $kosong;
    }

    public function perKontak(Sisi $sisi, CarbonImmutable $dari, CarbonImmutable $sampai, bool $hpp): array
    {
        [$faktur, $retur] = $this->gerak($sisi, $dari, $sampai, 'd.contact_id');
        $nama = Contact::whereIn('id', $faktur->keys()->merge($retur->keys()))->orderBy('name')->pluck('name', 'id');

        return $this->susun($sisi, 'kontak', $dari, $sampai, $hpp, $nama, $faktur, $retur, fn ($id) => [], fn ($id) => $this->tautanKartu($sisi, $id, $dari, $sampai));
    }

    public function perBarang(Sisi $sisi, CarbonImmutable $dari, CarbonImmutable $sampai, bool $hpp): array
    {
        [$faktur, $retur] = $this->gerak($sisi, $dari, $sampai, 'COALESCE(l.item_id, 0)');
        $barang = Item::whereIn('id', $faktur->keys()->merge($retur->keys()))->orderBy('name')->get()->keyBy('id');
        $nama = $barang->map(fn ($b) => $b->label());
        if (isset($faktur[0]) || isset($retur[0])) {
            $nama[0] = 'Tanpa barang';
        }

        return $this->susun($sisi, 'barang', $dari, $sampai, $hpp, $nama, $faktur, $retur, fn ($id) => $id === 0 ? [null, null]
            : [Kuantitas::desimal(Kuantitas::int($faktur[$id]->qty ?? 0) - Kuantitas::int($retur[$id]->qty ?? 0)), $barang[$id]->unit], fn ($id) => null);
    }

    /** @return array{0: Collection, 1: Collection} jumlah faktur dan retur per kunci */
    private function gerak(Sisi $sisi, CarbonImmutable $dari, CarbonImmutable $sampai, string $kunci): array
    {
        $ambil = fn (Builder $q) => Sisa::aktif($q, 'd', $sampai)->where('d.kind', $sisi->value)->where('d.date', '>=', $dari->toDateString())->groupByRaw($kunci)
            ->selectRaw("$kunci as kunci, SUM(l.base_qty) as qty, SUM(l.net) as net, SUM(l.cost) as cost, COUNT(DISTINCT d.id) as n")->get()->keyBy('kunci');

        return [
            $ambil(DB::table('invoice_lines as l')->join('invoices as d', 'd.id', '=', 'l.invoice_id')->where('d.is_opening', false)),
            $ambil(DB::table('trade_return_lines as l')->join('trade_returns as d', 'd.id', '=', 'l.trade_return_id')->whereNotNull('d.invoice_id')),
        ];
    }

    private function susun(Sisi $sisi, string $menurut, CarbonImmutable $dari, CarbonImmutable $sampai, bool $hpp, Collection $nama, Collection $faktur, Collection $retur, callable $tambahan, callable $url): array
    {
        $jual = $sisi->jual();
        $laba = $jual && $hpp;
        $kolom = [$menurut === 'kontak' ? $sisi->kontak() : 'Barang', ...($menurut === 'barang' ? ['~Jumlah', 'Satuan'] : []), $jual ? '#Penjualan' : '#Pembelian', '#Retur', '#Bersih', ...($laba ? ['#HPP', '#Laba kotor'] : [])];
        $total = array_fill(0, $laba ? 5 : 3, 0);
        $baris = [];
        foreach ($nama as $id => $teks) {
            [$f, $r] = [$faktur[$id] ?? null, $retur[$id] ?? null];
            $bersih = (int) ($f->net ?? 0) - (int) ($r->net ?? 0);
            $biaya = (int) ($f->cost ?? 0) - (int) ($r->cost ?? 0);
            $angka = [(int) ($f->net ?? 0), (int) ($r->net ?? 0), $bersih, ...($laba ? [$biaya, $bersih - $biaya] : [])];
            $baris[] = $this->baris([$teks, ...$tambahan($id), ...$angka], $url($id));
            $total = array_map(fn ($a, $b) => $a + $b, $total, $angka);
        }
        $baris[] = $this->total(['Total', ...($menurut === 'barang' ? [null, null] : []), ...$total]);

        return ['judul' => ($jual ? 'Penjualan' : 'Pembelian').' per '.($menurut === 'kontak' ? mb_strtolower($sisi->kontak()) : 'barang'), 'periode' => tanggal($dari).' sampai '.tanggal($sampai), 'kolom' => $kolom, 'baris' => $baris, 'total' => $total];
    }

    private function tautanKartu(Sisi $sisi, int $kontak, ?CarbonImmutable $dari, CarbonImmutable $sampai): string
    {
        return route('laporan', [$sisi->jual() ? 'kartu-piutang' : 'kartu-utang', 'contact_id' => $kontak, 'from' => ($dari ?? $sampai->startOfYear())->toDateString(), 'to' => $sampai->toDateString()]);
    }

    private function baris(array $sel, ?string $url = null): array
    {
        return ['jenis' => 'baris', 'sel' => $sel, 'tingkat' => 0, 'url' => $url];
    }

    private function total(array $sel): array
    {
        return ['jenis' => 'total', 'sel' => $sel, 'tingkat' => 0, 'url' => null];
    }
}
