<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Contact;
use App\Models\Item;
use App\Models\JournalLine;
use App\Models\Setting;
use App\Models\Warehouse;
use App\Services\AsetTetap;
use App\Services\Laporan;
use App\Services\LaporanDagang;
use App\Services\LaporanStok;
use App\Services\Unduhan;
use App\Services\Xlsx;
use App\Support\Sisi;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LaporanController extends Controller
{
    /** alamat => [nama, penjelasan, kemampuan, saringan] */
    public const DAFTAR = [
        'neraca' => ['Neraca', 'Posisi aset, kewajiban, dan ekuitas pada satu tanggal.', 'lihat-pembukuan', ['per', 'banding']],
        'laba-rugi' => ['Laba rugi', 'Pendapatan, beban, dan laba selama satu periode.', 'lihat-pembukuan', ['banding']],
        'arus-kas' => ['Arus kas', 'Dari mana uang masuk dan ke mana keluarnya.', 'lihat-pembukuan', []],
        'neraca-saldo' => ['Neraca saldo', 'Saldo awal, mutasi, dan saldo akhir semua akun.', 'lihat-pembukuan', []],
        'buku-besar' => ['Buku besar', 'Rincian transaksi satu akun, termasuk mutasi kas dan bank.', 'lihat-pembukuan', ['akun']],
        'riwayat-bank' => ['Riwayat bank', 'Uang masuk dan keluar setiap rekening, dengan saldo berjalan.', 'lihat-pembukuan', ['rekening']],
        'jurnal' => ['Jurnal', 'Semua jurnal menurut tanggal.', 'lihat-pembukuan', []],
        'anggaran' => ['Anggaran dan realisasi', 'Pendapatan dan beban dibanding anggarannya.', 'lihat-pembukuan', []],
        'daftar-aset' => ['Daftar aset tetap', 'Harga perolehan, akumulasi penyusutan, dan nilai buku setiap aset.', 'lihat-pembukuan', ['per']],
        'umur-piutang' => ['Umur piutang', 'Tagihan pelanggan yang belum lunas menurut lama lewat jatuh tempo.', 'lihat-penjualan', ['per']],
        'kartu-piutang' => ['Kartu piutang', 'Faktur, pembayaran, dan retur satu pelanggan.', 'lihat-penjualan', ['pelanggan']],
        'penjualan-pelanggan' => ['Penjualan per pelanggan', 'Penjualan dan retur setiap pelanggan.', 'lihat-penjualan', []],
        'penjualan-barang' => ['Penjualan per barang', 'Jumlah dan nilai terjual setiap barang.', 'lihat-penjualan', []],
        'umur-utang' => ['Umur utang', 'Tagihan pemasok yang belum dibayar menurut lama lewat jatuh tempo.', 'lihat-pembelian', ['per']],
        'kartu-utang' => ['Kartu utang', 'Faktur, pembayaran, dan retur satu pemasok.', 'lihat-pembelian', ['pemasok']],
        'pembelian-pemasok' => ['Pembelian per pemasok', 'Pembelian dan retur setiap pemasok.', 'lihat-pembelian', []],
        'pembelian-barang' => ['Pembelian per barang', 'Jumlah dan nilai pembelian setiap barang.', 'lihat-pembelian', []],
        'rekap-ppn' => ['Rekap PPN', 'PPN keluaran dan masukan setiap dokumen, serta selisihnya.', 'lihat-pembukuan', []],
        'rekap-pph' => ['Rekap PPh dipotong', 'PPh yang dipotong pelanggan dan yang dipotong dari pemasok.', 'lihat-pembukuan', []],
        'kartu-stok' => ['Kartu stok', 'Barang masuk, keluar, dan sisanya, satu per satu.', 'lihat-stok', ['barang', 'gudang']],
        'stok-gudang' => ['Stok per gudang', 'Jumlah setiap barang di setiap gudang.', 'lihat-stok', ['per']],
        'nilai-persediaan' => ['Nilai persediaan', 'Jumlah, HPP rata-rata, dan nilai setiap barang.', 'lihat-hpp', ['per', 'gudang']],
    ];

    private const BANDING = [
        'neraca' => ['sebelumnya' => 'Akhir bulan sebelumnya', 'tahun' => 'Tahun sebelumnya'],
        'laba-rugi' => ['sebelumnya' => 'Periode sebelumnya', 'tahun' => 'Tahun sebelumnya', 'bulanan' => 'Rinci per bulan'],
    ];

    public function __construct(private Laporan $laporan, private LaporanStok $stok, private LaporanDagang $dagang) {}

    public function index(Request $request): View
    {
        return view('laporan.index', ['groups' => collect(self::DAFTAR)->filter(fn ($l) => $request->user()->can($l[2]))
            ->groupBy(fn ($l, $nama) => match (true) {
                in_array($nama, ['kartu-stok', 'stok-gudang', 'nilai-persediaan'], true) => 'Persediaan',
                $l[2] === 'lihat-penjualan' => 'Penjualan dan piutang',
                $l[2] === 'lihat-pembelian' => 'Pembelian dan utang',
                default => 'Keuangan',
            }, preserveKeys: true)]);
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

    public function csv(Request $request, string $nama, Unduhan $unduh): StreamedResponse
    {
        [$isi] = $this->hitung($request, $nama);
        if ($unduh->excel()) {
            return app(Xlsx::class)->laporan($nama, $isi, Setting::company()['company_name'] ?: 'Get Finance');
        }

        return $unduh->download($nama, [$isi['judul'], $isi['periode']], (function () use ($isi) {
            yield array_map(fn (string $k) => ltrim($k, '#~'), $isi['kolom']);
            foreach ($isi['baris'] as $baris) {
                yield array_map(fn ($sel, $i) => $sel !== null && ($isi['kolom'][$i][0] ?? '') === '~' ? (float) $sel : $sel, $baris['sel'], array_keys($baris['sel']));
            }
        })());
    }

    /** @return array{0: array, 1: array} */
    private function hitung(Request $request, string $nama): array
    {
        abort_unless(isset(self::DAFTAR[$nama]), 404);
        [, , $kemampuan, $pakai] = self::DAFTAR[$nama];
        Gate::authorize($kemampuan);

        $sampai = $this->tanggal($request, 'to') ?? today()->toImmutable();
        $dari = $this->tanggal($request, 'from') ?? $sampai->startOfMonth();
        if ($dari->gt($sampai)) {
            [$dari, $sampai] = [$sampai, $dari];
        }
        $pilih = fn (string $jenis, string $kunci, callable $daftar) => in_array($jenis, $pakai, true) ? $this->pilihan($request, $kunci, $daftar()) : [null, null];
        [$akunSemua, $akun] = $pilih('akun', 'account_id', fn () => Account::where('is_postable', true)->orderBy('code')->get());
        [$rekeningSemua, $rekening] = $pilih('rekening', 'account_id', fn () => Account::cash()->get());
        if ($rekeningSemua) {
            // Tanpa pilihan, buka rekening yang paling sering dipakai.
            [$akunSemua, $akun] = [$rekeningSemua, $rekening ?? $rekeningSemua->sortByDesc(fn ($a) => JournalLine::where('account_id', $a->id)->count())->firstOrFail()];
        }
        [$barangSemua, $barang] = $pilih('barang', 'item_id', fn () => Item::where('kind', 'goods')->orderBy('name')->get());
        [$gudangSemua, $gudang] = $pilih('gudang', 'warehouse_id', fn () => Warehouse::orderBy('name')->get());
        [$pelangganSemua, $pelanggan] = $pilih('pelanggan', 'contact_id', fn () => Contact::side(Sisi::Jual)->orderBy('name')->get());
        [$pemasokSemua, $pemasok] = $pilih('pemasok', 'contact_id', fn () => Contact::side(Sisi::Beli)->orderBy('name')->get());
        $kontakSemua = $pelangganSemua ?? $pemasokSemua;
        $kontak = $pelanggan ?? $pemasok ?? $kontakSemua?->first();
        $hpp = $request->user()->can('lihat-hpp');
        $perbandingan = in_array('banding', $pakai, true) ? self::BANDING[$nama] : [];
        $banding = isset($perbandingan[$this->teks($request, 'banding')]) ? $this->teks($request, 'banding') : '';
        $akun ??= $akunSemua?->firstOrFail();
        $barang ??= $barangSemua?->first();

        return [match ($nama) {
            'neraca' => $this->laporan->neraca($sampai, $banding),
            'laba-rugi' => $this->laporan->labaRugi($dari, $sampai, $banding),
            'arus-kas' => $this->laporan->arusKas($dari, $sampai),
            'neraca-saldo' => $this->laporan->neracaSaldo($dari, $sampai),
            'buku-besar' => $this->laporan->bukuBesar($akun, $dari, $sampai),
            'riwayat-bank' => $this->laporan->riwayatKas($akun, $dari, $sampai),
            'jurnal' => $this->laporan->jurnalUmum($dari, $sampai),
            'anggaran' => $this->laporan->anggaran($dari, $sampai),
            'daftar-aset' => app(AsetTetap::class)->daftar($sampai, $this->laporan),
            'kartu-stok' => $this->stok->kartu($barang, $gudang, $dari, $sampai, $hpp),
            'stok-gudang' => $this->stok->perGudang($sampai),
            'nilai-persediaan' => $this->stok->nilai($sampai, $gudang),
            'rekap-ppn' => $this->dagang->ppn($dari, $sampai),
            'rekap-pph' => $this->dagang->pph($dari, $sampai),
            'umur-piutang' => $this->dagang->umur(Sisi::Jual, $sampai),
            'umur-utang' => $this->dagang->umur(Sisi::Beli, $sampai),
            'kartu-piutang' => $this->dagang->kartu(Sisi::Jual, $kontak, $dari, $sampai),
            'kartu-utang' => $this->dagang->kartu(Sisi::Beli, $kontak, $dari, $sampai),
            'penjualan-pelanggan' => $this->dagang->perKontak(Sisi::Jual, $dari, $sampai, $hpp),
            'penjualan-barang' => $this->dagang->perBarang(Sisi::Jual, $dari, $sampai, $hpp),
            'pembelian-pemasok' => $this->dagang->perKontak(Sisi::Beli, $dari, $sampai, $hpp),
            'pembelian-barang' => $this->dagang->perBarang(Sisi::Beli, $dari, $sampai, $hpp),
        }, [
            'from' => $dari, 'to' => $sampai, 'single' => in_array('per', $pakai, true), 'accounts' => $akunSemua, 'account' => $akun,
            'items' => $barangSemua, 'item' => $barang, 'warehouses' => $gudangSemua, 'warehouse' => $gudang,
            'contacts' => $kontakSemua, 'contact' => $kontak, 'comparisons' => $perbandingan, 'comparison' => $banding,
        ]];
    }

    /** @return array{0: Collection, 1: mixed} semua pilihan dan yang dipilih */
    private function pilihan(Request $request, string $kunci, $semua): array
    {
        $id = $this->teks($request, $kunci);

        return [$semua, $id === '' ? null : ($semua->firstWhere('id', (int) $id) ?? abort(404))];
    }
}
