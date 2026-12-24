<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Depreciation;
use App\Models\Period;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AsetTetap
{
    public function __construct(private ProsesDokumen $proses) {}

    /** Penyusutan yang berlaku per aset. @param array<int, int> $id @return Collection<int, int> */
    public static function disusutkan(array $id, ?CarbonInterface $per = null): Collection
    {
        return Sisa::aktif(DB::table('depreciation_lines as l')->join('depreciations as d', 'd.id', '=', 'l.depreciation_id'), 'd', $per)
            ->whereIn('l.asset_id', $id)->groupBy('l.asset_id')->selectRaw('l.asset_id, SUM(l.amount) as n')->pluck('n', 'asset_id')->map(fn ($n) => (int) $n);
    }

    /** Yang perlu disusutkan sampai akhir bulan itu, termasuk bulan yang terlewat. @return Collection<int, object{aset: Asset, jumlah: int}> */
    public static function hitung(CarbonInterface $bulan): Collection
    {
        $aset = Asset::posted()->where('life_months', '>', 0)->where('starts_on', '<=', $bulan->toDateString())
            ->whereNotIn('id', DB::table('asset_disposals')->where('status', 'posted')->select('asset_id'))->orderBy('id')->get();
        $sudah = self::disusutkan($aset->pluck('id')->all());

        return $aset->map(fn ($a) => (object) ['aset' => $a, 'jumlah' => $a->seharusnya($bulan) - ($sudah[$a->id] ?? 0)])->filter(fn ($h) => $h->jumlah > 0)->values();
    }

    /** Akhir bulan pertama yang masih perlu disusutkan dan bisa dicatat, atau null. */
    public static function berikutnya(): ?CarbonImmutable
    {
        $mulai = Setting::startDate();
        $awal = Asset::posted()->where('life_months', '>', 0)->min('starts_on');
        if (! $mulai || ! $awal) {
            return null;
        }
        $bulan = CarbonImmutable::parse($awal)->max($mulai)->startOfMonth();
        if ($tutup = Period::lastClosed()) {
            $bulan = $bulan->max(CarbonImmutable::createFromFormat('!Y-m', $tutup)->addMonth());
        }
        for (; $bulan->endOfMonth()->startOfDay()->lte(today()); $bulan = $bulan->addMonth()) {
            if (self::hitung($bulan->endOfMonth())->isNotEmpty()) {
                return $bulan->endOfMonth()->startOfDay();
            }
        }

        return null;
    }

    /** Catat semua bulan yang sudah berakhir. @return array<int, string> nomor dokumennya */
    public function otomatis(User $oleh): array
    {
        $nomor = [];
        while (count($nomor) < 120 && $bulan = self::berikutnya()) {
            $nomor[] = DB::transaction(function () use ($bulan, $oleh) {
                $d = Depreciation::create(['date' => $bulan->toDateString(), 'status' => 'draft', 'memo' => 'Penyusutan '.$bulan->translatedFormat('F Y'), 'created_by' => $oleh->id]);
                $this->proses->berlakukan($d, $oleh);

                return $d->refresh()->number;
            });
        }

        return $nomor;
    }

    /** Dipanggil setiap malam. Tidak berbuat apa-apa jika belum dinyalakan. */
    public function malam(): array
    {
        $oleh = User::find(Setting::find('susut_otomatis')?->value);
        if (! $oleh) {
            return [];
        }
        try {
            return $this->otomatis($oleh);
        } catch (ValidationException $e) {
            return ['Penyusutan otomatis gagal: '.$e->validator->errors()->first()];
        }
    }

    /** Daftar aset pada satu tanggal, beserta perbandingannya dengan buku besar. */
    public function daftar(CarbonImmutable $per, Laporan $laporan): array
    {
        $aset = Asset::posted()->with('assetAccount')->where('acquired_on', '<=', $per->toDateString())
            ->whereNotIn('id', Sisa::aktif(DB::table('asset_disposals as d'), 'd', $per)->select('d.asset_id'))->orderBy('acquired_on')->orderBy('id')->get();
        $susut = self::disusutkan($aset->pluck('id')->all(), $per);
        $baris = [];
        $jumlah = [0, 0, 0];
        $daftar = [];
        foreach ($aset->groupBy('asset_account_id')->sortBy(fn ($a) => $a->first()->assetAccount->code) as $isi) {
            $baris[] = ['jenis' => 'judul', 'sel' => [$isi->first()->assetAccount->label()], 'tingkat' => 0, 'url' => null];
            $sub = [0, 0, 0];
            foreach ($isi as $a) {
                $akumulasi = $a->opening_accumulated + ($susut[$a->id] ?? 0);
                $angka = [$a->cost, $akumulasi, $a->cost - $akumulasi];
                $baris[] = ['jenis' => 'baris', 'sel' => [$a->name, $a->number, $a->acquired_on->format('d/m/Y'), $a->location, $a->life_months ?: null, ...$angka], 'tingkat' => 1, 'url' => route('dokumen.show', ['aset', $a->id])];
                $sub = array_map(fn ($x, $y) => $x + $y, $sub, $angka);
                $daftar[$a->asset_account_id] = ($daftar[$a->asset_account_id] ?? 0) + $a->cost;
                if ($a->accumulated_account_id) {
                    $daftar[$a->accumulated_account_id] = ($daftar[$a->accumulated_account_id] ?? 0) - $akumulasi;
                }
            }
            $baris[] = ['jenis' => 'total', 'sel' => ['Total', null, null, null, null, ...$sub], 'tingkat' => 0, 'url' => null];
            $jumlah = array_map(fn ($x, $y) => $x + $y, $jumlah, $sub);
        }
        if ($baris !== []) {
            $baris[] = ['jenis' => 'total', 'sel' => ['Total semua aset', null, null, null, null, ...$jumlah], 'tingkat' => 0, 'url' => null];
        }

        $beda = [];
        $saldo = $laporan->saldoSemua($per);
        foreach (Account::where('group', 'aset_tetap')->where('is_postable', true)->orderBy('code')->get() as $akun) {
            $buku = $saldo[$akun->id];
            if ($buku !== ($daftar[$akun->id] ?? 0)) {
                $beda[] = "{$akun->label()}: di buku besar ".rupiah($buku).', di daftar aset '.rupiah($daftar[$akun->id] ?? 0).'.';
            }
        }

        return ['judul' => 'Daftar aset tetap', 'periode' => 'Per '.tanggal($per), 'baris' => $baris, 'total' => $jumlah, 'catatan' => $beda,
            'kolom' => ['Aset', 'Nomor', 'Diperoleh', 'Lokasi', '~Umur (bulan)', '#Harga perolehan', '#Akumulasi', '#Nilai buku']];
    }
}
