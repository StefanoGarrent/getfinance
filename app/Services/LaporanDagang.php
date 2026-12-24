<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Contact;
use App\Models\Item;
use App\Models\Jenis;
use App\Models\Tax;
use App\Models\Withholding;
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

    /**
     * PPN keluaran dan masukan per dokumen. Dokumen yang dibatalkan pada periode sesudahnya muncul sebagai pengurang di periode pembatalannya,
     * sehingga rekap masa yang sudah ditutup tidak berubah.
     */
    public function ppn(CarbonImmutable $dari, CarbonImmutable $sampai): array
    {
        $tarif = Tax::all()->keyBy('id');
        $baris = [];
        $total = [];
        foreach (Sisi::cases() as $sisi) {
            $baris[] = ['jenis' => 'judul', 'sel' => [$sisi->jual() ? 'PPN keluaran' : 'PPN masukan'], 'tingkat' => 0, 'url' => null];
            $jumlah = [0, 0, 0];
            foreach ($this->dokumenPajak($sisi, $dari, $sampai) as $r) {
                $t = $tarif[$r->tax_id];
                $dasar = $t->dasar(abs((int) $r->net)) * ($r->net < 0 ? -1 : 1);
                $angka = [(int) $r->net, $dasar, (int) $r->tax];
                $baris[] = $this->baris([$r->nomor, CarbonImmutable::parse($r->tanggal)->format('d/m/Y'), $r->name, $r->npwp, $t->name, ...$angka], route('dokumen.show', [Jenis::dari($sisi, $r->tahap)->slug(), $r->id]));
                $jumlah = array_map(fn ($a, $b) => $a + $b, $jumlah, $angka);
            }
            $baris[] = $this->total([$sisi->jual() ? 'Total keluaran' : 'Total masukan', null, null, null, null, ...$jumlah]);
            $total[$sisi->value] = $jumlah[2];
        }
        $selisih = $total['sales'] - $total['purchase'];
        $baris[] = $this->total([$selisih >= 0 ? 'PPN yang harus disetor' : 'PPN lebih bayar', null, null, null, null, null, null, abs($selisih)]);

        return ['judul' => 'Rekap PPN', 'periode' => tanggal($dari).' sampai '.tanggal($sampai), 'baris' => $baris, 'total' => $total + ['selisih' => $selisih],
            'kolom' => ['Nomor', 'Tanggal', 'Kontak', 'NPWP', 'Tarif', '#Nilai', '#Dasar pajak', '#PPN']];
    }

    /** PPh yang dipotong pelanggan (kredit pajak) dan yang kita potong dari pemasok (harus disetor). */
    public function pph(CarbonImmutable $dari, CarbonImmutable $sampai): array
    {
        $tarif = Withholding::all()->keyBy('id');
        [$a, $b] = [$dari->toDateString(), $sampai->toDateString()];
        $baris = [];
        $total = [];
        foreach (Sisi::cases() as $sisi) {
            $baris[] = ['jenis' => 'judul', 'sel' => [$sisi->jual() ? 'Dipotong pelanggan' : 'Dipotong dari pemasok, harus disetor'], 'tingkat' => 0, 'url' => null];
            $q = fn () => DB::table('payments as d')->join('contacts as c', 'c.id', '=', 'd.contact_id')->where('d.kind', $sisi->value)->where('d.withheld', '>', 0)->select('d.*', 'c.name', 'c.npwp');
            // Sama seperti rekap PPN: yang dibatalkan sesudah periodenya muncul sebagai pengurang di periode pembatalan.
            $isi = Sisa::aktif($q(), 'd', $sampai)->where('d.date', '>=', $a)->get()->map(fn ($r) => [$r, $r->date, 1])
                ->concat($q()->where('d.status', 'void')->where('d.date', '<', $a)->whereBetween('d.reversal_date', [$a, $b])->get()->map(fn ($r) => [$r, $r->reversal_date, -1]))->sortBy(fn ($r) => $r[1].$r[0]->number);
            $jumlah = 0;
            foreach ($isi as [$r, $tanggal, $tanda]) {
                $t = $tarif[$r->withholding_id];
                $baris[] = $this->baris([$r->number.($tanda < 0 ? '-BATAL' : ''), CarbonImmutable::parse($tanggal)->format('d/m/Y'), $r->name, $r->npwp, $t->name, $r->withholding_ref, $tanda * $t->dasar((int) $r->withheld), $tanda * (int) $r->withheld], route('dokumen.show', [Jenis::dari($sisi, 'bayar')->slug(), $r->id]));
                $jumlah += $tanda * (int) $r->withheld;
            }
            $baris[] = $this->total(['Total', null, null, null, null, null, null, $jumlah]);
            $total[$sisi->value] = $jumlah;
        }

        return ['judul' => 'Rekap PPh dipotong', 'periode' => tanggal($dari).' sampai '.tanggal($sampai), 'baris' => $baris, 'total' => $total, 'kolom' => ['Nomor', 'Tanggal', 'Kontak', 'NPWP', 'Jenis PPh', 'Bukti potong', '#Dasar pajak', '#PPh']];
    }

    private function dokumenPajak(Sisi $sisi, CarbonImmutable $dari, CarbonImmutable $sampai): Collection
    {
        // tahap => [query baris, tabel dokumen, kolom tarif, nilai sebelum pajak, pajak, tanda]
        $sumber = [
            'faktur' => [DB::table('invoice_lines as l')->join('invoices as d', 'd.id', '=', 'l.invoice_id'), 'l.tax_id', 'l.net', 'l.tax', 1],
            'retur' => [DB::table('trade_return_lines as l')->join('trade_returns as d', 'd.id', '=', 'l.trade_return_id')->join('invoice_lines as f', 'f.id', '=', 'l.invoice_line_id'), 'f.tax_id', 'l.net', 'l.tax', -1],
            'bayar' => [DB::table('payments as d'), 'd.deposit_tax_id', 'd.deposit - d.deposit_tax', 'd.deposit_tax', 1],
            'saldo' => [DB::table('settlement_lines as l')->join('settlements as d', 'd.id', '=', 'l.settlement_id')->join('payments as f', 'f.id', '=', 'l.payment_id'), 'f.deposit_tax_id', 'l.amount - l.tax', 'l.tax', -1],
            'kembali' => [DB::table('refund_lines as l')->join('refunds as d', 'd.id', '=', 'l.refund_id')->join('payments as f', 'f.id', '=', 'l.payment_id'), 'f.deposit_tax_id', 'l.amount - l.tax', 'l.tax', -1],
        ];
        $hasil = collect();
        foreach ($sumber as $tahap => [$q, $kolomTarif, $nilai, $pajak, $tanda]) {
            $q->join('contacts as c', 'c.id', '=', 'd.contact_id')->where('d.kind', $sisi->value)->whereNotNull($kolomTarif)->whereRaw("$pajak > 0")
                ->groupBy('d.id', 'd.number', 'd.date', 'd.reversal_date', 'c.name', 'c.npwp', $kolomTarif)
                ->selectRaw("d.id, d.number, d.date, d.reversal_date, c.name, c.npwp, $kolomTarif as tax_id, SUM($nilai) as net, SUM($pajak) as tax");
            $rapikan = fn (string $kolomTanggal, int $arah, string $akhiran) => fn ($r) => (object) ['tahap' => $tahap, 'id' => $r->id, 'nomor' => $r->number.$akhiran, 'tanggal' => $r->$kolomTanggal,
                'name' => $r->name, 'npwp' => $r->npwp, 'tax_id' => $r->tax_id, 'net' => $arah * (int) $r->net, 'tax' => $arah * (int) $r->tax];
            $hasil = $hasil->concat(Sisa::aktif(clone $q, 'd', $sampai)->where('d.date', '>=', $dari->toDateString())->get()->map($rapikan('date', $tanda, '')))
                ->concat((clone $q)->where('d.status', 'void')->where('d.date', '<', $dari->toDateString())->whereBetween('d.reversal_date', [$dari->toDateString(), $sampai->toDateString()])->get()->map($rapikan('reversal_date', -$tanda, '-BATAL')));
        }

        return $hasil->sortBy([['tanggal', 'asc'], ['nomor', 'asc']])->values();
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
