<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Setting;
use App\Services\Csv;
use App\Services\Laporan;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LaporanController extends Controller
{
    public const DAFTAR = [
        'neraca' => ['Neraca', 'Posisi aset, kewajiban, dan ekuitas pada satu tanggal.'],
        'laba-rugi' => ['Laba rugi', 'Pendapatan, beban, dan laba selama satu periode.'],
        'arus-kas' => ['Arus kas', 'Dari mana uang masuk dan ke mana keluarnya.'],
        'neraca-saldo' => ['Neraca saldo', 'Saldo awal, mutasi, dan saldo akhir semua akun.'],
        'buku-besar' => ['Buku besar', 'Rincian transaksi satu akun, termasuk mutasi kas dan bank.'],
        'jurnal' => ['Jurnal', 'Semua jurnal menurut tanggal.'],
    ];

    public function __construct(private Laporan $laporan) {}

    public function index(): View
    {
        return view('laporan.index', ['reports' => self::DAFTAR]);
    }

    public function show(Request $request, string $nama): View
    {
        [$isi, $saringan] = $this->hitung($request, $nama);

        return view('laporan.show', ['name' => $nama, 'report' => $isi] + $saringan);
    }

    public function print(Request $request, string $nama): View
    {
        return view('laporan.cetak', ['report' => $this->hitung($request, $nama)[0], 'company' => Setting::company()]);
    }

    public function csv(Request $request, string $nama, Csv $csv): StreamedResponse
    {
        [$isi] = $this->hitung($request, $nama);

        return $csv->download($nama, [$isi['judul'], $isi['periode']], (function () use ($isi) {
            yield array_map(fn (string $k) => ltrim($k, '#'), $isi['kolom']);
            foreach ($isi['baris'] as $baris) {
                yield $baris['sel'];
            }
        })());
    }

    /** @return array{0: array, 1: array} */
    private function hitung(Request $request, string $nama): array
    {
        abort_unless(isset(self::DAFTAR[$nama]), 404);
        $sampai = $this->tanggal($request, 'to') ?? today()->toImmutable();
        $dari = $this->tanggal($request, 'from') ?? $sampai->startOfMonth();
        if ($dari->gt($sampai)) {
            [$dari, $sampai] = [$sampai, $dari];
        }
        $saringan = ['from' => $dari, 'to' => $sampai, 'accounts' => null, 'account' => null];

        if ($nama === 'buku-besar') {
            $semua = Account::where('is_postable', true)->orderBy('code')->get();
            $id = $this->teks($request, 'account_id');
            $akun = $id === '' ? $semua->firstOrFail() : ($semua->firstWhere('id', (int) $id) ?? abort(404));

            return [$this->laporan->bukuBesar($akun, $dari, $sampai), ['accounts' => $semua, 'account' => $akun] + $saringan];
        }

        return [match ($nama) {
            'neraca' => $this->laporan->neraca($sampai),
            'laba-rugi' => $this->laporan->labaRugi($dari, $sampai),
            'arus-kas' => $this->laporan->arusKas($dari, $sampai),
            'neraca-saldo' => $this->laporan->neracaSaldo($dari, $sampai),
            'jurnal' => $this->laporan->jurnalUmum($dari, $sampai),
        }, $saringan];
    }
}
