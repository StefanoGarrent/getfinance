<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Item;
use App\Models\Jenis;
use App\Models\StockMove;
use App\Models\Warehouse;
use App\Support\Kuantitas;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya pintu untuk menggerakkan stok. HPP memakai rata-rata bergerak per barang untuk seluruh perusahaan.
 * Dipanggil di dalam transaksi yang sudah memegang Pembukuan::kunci(). Semua jumlah memakai satuan Kuantitas.
 */
class Persediaan
{
    /** @var array<int, string> barang yang tersentuh => tanggal paling awal */
    private array $tersentuh = [];

    private string $nomor;

    private CarbonInterface $tanggal;

    /** Mutasi terakhir sebelum dokumen ini. */
    private int $sebelum = 0;

    private bool $membatalkan = false;

    /** Mulai satu dokumen. Semua gerakan berikutnya memakai nomor dan tanggal ini. */
    public function mulai(string $nomor, CarbonInterface $tanggal): self
    {
        $this->tersentuh = [];
        $this->nomor = $nomor;
        $this->tanggal = $tanggal;
        $this->sebelum = (int) DB::table('stock_moves')->max('id');
        $this->membatalkan = false;

        return $this;
    }

    public function masuk(Item $barang, int $gudang, int $qty, int $nilai, Model $sumber): void
    {
        $this->bolehDipakai($barang, $gudang);
        $this->gerak($barang->id, $gudang, $qty, $nilai, $sumber);
    }

    /** Keluarkan barang dengan HPP rata-rata. @return int nilai yang keluar */
    public function keluar(Item $barang, int $gudang, int $qty, Model $sumber): int
    {
        $this->bolehDipakai($barang, $gudang);
        $this->cukup($barang, $gudang, $qty);
        [$total, $nilai] = $this->posisi($barang->id);
        $keluar = $qty === $total ? $nilai : Kuantitas::bagian($nilai, $qty, $total);
        $this->gerak($barang->id, $gudang, -$qty, -$keluar, $sumber);

        return $keluar;
    }

    public function pindah(Item $barang, int $dari, int $ke, int $qty, Model $sumber): void
    {
        $this->bolehDipakai($barang, $dari);
        $this->bolehDipakai($barang, $ke);
        $this->cukup($barang, $dari, $qty);
        $this->gerak($barang->id, $dari, -$qty, 0, $sumber);
        $this->gerak($barang->id, $ke, $qty, 0, $sumber);
    }

    /**
     * Ubah nilai barang yang masih ada karena harga fakturnya berbeda dari saat diterima.
     *
     * @return int bagian selisih yang masuk ke nilai persediaan; sisanya milik barang yang sudah keluar
     */
    public function ubahNilai(Item $barang, int $gudang, int $qty, int $selisih, Model $sumber): int
    {
        [$ada, $nilai] = $this->terendah($barang->id);
        $bagian = $ada <= 0 ? 0 : Kuantitas::bagian(abs($selisih), min($ada, $qty), $qty);
        $bagian = $selisih < 0 ? -min($bagian, $nilai) : $bagian;
        if ($bagian !== 0) {
            $this->gerak($barang->id, $gudang, 0, $bagian, $sumber);
        }

        return $bagian;
    }

    /** Nilai sejumlah barang menurut HPP rata-rata sekarang. */
    public function nilaiRata(Item $barang, int $qty): int
    {
        [$total, $nilai] = $this->posisi($barang->id);
        if ($total === 0) {
            $this->tolak("{$barang->name} belum punya HPP karena stoknya nol. Tambahkan lewat penyesuaian stok dengan harga satuan.");
        }

        return Kuantitas::bagian($nilai, $qty, $total);
    }

    /** Stok satu gudang pada akhir tanggal tertentu. */
    public function pada(int $barang, int $gudang, CarbonInterface $tanggal): int
    {
        return Kuantitas::int(StockMove::where('item_id', $barang)->where('warehouse_id', $gudang)->where('date', '<=', $tanggal->toDateString())->sum('qty'));
    }

    /**
     * Balikkan semua gerakan sebuah dokumen.
     *
     * Barang masuk yang rata-ratanya sudah berubah hanya mengeluarkan nilai yang masih ada;
     * selisihnya menjadi baris tambahan untuk jurnal pembatalan. Karena jurnal itu bertanggal sama dengan dokumennya,
     * di tanggal lama stok bisa nol dengan sedikit nilai tersisa. Posisi terkini tetap selalu nol saat stoknya nol.
     *
     * @return array<int, array{account_id: int, debit?: int, credit?: int}>
     */
    public function balik(Model $dokumen): array
    {
        $this->membatalkan = true;
        $jenis = $dokumen::jenis();
        $tambahan = [];
        $gerakan = StockMove::where('source_type', $jenis->value)->where('source_id', $dokumen->id)->whereNull('reverses_id')->orderByDesc('id')->get();

        foreach ($gerakan as $g) {
            $qty = Kuantitas::int($g->qty);
            if ($qty === 0) {
                $barang = Item::with('category')->findOrFail($g->item_id);
                $keluar = match (true) {
                    $this->terendah($barang->id)[0] <= 0 => 0,
                    $g->value > 0 => min($g->value, $this->terendah($barang->id)[1]),
                    default => $g->value,
                };
                $this->gerak($g->item_id, $g->warehouse_id, 0, -$keluar, $dokumen, $g->id);
                array_push($tambahan, ...$this->jurnalSelisih($barang, $g->value - $keluar));

                continue;
            }
            if ($qty < 0 || $jenis === Jenis::PindahGudang) {
                if ($qty > 0) {
                    $this->cukup(Item::findOrFail($g->item_id), $g->warehouse_id, $qty, membatalkan: true);
                }
                $this->gerak($g->item_id, $g->warehouse_id, -$qty, -$g->value, $dokumen, $g->id);

                continue;
            }

            $barang = Item::with('category')->findOrFail($g->item_id);
            $this->cukup($barang, $g->warehouse_id, $qty, membatalkan: true);
            [$total, $nilai] = $this->posisi($barang->id);
            $keluar = $qty === $total ? $nilai : min($g->value, $this->terendah($barang->id)[1]);
            $this->gerak($g->item_id, $g->warehouse_id, -$qty, -$keluar, $dokumen, $g->id);

            array_push($tambahan, ...$this->jurnalSelisih($barang, $g->value - $keluar));
        }

        return $tambahan;
    }

    /** Pastikan stok dan nilainya sah pada setiap tanggal sejak gerakan ini. */
    public function periksa(): void
    {
        foreach ($this->tersentuh as $id => $sejak) {
            $lama = null;
            foreach ($this->berjalan($id) as $tanggal => [$gudang, $total, $nilai]) {
                if ($tanggal < $sejak) {
                    continue;
                }
                $kapan = CarbonImmutable::parse($tanggal)->format('d/m/Y');
                foreach ($gudang as $g => $qty) {
                    if ($qty < 0) {
                        $barang = Item::find($id);
                        $this->tolak("Stok {$barang->name} di ".Warehouse::find($g)->name." menjadi minus pada {$kapan}, kurang ".Kuantitas::teks(-$qty)." {$barang->unit}.");
                    }
                }
                $sisaNilai = false;
                if ($total === 0 && $nilai > 0 && ! $this->membatalkan) {
                    // Sisa dari pembatalan lama bukan salah dokumen ini. Lihat catatan di balik().
                    $lama ??= $this->berjalan($id, $this->sebelum);
                    $sisaNilai = $nilai !== $this->nilaiPada($lama, $tanggal);
                }
                if ($nilai < 0 || $sisaNilai) {
                    $this->tolak('Nilai stok '.Item::find($id)->name." menjadi tidak sah pada {$kapan} karena HPP-nya sudah berubah setelah tanggal itu. Pakai tanggal yang lebih baru.");
                }
            }
        }
    }

    // ---------------------------------------------------------------- bagian dalam

    private function gerak(int $barang, int $gudang, int $qty, int $nilai, Model $sumber, ?int $membalik = null): void
    {
        $jumlah = Kuantitas::desimal($qty);
        DB::table('items')->where('id', $barang)->update(['qty' => DB::raw("qty + ($jumlah)"), 'value' => DB::raw("value + ($nilai)")]);
        DB::table('stock_levels')->insertOrIgnore(['item_id' => $barang, 'warehouse_id' => $gudang, 'qty' => 0]);
        DB::table('stock_levels')->where(['item_id' => $barang, 'warehouse_id' => $gudang])->update(['qty' => DB::raw("qty + ($jumlah)")]);
        StockMove::create([
            'item_id' => $barang, 'warehouse_id' => $gudang, 'date' => $this->tanggal->toDateString(), 'qty' => $jumlah, 'value' => $nilai,
            'number' => $this->nomor, 'source_type' => $sumber::jenis()->value, 'source_id' => $sumber->id, 'reverses_id' => $membalik,
        ]);
        $this->tersentuh[$barang] = min($this->tersentuh[$barang] ?? '9999-12-31', $this->tanggal->toDateString());
    }

    /** @return array{0: int, 1: int} jumlah dan nilai seluruh perusahaan */
    private function posisi(int $barang): array
    {
        $r = DB::table('items')->where('id', $barang)->first(['qty', 'value']);

        return [Kuantitas::int($r->qty), (int) $r->value];
    }

    private function cukup(Item $barang, int $gudang, int $qty, bool $membatalkan = false): void
    {
        $ada = Kuantitas::int(DB::table('stock_levels')->where(['item_id' => $barang->id, 'warehouse_id' => $gudang])->value('qty'));
        if ($ada < $qty) {
            $nama = Warehouse::find($gudang)->name;
            $this->tolak($membatalkan
                ? "Tidak bisa dibatalkan karena {$barang->name} sudah dipakai. Sisa di {$nama} ".Kuantitas::teks($ada)." {$barang->unit}, perlu ".Kuantitas::teks($qty).'.'
                : "Stok {$barang->name} di {$nama} tidak cukup: ada ".Kuantitas::teks($ada)." {$barang->unit}, perlu ".Kuantitas::teks($qty).'.');
        }
    }

    private function bolehDipakai(Item $barang, int $gudang): void
    {
        if (! $barang->isGoods() || ! $barang->is_active) {
            $this->tolak("{$barang->name} ".($barang->isGoods() ? 'sudah nonaktif.' : 'adalah jasa, jadi tidak punya stok.'));
        }
        $g = Warehouse::findOrFail($gudang);
        if (! $g->is_active) {
            $this->tolak("{$g->name} sudah nonaktif.");
        }
    }

    /** Jumlah dan nilai stok yang paling rendah sejak tanggal dokumen ini. @return array{0: int, 1: int} */
    private function terendah(int $barang): array
    {
        $sejak = $this->tanggal->toDateString();
        [$jumlah, $nilai] = $this->posisi($barang);
        foreach ($this->berjalan($barang) as $tanggal => [, $q, $v]) {
            if ($tanggal >= $sejak) {
                $jumlah = min($jumlah, $q);
                $nilai = min($nilai, $v);
            }
        }

        return [max(0, $jumlah), max(0, $nilai)];
    }

    /** Baris tambahan jurnal pembatalan: nilai yang tidak bisa ikut dibalik dari persediaan. */
    private function jurnalSelisih(Item $barang, int $selisih): array
    {
        if ($selisih === 0) {
            return [];
        }
        [$persediaan, $lawan] = $selisih > 0 ? ['debit', 'credit'] : ['credit', 'debit'];

        return [
            ['account_id' => $barang->category->inventory_account_id, $persediaan => abs($selisih)],
            ['account_id' => Account::system('purchase_variance')->id, $lawan => abs($selisih)],
        ];
    }

    /**
     * Posisi di akhir setiap tanggal yang punya gerakan.
     *
     * @return array<string, array{0: array<int, int>, 1: int, 2: int}> tanggal => [jumlah per gudang, jumlah total, nilai total]
     */
    private function berjalan(int $barang, ?int $sampaiId = null): array
    {
        $hasil = $gudang = [];
        $total = $nilai = 0;
        $data = DB::table('stock_moves')->where('item_id', $barang)->when($sampaiId !== null, fn ($q) => $q->where('id', '<=', $sampaiId))->groupBy('date', 'warehouse_id')->orderBy('date')
            ->selectRaw('date, warehouse_id, SUM(qty) as qty, SUM(value) as value')->get();
        foreach ($data as $r) {
            $qty = Kuantitas::int($r->qty);
            $gudang[$r->warehouse_id] = ($gudang[$r->warehouse_id] ?? 0) + $qty;
            $total += $qty;
            $nilai += (int) $r->value;
            $hasil[$r->date] = [$gudang, $total, $nilai];
        }

        return $hasil;
    }

    private function nilaiPada(array $berjalan, string $tanggal): int
    {
        $nilai = 0;
        foreach ($berjalan as $t => [, , $n]) {
            if ($t > $tanggal) {
                break;
            }
            $nilai = $n;
        }

        return $nilai;
    }

    private function tolak(string $pesan): never
    {
        throw ValidationException::withMessages(['lines' => $pesan]);
    }
}
