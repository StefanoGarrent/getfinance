<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\BankReconciliation;
use App\Models\CashEntry;
use App\Services\MutasiBank;
use App\Services\Rekonsiliasi;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RekonsiliasiTest extends TestCase
{
    private function buat(int $saldo, string $tanggal = '2026-01-31', array $lain = []): BankReconciliation
    {
        $this->actingAs($this->finance)->post('/rekonsiliasi', $lain + ['account_id' => $this->akun('1102'), 'date' => $tanggal, 'ending_balance' => $saldo])->assertSessionHasNoErrors();

        return BankReconciliation::latest('id')->first();
    }

    private function unggah(BankReconciliation $r, string $csv, string $nama = 'mutasi.csv')
    {
        return $this->post("/rekonsiliasi/{$r->id}/unggah", ['berkas' => UploadedFile::fake()->createWithContent($nama, $csv)]);
    }

    /** @return array<int, array{0: string, 1: int}> */
    private function baca(string $csv): array
    {
        $f = tempnam(sys_get_temp_dir(), 'mut');
        file_put_contents($f, $csv);
        try {
            return array_map(fn ($b) => [$b['date'], $b['amount']], app(MutasiBank::class)->baca($f, 'csv', CarbonImmutable::parse('2026-01-31'))['baris']);
        } finally {
            unlink($f);
        }
    }

    private function belum(BankReconciliation $r): array
    {
        return app(Rekonsiliasi::class)->belumCocok($r)->pluck('amount', 'number')->all();
    }

    public function test_statement_formats_are_recognised(): void
    {
        $harap = [['2026-01-05', 2_500_000], ['2026-01-06', -15_001]];
        $this->assertSame($harap, $this->baca("Tanggal,Keterangan,Debit,Kredit,Saldo\n05/01/2026,Masuk,,\"2,500,000.00\",9\n06/01/2026,Admin,\"15,000.50\",0.00,9\n"));
        $this->assertSame($harap, $this->baca("No. Rekening;123\nPeriode;Januari\n\nTgl Transaksi;Uraian;Debet;Kredit\n05-01-2026;Masuk;;2.500.000,00\n6 Jan 2026;Admin;15.000,50;\n"));
        $this->assertSame($harap, $this->baca("Tanggal Transaksi,Keterangan,Cabang,Jumlah,,Saldo\n'05/01,TRSF,0000,\"2,500,000.00\",CR,1\n'06/01,BIAYA ADM,0000,\"15,000.50\",DB,1\n"));
        $this->assertSame($harap, $this->baca("Date\tDescription\tAmount\n2026-01-05\tIn\t2500000\n2026-01-06\tOut\t-15001\n"));
        $this->assertSame($harap, $this->baca("Tanggal,Keterangan,Nominal,Tipe\n05/01/26,A,Rp 2.500.000,Kredit\n06/01/26,B,Rp 15.001,Debit\n"));
        $this->assertSame([['2025-12-30', 100]], $this->baca("Tanggal,Keterangan,Jumlah\n30/12,A,100 CR\n")); // tanpa tahun, sebelum akhir Januari
        foreach (["Nama,Alamat\nA,B\n", "Tanggal,Keterangan,Jumlah\n05/01/2026,A,100\n", "Tanggal,Debit,Kredit\n"] as $salah) {
            try {
                $this->baca($salah);
                $this->fail('Seharusnya ditolak');
            } catch (ValidationException) {
            }
        }
    }

    public function test_import_matches_records_missing_and_finishes(): void
    {
        $this->catat('saldo-awal', $this->dataJurnal('2025-12-31', ['1102' => [1_000_000, 0]]));
        $masuk = $this->catat('kas', $this->dataKas('in', '2026-01-05', ['4101' => 500_000]));
        $a = $this->catat('kas', $this->dataKas('out', '2026-01-10', ['6102' => 200_000]));
        $b = $this->catat('kas', $this->dataKas('out', '2026-01-11', ['6103' => 100_000]));
        $beredar = $this->catat('kas', $this->dataKas('out', '2026-01-30', ['6104' => 70_000]));
        $batal = $this->catat('kas', $this->dataKas('out', '2026-01-15', ['6104' => 33_000]));
        $this->post("/dokumen/kas/{$batal->id}/batalkan", ['reason' => 'Salah']);

        $r = $this->buat(1_192_500);
        $this->assertSame([$masuk->number => 500_000, $a->number => -200_000, $b->number => -100_000, $beredar->number => -70_000], $this->belum($r)); // saldo awal otomatis cocok, yang batal tidak muncul
        $this->unggah($r, "Tanggal,Keterangan,Debit,Kredit\n06/01/2026,Setoran,,500000\n11/01/2026,Gabungan,300000,\n31/01/2026,Biaya admin,7500,\n05/02/2026,Bulan depan,1,\nxx/01/2026,Aneh,5,\n")
            ->assertSessionHas('success', '3 mutasi diunggah, 1 langsung cocok.')->assertSessionHas('warning', 'Baris 6 dilewati. Tanggalnya tidak terbaca: xx/01/2026. 1 mutasi di luar tanggal rekonsiliasi ini tidak ikut.');
        $this->post("/rekonsiliasi/{$r->id}/selesai")->assertSessionHasErrors('rekonsiliasi');

        [$gabungan, $admin] = $r->statementLines()->whereNull('bank_match_id')->get()->all();
        $baris = app(Rekonsiliasi::class)->belumCocok($r)->pluck('id', 'number');
        $this->post("/rekonsiliasi/{$r->id}/cocokkan", ['buku' => [$baris[$a->number]], 'bank' => [$gabungan->id]])->assertSessionHasErrors(['rekonsiliasi' => 'Jumlah yang dipilih belum sama. Selisihnya Rp 100.000.']);
        $this->post("/rekonsiliasi/{$r->id}/cocokkan", ['buku' => [$baris[$a->number], $baris[$b->number]], 'bank' => [$gabungan->id]])->assertSessionHasNoErrors();
        $this->get("/rekonsiliasi/{$r->id}")->assertOk()->assertSee('Biaya admin');
        $this->post("/rekonsiliasi/{$r->id}/mutasi/{$admin->id}/catat", ['account_id' => $this->akun('8101'), 'memo' => 'Admin'])->assertSessionHasNoErrors();
        $kas = CashEntry::latest('id')->first();
        $this->assertSame(['2026-01-31', 'out', 7_500, 'posted'], [$kas->date->toDateString(), $kas->direction, $kas->total, $kas->status]);

        $this->post("/rekonsiliasi/{$r->id}/selesai")->assertSessionHasNoErrors();
        $this->assertFalse($r->refresh()->isOpen());
        $this->assertSame([$beredar->number => -70_000], $this->belum($r));
        foreach (['', '/cetak'] as $u) {
            $this->get("/rekonsiliasi/{$r->id}$u")->assertOk()->assertSee($beredar->number);
        }
        $this->get('/rekonsiliasi')->assertOk()->assertSee('Selesai');
        $this->get('/rekonsiliasi/contoh')->assertOk();
        $this->post("/rekonsiliasi/{$r->id}/cocokkan", ['buku' => [1]])->assertSessionHasErrors('rekonsiliasi'); // sudah selesai

        // Bulan berikutnya: yang beredar baru muncul di bank, dan pembatalan dokumen yang sudah cocok terlihat.
        $this->post("/dokumen/kas/{$masuk->id}/batalkan", ['reason' => 'Dobel'])->assertSessionHasNoErrors();
        $this->post('/rekonsiliasi', ['account_id' => $this->akun('1102'), 'date' => '2026-01-31', 'ending_balance' => 1])->assertSessionHasErrors('date');
        $f = $this->buat(1_122_500, '2026-02-28');
        $this->assertSame([$beredar->number => -70_000, $masuk->number.'-BATAL' => -500_000], collect($this->belum($f))->sortKeysDesc()->sortDesc()->all());
        $this->post("/rekonsiliasi/{$r->id}/buka")->assertSessionHasErrors('rekonsiliasi');
        $this->assertSame([$beredar->number => -70_000], array_intersect_key($this->belum($r), [$beredar->number => 1])); // laporan lama tetap
        $id = app(Rekonsiliasi::class)->belumCocok($f)->firstWhere('number', $beredar->number)->id;
        $this->post("/rekonsiliasi/{$f->id}/cocokkan", ['buku' => [$id]])->assertSessionHasNoErrors();
        $this->post("/rekonsiliasi/{$f->id}/selesai")->assertSessionHasNoErrors();
        $this->post("/rekonsiliasi/{$f->id}/buka")->assertSessionHasNoErrors();
        $this->delete("/rekonsiliasi/{$f->id}/cocok/".app(Rekonsiliasi::class)->kelompok($f->refresh())[0]->id);
        $this->assertSame(1_192_500, app(Rekonsiliasi::class)->jumlahCocok($f));
        $this->delete("/rekonsiliasi/{$f->id}")->assertSessionHasNoErrors();
        $this->assertSame(1, BankReconciliation::count());
    }

    public function test_auto_match_prefers_the_nearest_date_and_pairs_one_to_one(): void
    {
        $this->catat('kas', $this->dataKas('out', '2026-01-02', ['6102' => 50_000]));
        $dekat = $this->catat('kas', $this->dataKas('out', '2026-01-09', ['6102' => 50_000]));
        $r = $this->buat(0, lain: ['minus' => 1]);
        $this->unggah($r, "Tanggal,Keterangan,Debit,Kredit\n10/01/2026,A,50000,\n20/01/2026,B,50000,\n")->assertSessionHas('success', '2 mutasi diunggah, 1 langsung cocok.');
        $this->assertSame($dekat->number, app(Rekonsiliasi::class)->kelompok($r)[0]->buku[0]->number);
        // Unggah ulang menggantikan, bukan menambah.
        $this->unggah($r, "Tanggal,Keterangan,Debit,Kredit\n10/01/2026,A,50000,\n")->assertSessionHas('success', '1 mutasi diunggah, 1 langsung cocok.');
        $this->assertSame(1, $r->statementLines()->count());
        $this->put("/rekonsiliasi/{$r->id}", ['ending_balance' => 50_000, 'minus' => 1]);
        $this->assertSame(-50_000, $r->refresh()->ending_balance);
        $this->post("/rekonsiliasi/{$r->id}/selesai")->assertSessionHasNoErrors();
        $this->assertTrue(Account::find($this->akun('1102'))->isUsed());
    }

    public function test_only_bookkeepers_can_reconcile(): void
    {
        $r = $this->buat(0);
        $this->actingAs($this->viewer)->get('/rekonsiliasi')->assertOk();
        $this->get("/rekonsiliasi/{$r->id}")->assertOk()->assertDontSee('Unggah mutasi bank');
        foreach (['selesai', 'otomatis', 'cocokkan', 'buka', 'unggah'] as $u) {
            $this->post("/rekonsiliasi/{$r->id}/$u")->assertForbidden();
        }
        $this->post('/rekonsiliasi')->assertForbidden();
        $this->delete("/rekonsiliasi/{$r->id}")->assertForbidden();
    }
}
