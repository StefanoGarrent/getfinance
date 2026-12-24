<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Contact;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Jenis;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Sisi;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use ZipArchive;

/**
 * Impor data awal dari Excel.
 *
 * Pratinjau dan penyimpanan menjalankan kode yang sama: semua baris benar-benar disimpan di dalam satu transaksi,
 * lalu dibatalkan jika hanya pratinjau atau ada satu saja baris yang salah.
 */
class ImporExcel
{
    public const BARIS_MAKSIMAL = 2000;

    /** jenis => [nama, penjelasan, kolom]. Kolom: kunci => [judul, wajib, tipe, contoh, petunjuk] */
    public const JENIS = [
        'pelanggan' => ['Pelanggan', 'Data induk pelanggan.', self::KONTAK],
        'pemasok' => ['Pemasok', 'Data induk pemasok.', self::KONTAK],
        'barang' => ['Barang dan jasa', 'Data induk barang, tanpa stoknya.', [
            'code' => ['Kode', true, 'teks', 'LMP-01', ''], 'name' => ['Nama', true, 'teks', 'Lampu LED 12 watt', ''],
            'kind' => ['Jenis', false, 'teks', 'Barang', 'Barang atau Jasa. Kosong berarti Barang.'],
            'category' => ['Kategori', false, 'teks', 'Umum', 'Kategori baru dibuat otomatis dengan akun bawaan.'],
            'unit' => ['Satuan dasar', true, 'teks', 'pcs', ''], 'sell_price' => ['Harga jual', false, 'angka', 45000, ''], 'min_stock' => ['Stok minimum', false, 'angka', 40, ''],
            'unit_name' => ['Satuan lain', false, 'teks', 'dus', 'Misalnya dus.'], 'unit_factor' => ['Isi satuan lain', false, 'angka', 24, 'Berapa satuan dasar di dalam satu satuan lain.'],
        ]],
        'akun' => ['Akun', 'Tambahan atau perubahan daftar akun.', [
            'code' => ['Kode', true, 'teks', '1103', ''], 'name' => ['Nama', true, 'teks', 'Bank BCA', ''],
            'group' => ['Kelompok', true, 'teks', 'Kas dan bank', 'Tulis sama seperti di halaman Daftar akun, misalnya Beban operasional.'],
            'parent' => ['Kode induk', false, 'teks', '1100', 'Akun induk harus sudah ada atau ditulis di baris sebelumnya.'],
            'header' => ['Akun induk', false, 'teks', 'Tidak', 'Ya jika akun ini hanya judul.'],
            'bank_name' => ['Nama bank', false, 'teks', 'BCA', ''], 'bank_number' => ['Nomor rekening', false, 'teks', '1234567890', ''], 'bank_holder' => ['Atas nama', false, 'teks', 'PT Contoh', ''],
        ]],
        'saldo-awal' => ['Saldo awal akun', 'Saldo setiap akun sehari sebelum pembukuan dimulai. Langsung berlaku.', [
            'code' => ['Kode akun', true, 'teks', '1102', ''], 'label' => ['Nama akun', false, 'teks', 'Bank', 'Hanya untuk dibaca, tidak diimpor.'],
            'debit' => ['Debit', false, 'uang', 150000000, 'Isi salah satu: debit atau kredit.'], 'credit' => ['Kredit', false, 'uang', null, ''],
        ]],
        'stok-awal' => ['Stok awal', 'Jumlah dan harga barang di setiap gudang sebelum pembukuan dimulai. Langsung berlaku.', [
            'code' => ['Kode barang', true, 'teks', 'LMP-01', ''], 'label' => ['Nama barang', false, 'teks', 'Lampu LED 12 watt', 'Hanya untuk dibaca, tidak diimpor.'],
            'warehouse' => ['Gudang', false, 'teks', 'UTAMA', 'Kode atau nama gudang. Boleh kosong jika hanya ada satu gudang.'],
            'qty' => ['Jumlah', true, 'angka', 120, 'Baris tanpa jumlah dilewati.'], 'unit' => ['Satuan', false, 'teks', 'pcs', 'Kosong berarti satuan dasar.'], 'unit_cost' => ['Harga satuan', true, 'angka', 28000, 'Harga beli per satuan.'],
        ]],
        'piutang-awal' => ['Piutang awal', 'Faktur pelanggan yang belum lunas sebelum pembukuan dimulai. Langsung berlaku.', self::TAGIHAN],
        'utang-awal' => ['Utang awal', 'Faktur pemasok yang belum dibayar sebelum pembukuan dimulai. Langsung berlaku.', self::TAGIHAN],
    ];

    private const KONTAK = [
        'code' => ['Kode', true, 'teks', 'KTK-001', 'Tanpa spasi.'], 'name' => ['Nama', true, 'teks', 'Toko Terang Jaya', ''], 'person' => ['Nama orang', false, 'teks', 'Budi', ''],
        'phone' => ['Telepon', false, 'teks', '081200001111', ''], 'email' => ['Email', false, 'teks', 'toko@contoh.com', ''], 'address' => ['Alamat', false, 'teks', 'Jl. Merdeka 10, Bandung', ''],
        'npwp' => ['NPWP', false, 'teks', '', ''], 'terms' => ['Tempo (hari)', false, 'uang', 30, 'Kosong berarti tunai.'],
    ];

    private const TAGIHAN = [
        'code' => ['Kode kontak', true, 'teks', 'KTK-001', 'Kontaknya harus sudah ada.'], 'reference' => ['Nomor faktur', true, 'teks', 'INV-0091', 'Nomor faktur aslinya.'],
        'due_date' => ['Jatuh tempo', true, 'tanggal', '15/01/2026', 'Tanggal, atau tulis hari/bulan/tahun.'], 'amount' => ['Sisa', true, 'uang', 5000000, 'Yang belum dibayar.'],
    ];

    public function __construct(private DataInduk $induk, private FormulirDokumen $formulir, private ProsesDokumen $proses, private Pembukuan $buku, private Xlsx $xlsx) {}

    /** Berkas kosong untuk diisi, dengan lembar petunjuk. Saldo dan stok sudah berisi daftar akun dan barangnya. */
    public function contoh(string $jenis): StreamedResponse
    {
        [$nama, , $kolom] = self::JENIS[$jenis];

        return $this->xlsx->unduh('impor-'.$jenis, function (Writer $w) use ($jenis, $nama, $kolom) {
            $this->xlsx->siapkan($w, $nama, 1, array_map(fn ($k) => max(16, strlen($k[0]) + 6), array_values($kolom)));
            $w->addRow($this->xlsx->baris(array_column($kolom, 0), $this->xlsx->gayaJudul()));
            $isi = match ($jenis) {
                'saldo-awal' => $this->formulir->pilihan(Jenis::SaldoAwal)['accounts']->map(fn ($a) => [$a->code, $a->name]),
                'stok-awal' => Item::stocked()->get()->map(fn ($i) => [$i->code, $i->name, null, null, $i->unit]),
                default => [],
            };
            foreach ($isi as $baris) {
                $w->addRow($this->xlsx->baris($baris));
            }

            $w->addNewSheetAndMakeItCurrent();
            $this->xlsx->siapkan($w, 'Petunjuk', 1, [22, 10, 26, 70]);
            $w->addRow($this->xlsx->baris(['Kolom', 'Wajib', 'Contoh', 'Keterangan'], $this->xlsx->gayaJudul()));
            foreach ($kolom as [$judul, $wajib, , $contoh, $petunjuk]) {
                $w->addRow($this->xlsx->baris([$judul, $wajib ? 'Ya' : '', $contoh, $petunjuk]));
            }
        });
    }

    /**
     * Periksa semua baris, dan simpan hanya jika diminta dan tidak ada yang salah.
     *
     * @return array{baris: array<int, array{nomor: int, isi: array, status: string}>, galat: array<int, array{nomor: ?int, pesan: string}>, baru: int, ubah: int}
     */
    public function jalankan(string $jenis, string $berkas, User $oleh, bool $simpan): array
    {
        set_time_limit(300);
        $hasil = ['baris' => [], 'galat' => [], 'baru' => 0, 'ubah' => 0];
        try {
            $baris = $this->baca($jenis, $berkas);
        } catch (ValidationException $e) {
            return ['galat' => array_map(fn ($p) => ['nomor' => null, 'pesan' => $p], $e->validator->errors()->all())] + $hasil;
        }

        DB::beginTransaction();
        try {
            $this->buku->kunci();
            match ($jenis) {
                'saldo-awal' => $this->saldoAwal($baris, $oleh, $hasil),
                'stok-awal' => $this->stokAwal($baris, $oleh, $hasil),
                default => $this->satuPerSatu($jenis, $baris, $oleh, $hasil),
            };
            $simpan && $hasil['galat'] === [] && $hasil['baris'] !== [] ? DB::commit() : DB::rollBack();
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        usort($hasil['galat'], fn ($a, $b) => $a['nomor'] <=> $b['nomor']);

        return $hasil;
    }

    // ---------------------------------------------------------------- menyimpan

    private function satuPerSatu(string $jenis, array $baris, User $oleh, array &$hasil): void
    {
        foreach ($baris as $b) {
            if (isset($b['galat'])) {
                $hasil['galat'][] = ['nomor' => $b['nomor'], 'pesan' => $b['galat']];

                continue;
            }
            try {
                // Savepoint: baris yang gagal tidak meninggalkan sisa untuk baris berikutnya.
                $baru = DB::transaction(fn () => match ($jenis) {
                    'pelanggan' => $this->kontak(Sisi::Jual, $b['isi']),
                    'pemasok' => $this->kontak(Sisi::Beli, $b['isi']),
                    'barang' => $this->barang($b['isi']),
                    'akun' => $this->akun($b['isi']),
                    'piutang-awal' => $this->tagihan(Sisi::Jual, $b['isi'], $oleh),
                    'utang-awal' => $this->tagihan(Sisi::Beli, $b['isi'], $oleh),
                });
                $hasil[$baru ? 'baru' : 'ubah']++;
                $hasil['baris'][] = ['nomor' => $b['nomor'], 'isi' => $b['isi'], 'status' => $baru ? 'Baru' : 'Diperbarui'];
            } catch (ValidationException $e) {
                foreach (array_unique($e->validator->errors()->all()) as $pesan) {
                    $hasil['galat'][] = ['nomor' => $b['nomor'], 'pesan' => $pesan];
                }
            }
        }
    }

    /** Isian kosong tidak menghapus data yang sudah ada. */
    private function gabung(array $isi, array $lama): array
    {
        return array_filter($isi, fn ($v) => $v !== null) + $lama;
    }

    private function kontak(Sisi $sisi, array $isi): bool
    {
        $lama = Contact::where('code', $isi['code'])->first();
        $this->induk->kontak($sisi, $this->gabung($isi, ($lama?->only('name', 'person', 'phone', 'email', 'address', 'npwp', 'terms') ?? []) + ['terms' => 0, 'is_active' => $lama->is_active ?? true]), $lama);

        return $lama === null;
    }

    private function barang(array $isi): bool
    {
        $lama = Item::with('units')->where('code', $isi['code'])->first();
        $jenis = match (mb_strtolower($isi['kind'] ?? '')) {
            '' => $lama->kind ?? 'goods',
            'barang' => 'goods',
            'jasa' => 'service',
            default => $this->tolak('Jenis harus Barang atau Jasa.'),
        };
        $kategori = $isi['category'] === null ? null : ItemCategory::firstOrCreate(['name' => $isi['category']], [
            'inventory_account_id' => Account::system('inventory')->id, 'cogs_account_id' => Account::system('cogs')->id, 'sales_account_id' => Account::system('sales')->id]);
        $satuan = $lama?->units->map(fn ($u) => ['name' => $u->name, 'factor' => $u->factor])->keyBy(fn ($u) => mb_strtolower($u['name'])) ?? collect();
        if ($isi['unit_name'] !== null || $isi['unit_factor'] !== null) {
            $satuan[mb_strtolower($isi['unit_name'] ?? '')] = ['name' => $isi['unit_name'], 'factor' => $isi['unit_factor']];
        }

        $this->induk->barang([
            'kind' => $jenis, 'units' => $satuan->values()->all(),
            'category_id' => $kategori->id ?? $lama->category_id ?? ItemCategory::orderBy('id')->value('id'),
        ] + $this->gabung(array_diff_key($isi, array_flip(['kind', 'category', 'unit_name', 'unit_factor'])), $lama?->only('name', 'unit', 'sell_price', 'min_stock', 'is_active') ?? []), $lama?->id);

        return $lama === null;
    }

    private function akun(array $isi): bool
    {
        $lama = Account::where('code', $isi['code'])->first();
        $kelompok = null;
        foreach (Account::GROUPS as $kunci => [$nama]) {
            if (mb_strtolower($nama) === mb_strtolower($isi['group'] ?? '')) {
                $kelompok = $kunci;
            }
        }
        if ($kelompok === null) {
            $this->tolak('Kelompok "'.$isi['group'].'" tidak dikenal. Pilih: '.implode(', ', array_column(Account::GROUPS, 0)).'.');
        }
        $induk = $isi['parent'] === null ? $lama?->parent_id : (Account::where('code', $isi['parent'])->value('id') ?? $this->tolak("Akun induk {$isi['parent']} tidak ada."));
        $judul = $isi['header'] === null ? ! ($lama->is_postable ?? true) : in_array(mb_strtolower($isi['header']), ['ya', 'y', '1'], true);
        $this->induk->akun(['group' => $kelompok, 'parent_id' => $induk, 'is_header' => $judul, 'is_active' => $lama->is_active ?? true]
            + $this->gabung(array_diff_key($isi, array_flip(['group', 'parent', 'header'])), $lama?->only('name', 'bank_name', 'bank_number', 'bank_holder') ?? []), $lama);

        return $lama === null;
    }

    private function tagihan(Sisi $sisi, array $isi, User $oleh): bool
    {
        $kontak = Contact::side($sisi)->where('code', $isi['code'])->first() ?? $this->tolak("{$sisi->kontak()} dengan kode {$isi['code']} tidak ada.");
        $jenis = Jenis::dari($sisi, 'faktur');
        if ($jenis->model()::posted()->where('is_opening', true)->where('contact_id', $kontak->id)->where('reference', $isi['reference'])->exists()) {
            $this->tolak("Faktur {$isi['reference']} milik {$kontak->name} sudah pernah dicatat sebagai saldo awal.");
        }
        $this->catat($jenis, ['is_opening' => 1, 'contact_id' => $kontak->id, 'reference' => $isi['reference'], 'due_date' => $isi['due_date'], 'amount' => $isi['amount']], $oleh);

        return true;
    }

    private function saldoAwal(array $baris, User $oleh, array &$hasil): void
    {
        $akun = Account::pluck('id', 'code');
        $this->satuDokumen($hasil, Jenis::SaldoAwal, $this->saring($baris, $hasil, fn ($i) => (int) $i['debit'] === 0 && (int) $i['credit'] === 0), [], fn ($i) => [
            'account_id' => $akun[$i['code']] ?? $this->tolak("Akun {$i['code']} tidak ada."), 'debit' => $i['debit'], 'credit' => $i['credit'],
        ], $oleh);
    }

    private function stokAwal(array $baris, User $oleh, array &$hasil): void
    {
        $gudang = Warehouse::active()->get();
        $barang = Item::pluck('id', 'code');
        $perGudang = [];
        foreach ($this->saring($baris, $hasil, fn ($i) => (float) $i['qty'] === 0.0) as $b) {
            $cari = mb_strtolower($b['isi']['warehouse'] ?? '');
            $g = $cari === '' && $gudang->count() === 1 ? $gudang->first() : $gudang->first(fn ($w) => in_array($cari, [mb_strtolower($w->code), mb_strtolower($w->name)], true));
            if (! $g) {
                $hasil['galat'][] = ['nomor' => $b['nomor'], 'pesan' => $cari === '' ? 'Isi gudangnya, karena gudang lebih dari satu.' : "Gudang {$b['isi']['warehouse']} tidak ada."];

                continue;
            }
            $perGudang[$g->id][] = $b;
        }
        foreach ($perGudang as $id => $isi) {
            foreach (array_chunk($isi, 1000) as $potongan) {
                $this->satuDokumen($hasil, Jenis::StokAwal, $potongan, ['warehouse_id' => $id], fn ($i) => [
                    'item_id' => $barang[$i['code']] ?? $this->tolak("Barang {$i['code']} tidak ada."), 'qty' => $i['qty'], 'unit' => $i['unit'], 'unit_cost' => $i['unit_cost'],
                ], $oleh);
            }
        }
    }

    /** Lewati baris yang tidak diisi, dan kumpulkan yang tidak terbaca. */
    private function saring(array $baris, array &$hasil, callable $kosong): array
    {
        $sisa = [];
        foreach ($baris as $b) {
            if (isset($b['galat'])) {
                $hasil['galat'][] = ['nomor' => $b['nomor'], 'pesan' => $b['galat']];
            } elseif (! $kosong($b['isi'])) {
                $sisa[] = $b;
            }
        }

        return $sisa;
    }

    /** Banyak baris menjadi satu dokumen. Kesalahan "lines.5.qty" dikembalikan ke nomor baris Excel-nya. */
    private function satuDokumen(array &$hasil, Jenis $jenis, array $baris, array $kepala, callable $ubah, User $oleh): void
    {
        $lines = [];
        foreach ($baris as $b) {
            try {
                $lines[] = $ubah($b['isi']);
            } catch (ValidationException $e) {
                $hasil['galat'][] = ['nomor' => $b['nomor'], 'pesan' => $e->validator->errors()->first()];
            }
        }
        if ($lines === [] || $hasil['galat'] !== []) {
            return;
        }
        try {
            DB::transaction(fn () => $this->catat($jenis, $kepala + ['lines' => $lines], $oleh));
            $hasil['baru'] += count($baris);
            foreach ($baris as $b) {
                $hasil['baris'][] = ['nomor' => $b['nomor'], 'isi' => $b['isi'], 'status' => 'Baru'];
            }
        } catch (ValidationException $e) {
            foreach ($e->validator->errors()->messages() as $kunci => $pesan) {
                $nomor = preg_match('/^lines\.(\d+)\./', $kunci, $m) ? ($baris[(int) $m[1]]['nomor'] ?? null) : null;
                $hasil['galat'][] = ['nomor' => $nomor, 'pesan' => $pesan[0]];
            }
        }
    }

    private function catat(Jenis $jenis, array $isi, User $oleh): void
    {
        $this->proses->berlakukan($this->formulir->simpan($jenis, Request::create('/', 'POST', $isi), $oleh), $oleh);
    }

    // ---------------------------------------------------------------- membaca

    /** @return array<int, array{nomor: int, isi: array<string, ?string>, galat?: string}> */
    private function baca(string $jenis, string $berkas): array
    {
        $this->periksaBerkas($berkas);
        $kolom = self::JENIS[$jenis][2];
        $baris = [];
        $letak = null;
        $reader = new Reader;
        try {
            $reader->open($berkas);
            foreach ($reader->getSheetIterator() as $lembar) {
                foreach ($lembar->getRowIterator() as $nomor => $row) {
                    $sel = $this->sel($row);
                    if (array_filter($sel, fn ($v) => $v !== null && $v !== '') === []) {
                        continue;
                    }
                    if ($letak === null) {
                        $letak = $this->letakKolom($kolom, $sel);
                        if ($letak === null && $nomor >= 10) {
                            break;
                        }

                        continue;
                    }
                    if (count($baris) >= self::BARIS_MAKSIMAL) {
                        $this->tolak('Paling banyak '.number_format(self::BARIS_MAKSIMAL, 0, ',', '.').' baris sekali impor. Bagi menjadi beberapa berkas.');
                    }
                    $baris[] = ['nomor' => $nomor] + $this->bacaBaris($kolom, $letak, $sel);
                }
                break; // hanya lembar pertama
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable) {
            $this->tolak('Berkas tidak bisa dibaca. Simpan ulang sebagai Excel Workbook (.xlsx), lalu coba lagi.');
        } finally {
            $reader->close();
        }
        if ($letak === null) {
            $this->tolak('Judul kolom tidak ditemukan. Pakai berkas contoh, dan jangan ubah baris judulnya.');
        }
        if ($baris === []) {
            $this->tolak('Belum ada data di bawah judul kolom.');
        }

        return $baris;
    }

    /** Tolak berkas yang isinya membengkak jauh dari ukurannya. */
    private function periksaBerkas(string $berkas): void
    {
        $zip = new ZipArchive;
        if ($zip->open($berkas, ZipArchive::RDONLY) !== true) {
            $this->tolak('Berkas ini bukan Excel (.xlsx). Jika berkasnya .xls, simpan ulang sebagai .xlsx.');
        }
        $besar = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $besar += $zip->statIndex($i)['size'];
        }
        $zip->close();
        if ($besar > 60 * 1024 * 1024) {
            $this->tolak('Isi berkas terlalu besar. Hapus gambar dan lembar lain, lalu coba lagi.');
        }
    }

    private function sel(Row $row): array
    {
        return array_map(fn ($c) => $c instanceof FormulaCell ? $c->getComputedValue() : $c->getValue(), $row->cells);
    }

    /** @return array<string, int>|null kunci kolom => urutan sel */
    private function letakKolom(array $kolom, array $sel): ?array
    {
        $rapi = fn ($v) => is_string($v) ? preg_replace('/[^a-z0-9]/', '', mb_strtolower($v)) : '';
        $judul = array_map($rapi, $sel);
        $letak = [];
        foreach ($kolom as $kunci => [$nama]) {
            $i = array_search($rapi($nama), $judul, true);
            if ($i !== false) {
                $letak[$kunci] = $i;
            }
        }
        if ($letak === []) {
            return null;
        }
        $kurang = array_filter($kolom, fn ($k, $kunci) => $k[1] && ! isset($letak[$kunci]), ARRAY_FILTER_USE_BOTH);
        if ($kurang !== []) {
            count($letak) < 2 ? null : $this->tolak('Kolom wajib tidak ada: '.implode(', ', array_column($kurang, 0)).'.');

            return null;
        }

        return $letak;
    }

    private function bacaBaris(array $kolom, array $letak, array $sel): array
    {
        $isi = [];
        try {
            foreach ($kolom as $kunci => [$nama, , $tipe]) {
                $nilai = isset($letak[$kunci]) ? ($sel[$letak[$kunci]] ?? null) : null;
                $isi[$kunci] = $nilai === null || (is_string($nilai) && trim($nilai) === '') ? null : match ($tipe) {
                    'teks' => $this->bacaTeks($nilai),
                    'angka' => $this->bacaAngka($nilai, $nama),
                    'uang' => $this->bacaUang($nilai, $nama),
                    'tanggal' => $this->bacaTanggal($nilai, $nama),
                };
            }
            // Kolom wajib yang kosong. Jumlah dan harga yang kosong berarti baris itu dilewati atau diperiksa formulirnya.
            foreach ($kolom as $kunci => [$nama, $wajib]) {
                if ($wajib && $isi[$kunci] === null && ! in_array($kunci, ['qty', 'unit_cost'], true)) {
                    $this->tolak("{$nama} kosong.");
                }
            }
        } catch (ValidationException $e) {
            return ['isi' => $isi, 'galat' => $e->validator->errors()->first()];
        }

        return ['isi' => $isi];
    }

    private function bacaTeks(mixed $v): string
    {
        return match (true) {
            $v instanceof DateTimeInterface => $v->format('d/m/Y'),
            is_bool($v) => $v ? 'Ya' : 'Tidak',
            is_float($v) => rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.'),
            default => trim((string) $v),
        };
    }

    /** Angka Excel, atau teks seperti "Rp 1.250,50". Hasilnya "1250.5". */
    private function bacaAngka(mixed $v, string $nama): string
    {
        if (is_int($v) || is_float($v)) {
            $teks = is_int($v) ? (string) $v : rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.');
        } else {
            $teks = is_string($v) ? preg_replace('/\s|\x{00A0}|^rp\.?/iu', '', trim($v)) : '';
            if (str_contains($teks, ',')) {
                $teks = str_replace(',', '.', str_replace('.', '', $teks));
            } elseif (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $teks)) {
                $teks = str_replace('.', '', $teks);
            }
        }

        return preg_match('/^\d+(\.\d+)?$/', $teks) ? $teks : $this->tolak("{$nama} harus angka, tidak boleh minus. Yang tertulis: ".$this->bacaTeks($v).'.');
    }

    private function bacaUang(mixed $v, string $nama): string
    {
        $angka = $this->bacaAngka($v, $nama);

        return str_contains($angka, '.') ? $this->tolak("{$nama} harus angka bulat. Yang tertulis: ".$this->bacaTeks($v).'.') : $angka;
    }

    private function bacaTanggal(mixed $v, string $nama): string
    {
        if ($v instanceof DateTimeInterface) {
            return $v->format('Y-m-d');
        }
        if ((is_int($v) || is_float($v)) && $v > 20000 && $v < 90000) { // nomor hari Excel yang selnya tidak diformat tanggal
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $v)->toDateString();
        }
        if (is_string($v) && preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', trim($v), $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }
        if (is_string($v) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($v), $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return trim($v);
        }

        return $this->tolak("{$nama} bukan tanggal yang benar. Yang tertulis: ".$this->bacaTeks($v).'.');
    }

    private function tolak(string $pesan): never
    {
        throw ValidationException::withMessages(['berkas' => $pesan]);
    }
}
