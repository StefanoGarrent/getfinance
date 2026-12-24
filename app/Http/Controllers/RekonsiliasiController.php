<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\BankReconciliation;
use App\Models\Setting;
use App\Services\Laporan;
use App\Services\MutasiBank;
use App\Services\Rekonsiliasi;
use App\Services\Xlsx;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RekonsiliasiController extends Controller
{
    public function __construct(private Rekonsiliasi $rekonsiliasi) {}

    public function index(Laporan $laporan): View
    {
        $riwayat = BankReconciliation::with('account', 'finisher')->orderByDesc('date')->orderByDesc('id')->get();

        return view('rekonsiliasi.index', ['accounts' => Account::cash()->get()->filter(fn ($a) => $a->is_active || $riwayat->contains('account_id', $a->id)),
            'balances' => $laporan->saldoKas(today()->toImmutable()), 'latest' => $riwayat->groupBy('account_id')->map->first(), 'history' => $riwayat]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['account_id' => 'required|integer', 'date' => 'required|date_format:Y-m-d|after:1999-12-31|before_or_equal:today', 'ending_balance' => $this->uang()],
            ['date.before_or_equal' => 'Tanggal rekening koran tidak boleh sesudah hari ini.', 'ending_balance.required' => 'Isi saldo akhirnya. Tulis 0 jika kosong.']);
        abort_unless(Account::cash()->whereKey($data['account_id'])->exists(), 404);
        $r = $this->rekonsiliasi->buat((int) $data['account_id'], $data['date'], $this->saldo($request, $data), $request->user());

        return redirect()->route('rekonsiliasi.show', $r->id);
    }

    public function show(int $id): View
    {
        return view('rekonsiliasi.show', $this->isi($id) + ['groups' => $this->rekonsiliasi->kelompok(BankReconciliation::findOrFail($id)),
            'accounts' => Account::selectable()->where('group', '!=', 'kas_bank')->get()]);
    }

    public function print(int $id): View
    {
        return view('rekonsiliasi.cetak', $this->isi($id) + ['company' => Setting::company()]);
    }

    private function isi(int $id): array
    {
        $r = BankReconciliation::with('account', 'finisher')->findOrFail($id);

        return ['rec' => $r, 'book' => $this->rekonsiliasi->belumCocok($r), 'matched' => $this->rekonsiliasi->jumlahCocok($r), 'ledger' => $this->rekonsiliasi->saldoBuku($r),
            'bank' => $r->statementLines()->whereNull('bank_match_id')->get(), 'hasFile' => $r->statementLines()->exists()];
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $r = BankReconciliation::whereNull('finished_at')->findOrFail($id);
        $r->update(['ending_balance' => $this->saldo($request, $request->validate(['ending_balance' => $this->uang()]))]);

        return back()->with('success', 'Saldo rekening koran diperbarui.');
    }

    public function import(Request $request, int $id, MutasiBank $mutasi): RedirectResponse
    {
        $r = BankReconciliation::findOrFail($id);
        $request->validate(['berkas' => 'required|file|extensions:csv,txt,xlsx|max:5120'], ['berkas.extensions' => 'Berkas harus CSV atau Excel (.xlsx).', 'berkas.max' => 'Berkas paling besar 5 MB.']);
        $berkas = $request->file('berkas');
        $isi = $mutasi->baca($berkas->getRealPath(), strtolower($berkas->getClientOriginalExtension()), $r->date);
        $hasil = $this->rekonsiliasi->impor($r, $isi['baris']);
        $catatan = array_map(fn ($l) => "Baris {$l['nomor']} dilewati. {$l['pesan']}", array_slice($isi['lewat'], 0, 5));
        if (count($isi['lewat']) > 5) {
            $catatan[] = 'Ada '.(count($isi['lewat']) - 5).' baris lain yang juga dilewati.';
        }
        if ($hasil['luar']) {
            $catatan[] = "{$hasil['luar']} mutasi di luar tanggal rekonsiliasi ini tidak ikut.";
        }

        return redirect()->route('rekonsiliasi.show', $id)->with('success', "{$hasil['masuk']} mutasi diunggah, {$hasil['cocok']} langsung cocok.")->with('warning', $catatan ? implode(' ', $catatan) : null);
    }

    public function clear(int $id): RedirectResponse
    {
        $this->rekonsiliasi->buangMutasi(BankReconciliation::findOrFail($id));

        return redirect()->route('rekonsiliasi.show', $id)->with('success', 'Mutasi bank yang diunggah dihapus.');
    }

    public function auto(int $id): RedirectResponse
    {
        $n = $this->rekonsiliasi->otomatis(BankReconciliation::findOrFail($id));

        return redirect()->route('rekonsiliasi.show', $id)->with('success', $n ? "$n mutasi dicocokkan." : 'Tidak ada lagi yang cocok otomatis.');
    }

    public function match(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['buku' => 'array|max:5000', 'buku.*' => 'integer|distinct', 'bank' => 'array|max:5000', 'bank.*' => 'integer|distinct']);
        $this->rekonsiliasi->cocokkan(BankReconciliation::findOrFail($id), array_map('intval', $data['buku'] ?? []), array_map('intval', $data['bank'] ?? []));

        return redirect()->route('rekonsiliasi.show', $id);
    }

    public function unmatch(int $id, int $kelompok): RedirectResponse
    {
        $this->rekonsiliasi->lepas(BankReconciliation::findOrFail($id), $kelompok);

        return redirect()->route('rekonsiliasi.show', $id);
    }

    public function record(Request $request, int $id, int $mutasi): RedirectResponse
    {
        $data = $request->validate(['account_id' => 'required|integer', 'memo' => 'nullable|string|max:500'], ['account_id.required' => 'Pilih akun untuk mencatat mutasi ini.']);
        $nomor = $this->rekonsiliasi->catat(BankReconciliation::findOrFail($id), $mutasi, $data, $request->user());

        return redirect()->route('rekonsiliasi.show', $id)->with('success', "Dicatat sebagai $nomor.");
    }

    public function finish(Request $request, int $id): RedirectResponse
    {
        $this->rekonsiliasi->selesaikan(BankReconciliation::findOrFail($id), $request->user());

        return redirect()->route('rekonsiliasi.show', $id)->with('success', 'Rekonsiliasi selesai.');
    }

    public function reopen(int $id): RedirectResponse
    {
        $this->rekonsiliasi->buka(BankReconciliation::findOrFail($id));

        return redirect()->route('rekonsiliasi.show', $id)->with('success', 'Rekonsiliasi dibuka lagi.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $this->rekonsiliasi->hapus(BankReconciliation::findOrFail($id));

        return redirect()->route('rekonsiliasi.index')->with('success', 'Rekonsiliasi dihapus. Catatan di buku tidak berubah.');
    }

    public function template(Xlsx $xlsx): StreamedResponse
    {
        return $xlsx->unduh('contoh-mutasi-bank', function (Writer $w) use ($xlsx) {
            $xlsx->siapkan($w, 'Mutasi bank', 1, [14, 50, 18, 18]);
            $w->addRow($xlsx->baris(['Tanggal', 'Keterangan', 'Debit', 'Kredit'], $xlsx->gayaJudul()));
            $w->addRow($xlsx->baris([today()->format('d/m/Y'), 'Contoh uang keluar', 150000, null]));
            $w->addRow($xlsx->baris([today()->format('d/m/Y'), 'Contoh uang masuk', null, 2500000]));
        });
    }

    private function uang(): string
    {
        return 'required|integer|min:0|max:'.config('akses.uang_maksimal');
    }

    private function saldo(Request $request, array $data): int
    {
        return (int) $data['ending_balance'] * ($request->boolean('minus') ? -1 : 1);
    }
}
