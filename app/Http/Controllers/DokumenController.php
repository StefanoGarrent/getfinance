<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Jenis;
use App\Models\Setting;
use App\Services\Csv;
use App\Services\FormulirDokumen;
use App\Services\Laporan;
use App\Services\ProsesDokumen;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Halaman yang sama untuk semua jenis dokumen. */
class DokumenController extends Controller
{
    public function __construct(private FormulirDokumen $formulir, private ProsesDokumen $proses) {}

    public function index(Request $request, string $slug, Laporan $laporan): View
    {
        $jenis = $this->jenis($slug, 'lihat');

        return view('dokumen.index', [
            'jenis' => $jenis,
            'documents' => $this->daftar($request, $jenis)->paginate(25)->withQueryString(),
            'openingEquity' => $jenis === Jenis::SaldoAwal ? $laporan->saldoAkun(Account::system('opening_equity')) : null,
        ]);
    }

    public function csv(Request $request, string $slug, Csv $csv): StreamedResponse
    {
        $jenis = $this->jenis($slug, 'lihat');
        $rekening = match ($jenis) {
            Jenis::Kas => [['Jenis', 'Rekening', 'Pihak'], fn ($d) => [$d->masuk() ? 'Penerimaan' : 'Pembayaran', $d->cashAccount->label(), $d->party]],
            Jenis::PindahGudang => [['Dari', 'Ke'], fn ($d) => [$d->fromWarehouse->name, $d->toWarehouse->name]],
            Jenis::StokAwal, Jenis::Penyesuaian, Jenis::Opname => [['Gudang'], fn ($d) => [$d->warehouse->name]],
            Jenis::Transfer => [['Dari', 'Ke', 'Biaya'], fn ($d) => [$d->from->label(), $d->to->label(), $d->fee]],
            default => [[], fn () => []],
        };

        return $csv->download($slug, ['Tanggal', 'Nomor', ...$rekening[0], 'Keterangan', 'Status', 'Jumlah'], $this->daftar($request, $jenis)->lazy(500)
            ->map(fn ($d) => [$d->date->format('d/m/Y'), $d->number ?? 'Draf', ...$rekening[1]($d), $d->memo, $d->statusName(), $jenis->berstok() ? $d->ringkas() : $d->nilai()]));
    }

    private function daftar(Request $request, Jenis $jenis): Builder
    {
        $status = $this->teks($request, 'status');
        $cari = $this->teks($request, 'q');
        $dari = $this->tanggal($request, 'from');
        $sampai = $this->tanggal($request, 'to');
        $arah = $this->teks($request, 'arah');
        $berbaris = in_array($jenis, [Jenis::Jurnal, Jenis::SaldoAwal], true);

        return $jenis->model()::query()
            ->when(in_array($status, ['draft', 'posted', 'void'], true), fn ($q) => $q->where('status', $status))
            ->when(in_array($jenis, [Jenis::Kas, Jenis::Penyesuaian], true) && in_array($arah, ['in', 'out'], true), fn ($q) => $q->where('direction', $arah))
            ->when($dari, fn ($q) => $q->where('date', '>=', $dari->toDateString()))
            ->when($sampai, fn ($q) => $q->where('date', '<=', $sampai->toDateString()))
            ->when($cari !== '', function ($q) use ($cari, $jenis) {
                $seperti = '%'.addcslashes($cari, '%_\\').'%';
                $q->where(fn ($q) => $q->where('number', 'like', $seperti)->orWhere('memo', 'like', $seperti)
                    ->when($jenis === Jenis::Kas, fn ($q) => $q->orWhere('party', 'like', $seperti)));
            })
            ->when($berbaris, fn ($q) => $q->withSum('lines', 'debit')->withSum('lines', 'credit'))
            ->when($jenis === Jenis::Kas, fn ($q) => $q->with('cashAccount'))
            ->when($jenis === Jenis::Transfer, fn ($q) => $q->with('from', 'to'))
            ->when($jenis->berstok(), fn ($q) => $q->withCount('lines')->with($jenis === Jenis::PindahGudang ? ['fromWarehouse', 'toWarehouse'] : ['warehouse']))
            ->orderByDesc('date')->orderByDesc('id');
    }

    public function create(Request $request, string $slug): View
    {
        $jenis = $this->jenis($slug, 'kelola');
        $dokumen = new ($jenis->model())(['date' => today()->toDateString(), 'status' => 'draft']);
        if (in_array($jenis, [Jenis::Kas, Jenis::Penyesuaian], true)) {
            $dokumen->direction = $this->teks($request, 'arah') === 'in' ? 'in' : 'out';
        }

        return $this->form($jenis, $dokumen);
    }

    public function store(Request $request, string $slug): RedirectResponse
    {
        return $this->simpan($request, $this->jenis($slug, 'kelola'));
    }

    public function show(string $slug, int $id): View
    {
        $jenis = $this->jenis($slug, 'lihat');

        $dokumen = $this->lengkap($jenis, $id);

        return view('dokumen.show', ['jenis' => $jenis, 'document' => $dokumen, 'history' => ActivityLog::where('subject_type', $dokumen->getTable())
            ->where('subject_id', $id)->orderBy('id')->get()]);
    }

    public function print(string $slug, int $id): View
    {
        $jenis = $this->jenis($slug, 'lihat');
        $dokumen = $this->lengkap($jenis, $id);
        abort_if($dokumen->isDraft(), 404);

        return view('dokumen.cetak', ['jenis' => $jenis, 'document' => $dokumen, 'company' => Setting::company()]);
    }

    public function edit(string $slug, int $id): View|RedirectResponse
    {
        $jenis = $this->jenis($slug, 'kelola');
        $dokumen = $this->cari($jenis, $id);

        return $dokumen->isDraft() ? $this->form($jenis, $dokumen)
            : redirect()->route('dokumen.show', [$slug, $id])->with('error', 'Hanya draf yang bisa diedit. Batalkan lalu salin dokumen ini.');
    }

    public function update(Request $request, string $slug, int $id): RedirectResponse
    {
        return $this->simpan($request, $this->jenis($slug, 'kelola'), $id);
    }

    public function destroy(string $slug, int $id): RedirectResponse
    {
        $jenis = $this->jenis($slug, 'kelola');
        $dihapus = DB::transaction(function () use ($jenis, $id) {
            $dokumen = $jenis->model()::lockForUpdate()->findOrFail($id);
            if (! $dokumen->isDraft() || $dokumen->attachments()->exists()) {
                return false;
            }

            return $dokumen->delete();
        });

        return $dihapus ? redirect()->route('dokumen.index', $slug)->with('success', 'Draf dihapus.')
            : back()->with('error', 'Hanya draf tanpa lampiran yang bisa dihapus.');
    }

    public function post(Request $request, string $slug, int $id): RedirectResponse
    {
        $jenis = $this->jenis($slug, 'berlakukan');
        $dokumen = $this->cari($jenis, $id);
        $this->proses->berlakukan($dokumen, $request->user());

        return $this->selesai($dokumen, redirect()->route('dokumen.show', [$slug, $id]));
    }

    public function void(Request $request, string $slug, int $id): RedirectResponse
    {
        $jenis = $this->jenis($slug, 'berlakukan');
        $data = $request->validate(['reason' => 'required|string|min:3|max:500']);
        $dokumen = $this->cari($jenis, $id);
        $this->proses->batalkan($dokumen, $data['reason'], $request->user());

        return redirect()->route('dokumen.show', [$slug, $id])->with('success', "{$dokumen->number} dibatalkan.");
    }

    /** Keterangan boleh diperbaiki kapan saja. Jurnalnya tidak berubah. */
    public function memo(Request $request, string $slug, int $id): RedirectResponse
    {
        $dokumen = $this->cari($this->jenis($slug, 'kelola'), $id);
        $dokumen->update($request->validate(['memo' => 'nullable|string|max:500']));

        return back()->with('success', 'Keterangan disimpan.');
    }

    public function copy(Request $request, string $slug, int $id): RedirectResponse
    {
        $jenis = $this->jenis($slug, 'kelola');
        $baru = $this->proses->salin($this->cari($jenis, $id), $request->user());

        return redirect()->route('dokumen.edit', [$slug, $baru->id])->with('success', 'Salinan dibuat sebagai draf.');
    }

    private function simpan(Request $request, Jenis $jenis, ?int $id = null): RedirectResponse
    {
        $dokumen = $this->formulir->simpan($jenis, $request, $request->user(), $id);
        $tujuan = redirect()->route('dokumen.show', [$jenis->slug(), $dokumen->id]);

        if (! $request->boolean('post') || ! $request->user()->can($jenis->akses()[2])) {
            return $tujuan->with('success', 'Draf disimpan.');
        }

        try {
            $this->proses->berlakukan($dokumen, $request->user());
        } catch (ValidationException $e) {
            // Isian sudah aman sebagai draf; tampilkan alasan belum bisa berlaku.
            return redirect()->route('dokumen.edit', [$jenis->slug(), $dokumen->id])->withErrors($e->errors())->with('error', 'Tersimpan sebagai draf, tetapi belum bisa diberlakukan.');
        }

        return $this->selesai($dokumen, $tujuan);
    }

    /** Saldo minus boleh, karena rekening bisa terlambat dicatat, tetapi pengguna perlu tahu. */
    private function selesai(Model $dokumen, RedirectResponse $tujuan): RedirectResponse
    {
        $laporan = app(Laporan::class);
        $minus = Account::cash()->whereIn('id', $dokumen->journals()->with('lines')->get()->flatMap->lines->pluck('account_id'))->get()
            ->filter(fn (Account $a) => $laporan->saldoAkun($a) < 0)->map(fn (Account $a) => $a->name.' '.rupiah($laporan->saldoAkun($a)));

        return $tujuan->with('success', "{$dokumen->number} sudah berlaku.")
            ->with('warning', $minus->isEmpty() ? null : 'Saldo rekening menjadi minus: '.$minus->join(', ').'.');
    }

    private function form(Jenis $jenis, Model $dokumen): View
    {
        return view('dokumen.form', ['jenis' => $jenis, 'document' => $dokumen, 'lines' => $dokumen->exists && method_exists($dokumen, 'lines') ? $dokumen->lines()->get() : collect()]
            + $this->formulir->pilihan($jenis));
    }

    private function jenis(string $slug, string $perlu): Jenis
    {
        $jenis = Jenis::fromSlug($slug);
        Gate::authorize($jenis->akses()[['lihat' => 0, 'kelola' => 1, 'berlakukan' => 2][$perlu]]);

        return $jenis;
    }

    private function cari(Jenis $jenis, int $id): Model
    {
        return $jenis->model()::findOrFail($id);
    }

    private function lengkap(Jenis $jenis, int $id): Model
    {
        return $jenis->model()::with(array_merge(['journals.lines.account', 'attachments', 'creator', 'poster', 'voider'], match ($jenis) {
            Jenis::Kas => ['cashAccount', 'lines.account'],
            Jenis::Transfer => ['from', 'to', 'feeAccount'],
            Jenis::PindahGudang => ['fromWarehouse', 'toWarehouse', 'lines.item'],
            Jenis::Penyesuaian => ['warehouse', 'account', 'lines.item'],
            Jenis::StokAwal, Jenis::Opname => ['warehouse', 'lines.item'],
            default => ['lines.account'],
        }))->findOrFail($id);
    }
}
