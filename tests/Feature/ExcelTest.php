<?php

namespace Tests\Feature;

use App\Http\Controllers\LaporanController;
use App\Models\Account;
use App\Models\Contact;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Jenis;
use App\Models\Journal;
use App\Models\Warehouse;
use App\Services\ImporExcel;
use App\Services\Laporan;
use App\Services\Xlsx;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class ExcelTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** @param  array<int, array>  $baris */
    private function berkas(array $baris, string $nama = 'data.xlsx'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'gf');
        $w = new Writer;
        $w->openToFile($path);
        foreach ($baris as $b) {
            $w->addRow(new Row(array_map(fn ($v) => is_string($v) && str_starts_with($v, '=') ? new StringCell($v) : Cell::fromValue($v), $b)));
        }
        $w->close();

        return new UploadedFile($path, $nama, null, null, true);
    }

    private function unggah(string $jenis, array $baris): array
    {
        $this->actingAs($this->finance)->post('/impor', ['jenis' => $jenis, 'berkas' => $this->berkas($baris)])->assertRedirect('/impor/periksa');

        return $this->get('/impor/periksa')->assertOk()->viewData('result');
    }

    private function simpan(): TestResponse
    {
        return $this->post('/impor/simpan')->assertRedirect('/impor')->assertSessionHas('success');
    }

    private function baca(string $isi): array
    {
        $path = tempnam(sys_get_temp_dir(), 'gf');
        file_put_contents($path, $isi);
        $r = new Reader;
        $r->open($path);
        $hasil = [];
        foreach ($r->getSheetIterator() as $s) {
            foreach ($s->getRowIterator() as $row) {
                $hasil[] = $row->toArray();
            }
            break;
        }
        $r->close();
        unlink($path);

        return $hasil;
    }

    public function test_reports_and_lists_download_as_excel(): void
    {
        $this->catat('kas', ['party' => '=1+1'] + $this->dataKas('in', '2026-03-05', ['4101' => 1_500_000]));
        foreach (array_keys(LaporanController::DAFTAR) as $n) {
            $this->assertStringStartsWith('PK', $this->get("/laporan/$n/csv?format=xlsx&from=2026-01-01")->assertOk()->streamedContent());
        }
        $isi = $this->baca($this->get('/laporan/laba-rugi/csv?format=xlsx&from=2026-01-01')->streamedContent());
        $this->assertSame(['Laba rugi'], array_filter($isi[1]));
        $laba = collect($isi)->first(fn ($r) => $r[0] === 'Laba bersih');
        $this->assertSame(1_500_000, $laba[1]); // angka, bukan teks

        $daftar = $this->baca($this->get('/dokumen/kas/csv?format=xlsx')->streamedContent());
        $this->assertInstanceOf(\DateTimeInterface::class, $daftar[1][0]);
        $this->assertContains('=1+1', $daftar[1]); // tetap teks
        foreach (['/barang/csv', '/pelanggan/csv', '/pemasok/csv', '/dokumen/faktur-jual/csv', '/dokumen/stok-opname/csv'] as $u) {
            $this->assertStringStartsWith('PK', $this->get($u.'?format=xlsx')->assertOk()->streamedContent());
        }
        $this->assertStringStartsWith("\u{FEFF}", $this->get('/dokumen/kas/csv')->streamedContent()); // CSV tetap ada
        $this->get('/laporan/laba-rugi')->assertSee('format=xlsx', false);
    }

    public function test_contacts_are_previewed_then_saved_and_updated(): void
    {
        $judul = ['Kode', 'Nama', 'Nama orang', 'Telepon', 'Tempo (hari)'];
        $hasil = $this->unggah('pelanggan', [$judul, ['A1', 'Toko A', 'Ani', '0812', 30], [], [102, 'Toko B', null, 8123456789, null]]);
        $this->assertSame([[], 2, 0], [$hasil['galat'], $hasil['baru'], $hasil['ubah']]);
        $this->assertSame(0, Contact::count()); // pratinjau tidak menyimpan
        $this->assertDatabaseMissing('activity_logs', ['subject_type' => 'contacts']);
        $this->simpan();
        $this->assertSame([], Storage::disk('local')->files('impor'));
        $this->assertSame(['Toko B', '8123456789', 0, true], [($b = Contact::where('code', '102')->sole())->name, $b->phone, $b->terms, $b->is_customer]);

        // Impor kedua: kolom kosong dan kolom yang tidak ada tidak menghapus data lama.
        $hasil = $this->unggah('pelanggan', [['Kode', 'Nama', 'Telepon'], ['A1', 'Toko A Baru', null]]);
        $this->assertSame([0, 1], [$hasil['baru'], $hasil['ubah']]);
        $this->simpan();
        $a = Contact::where('code', 'A1')->sole();
        $this->assertSame(['Toko A Baru', '0812', 'Ani', 30], [$a->name, $a->phone, $a->person, $a->terms]);
        $this->unggah('pemasok', [['Kode', 'Nama'], ['A1', 'Toko A Baru']]);
        $this->simpan();
        $this->assertTrue($a->fresh()->is_customer && $a->fresh()->is_supplier);
    }

    public function test_one_wrong_row_saves_nothing_and_names_the_row(): void
    {
        $hasil = $this->unggah('pelanggan', [['Kode', 'Nama', 'Email', 'Tempo (hari)'], ['A1', 'Benar', null, 0], ['A 2', 'Spasi', null, 0], ['A3', null, null, 0], ['A4', 'Email', 'salah', 0], ['A5', 'Tempo', null, 'lama']]);
        $this->assertSame([3, 4, 5, 6], array_column($hasil['galat'], 'nomor'));
        $this->assertSame('Kode tidak boleh berisi spasi.', $hasil['galat'][0]['pesan']);
        $this->assertSame('Nama kosong.', $hasil['galat'][1]['pesan']);
        $this->assertStringContainsString('Yang tertulis: lama', $hasil['galat'][3]['pesan']);
        $this->get('/impor/periksa')->assertSee('4 baris perlu dibetulkan')->assertDontSee('Simpan 1');
        $this->post('/impor/simpan')->assertRedirect('/impor/periksa')->assertSessionHas('error');
        $this->assertSame(0, Contact::count());
        $this->delete('/impor')->assertRedirect('/impor');
        $this->get('/impor/periksa')->assertRedirect('/impor');
    }

    public function test_items_with_new_category_units_and_indonesian_numbers(): void
    {
        $this->unggah('barang', [['Kode', 'Nama', 'Jenis', 'Kategori', 'Satuan dasar', 'Harga jual', 'Stok minimum', 'Satuan lain', 'Isi satuan lain'],
            ['L1', 'Lampu', 'barang', 'Listrik', 'pcs', 'Rp 45.000,50', 5, 'dus', 24], ['J1', 'Pasang', 'Jasa', null, 'titik', '75.000', null, null, null], ['K1', 'Kabel', null, 'listrik', 'm', 17500.25, null, null, null]]);
        $this->simpan();
        $l = Item::with('units', 'category')->where('code', 'L1')->sole();
        $this->assertSame(['45000.5000', '24.0000', 'Listrik'], [$l->sell_price, $l->units[0]->factor, $l->category->name]);
        $this->assertSame(['service', '75000.0000'], [($j = Item::where('code', 'J1')->sole())->kind, $j->sell_price]);
        $this->assertSame(2, ItemCategory::count());

        $this->unggah('barang', [['Kode', 'Nama', 'Satuan dasar', 'Satuan lain', 'Isi satuan lain'], ['L1', 'Lampu', 'pcs', 'koli', 96]]);
        $this->simpan();
        $this->assertSame(['dus', 'koli'], $l->units()->pluck('name')->all());
        $hasil = $this->unggah('barang', [['Kode', 'Nama', 'Satuan dasar', 'Jenis', 'Harga jual'], ['X', 'X', 'pcs', 'Alat', 1], ['Y', 'Y', 'pcs', null, -5]]);
        $this->assertSame([2, 3], array_column($hasil['galat'], 'nomor'));
    }

    public function test_accounts_with_parent_in_the_same_file(): void
    {
        $this->unggah('akun', [['Kode', 'Nama', 'Kelompok', 'Kode induk', 'Akun induk'], [6200, 'Kendaraan', 'beban operasional', null, 'Ya'], [6201, 'Bensin', 'Beban operasional', 6200, null]]);
        $this->simpan();
        $this->assertSame(Account::where('code', '6200')->value('id'), Account::where('code', '6201')->value('parent_id'));
        $hasil = $this->unggah('akun', [['Kode', 'Nama', 'Kelompok'], ['4101', 'Penjualan', 'Beban lain'], ['9', 'X', 'Ngawur']]);
        $this->assertSame([2, 3], array_column($hasil['galat'], 'nomor'));
    }

    public function test_opening_balances_stock_and_bills_are_posted(): void
    {
        $hasil = $this->unggah('saldo-awal', [['Kode akun', 'Nama akun', 'Debit', 'Kredit'], ['1101', 'Kas', null, null], ['1102', 'Bank', 9_000_000, null], ['3101', 'Modal', null, '8.000.000']]);
        $this->assertSame([[], 2], [$hasil['galat'], $hasil['baru']]);
        $this->assertSame(0, Journal::count());
        $this->simpan();
        $this->assertSame(1_000_000, (new Laporan)->saldoAkun(Account::system('opening_equity')));
        $hasil = $this->unggah('saldo-awal', [['Kode akun', 'Debit', 'Kredit'], ['1102', 5, null]]);
        $this->assertStringContainsString('Sudah ada saldo awal', $hasil['galat'][0]['pesan']);
        $hasil = $this->unggah('saldo-awal', [['Kode akun', 'Debit', 'Kredit'], ['1102', 5, 5], ['9999', 1, null]]);
        $this->assertSame([3], array_column($hasil['galat'], 'nomor'));

        Item::create(['code' => 'L1', 'name' => 'Lampu', 'unit' => 'pcs', 'category_id' => ItemCategory::value('id'), 'is_active' => true]);
        Item::create(['code' => 'K1', 'name' => 'Kabel', 'unit' => 'm', 'category_id' => ItemCategory::value('id'), 'is_active' => true]);
        Warehouse::create(['code' => 'TOKO', 'name' => 'Toko', 'is_active' => true]);
        $judul = ['Kode barang', 'Gudang', 'Jumlah', 'Harga satuan'];
        $hasil = $this->unggah('stok-awal', [$judul, ['L1', 'utama', 10, 100], ['K1', null, 5, 10], ['L1', 'Toko', '2,5', null], ['K1', 'toko', null, null]]);
        $this->assertSame([3], array_column($hasil['galat'], 'nomor'));
        $hasil = $this->unggah('stok-awal', [$judul, ['K1', 'utama', null, null], ['L1', 'utama', 10, 100], ['L1', 'Toko', '2,5', null]]);
        $this->assertSame([[4, 'Isi harga satuannya.']], array_map(array_values(...), $hasil['galat']));
        $this->unggah('stok-awal', [$judul, ['L1', 'utama', 10, 100], ['L1', 'Toko', '2,5', '120'], ['K1', 'Toko', 4, 10.5]]);
        $this->simpan();
        $this->assertSame(['12.5000', 1_300], [Item::where('code', 'L1')->value('qty'), Item::where('code', 'L1')->value('value')]);

        Contact::create(['code' => 'C1', 'name' => 'Toko', 'is_customer' => true, 'is_active' => true]);
        $judul = ['Kode kontak', 'Nomor faktur', 'Jatuh tempo', 'Sisa'];
        $hasil = $this->unggah('piutang-awal', [$judul, ['C1', 'INV-1', '31/02/2026', 5], ['C9', 'INV-2', '15/01/2026', 5], ['C1', 'INV-3', '15/01/2026', '1,5']]);
        $this->assertSame([2, 3, 4], array_column($hasil['galat'], 'nomor'));
        $this->unggah('piutang-awal', [$judul, ['C1', 'INV-1', new \DateTimeImmutable('2026-01-15'), 5_000], ['C1', 'INV-2', 46_037, '7.000']]);
        $this->simpan();
        $f = Jenis::FakturJual->model()::orderBy('id')->get();
        $this->assertSame(['2026-01-15', '2026-01-15'], $f->map(fn ($d) => $d->due_date->toDateString())->all());
        $this->assertSame(12_000, (new Laporan)->saldoAkun(Account::system('receivable')));
        $hasil = $this->unggah('piutang-awal', [$judul, ['C1', 'INV-1', '15/01/2026', 5]]);
        $this->assertStringContainsString('sudah pernah dicatat', $hasil['galat'][0]['pesan']);
    }

    public function test_templates_can_be_imported_back_and_bad_files_are_refused(): void
    {
        $this->actingAs($this->finance)->get('/impor')->assertOk();
        foreach (array_keys(ImporExcel::JENIS) as $jenis) {
            $isi = $this->get("/impor/contoh/$jenis")->assertOk()->streamedContent();
            $this->assertSame(array_column(ImporExcel::JENIS[$jenis][2], 0), $this->baca($isi)[0]);
        }
        $this->get('/impor/contoh/rahasia')->assertNotFound();

        // Contoh saldo awal yang belum diisi: semua baris dilewati, tidak ada yang disimpan.
        $path = tempnam(sys_get_temp_dir(), 'gf');
        file_put_contents($path, $this->get('/impor/contoh/saldo-awal')->streamedContent());
        $this->post('/impor', ['jenis' => 'saldo-awal', 'berkas' => new UploadedFile($path, 'a.xlsx', null, null, true)]);
        $this->get('/impor/periksa')->assertSee('Tidak ada baris yang diisi');

        $this->post('/impor', ['jenis' => 'barang', 'berkas' => UploadedFile::fake()->create('a.csv', 1)])->assertSessionHasErrors('berkas');
        file_put_contents($path, 'bukan excel');
        $this->post('/impor', ['jenis' => 'barang', 'berkas' => new UploadedFile($path, 'a.xlsx', null, null, true)]);
        $this->get('/impor/periksa')->assertSee('bukan Excel');
        $this->assertStringContainsString('Judul kolom tidak ditemukan', $this->unggah('barang', [['a', 'b'], [1, 2]])['galat'][0]['pesan']);
        $this->assertStringContainsString('Satuan dasar', $this->unggah('barang', [['Kode', 'Nama'], ['x', 'y']])['galat'][0]['pesan']);
        $this->assertStringContainsString('Paling banyak 2.000', $this->unggah('pelanggan', [['Kode', 'Nama'], ...array_map(fn ($i) => ["K$i", 'N'], range(1, 2001))])['galat'][0]['pesan']);
        $this->actingAs($this->viewer)->get('/impor')->assertForbidden();
        $this->post('/impor/simpan')->assertForbidden();
    }

    public function test_text_never_becomes_a_formula(): void
    {
        $sel = (new Xlsx)->baris(['=SUM(A1)', '01/02/2026', 5, 1.5, null])->cells;
        $this->assertInstanceOf(StringCell::class, $sel[0]);
        $this->assertSame('2026-02-01', $sel[1]->getValue()->format('Y-m-d'));
    }
}
