<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Attachment;
use App\Models\CashEntry;
use App\Models\Jenis;
use App\Models\Payment;
use App\Models\Setting;
use App\Services\FormulirDagang;
use App\Services\FormulirDokumen;
use App\Services\Laporan;
use App\Services\ProsesDokumen;
use App\Services\Sisa;
use App\Services\Unduhan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Halaman yang sama untuk semua jenis dokumen. */
class DokumenController extends Controller
{
    public function __construct(private FormulirDokumen $formulir, private FormulirDagang $dagang, private ProsesDokumen $proses) {}

    public function index(Request $request, string $slug, Laporan $laporan): View
    {
        $jenis = $this->jenis($slug, 'lihat');
        if ($jenis->sisi()) {
            $daftar = $this->daftar($request, $jenis)->paginate(25)->withQueryString();

            return view('dokumen.index-dagang', ['jenis' => $jenis, 'documents' => $daftar] + $this->keadaan($jenis, $daftar->getCollection()));
        }

        return view('dokumen.index', [
            'jenis' => $jenis,
            'documents' => $this->daftar($request, $jenis)->paginate(25)->withQueryString(),
            'openingEquity' => $jenis === Jenis::SaldoAwal ? $laporan->saldoAkun(Account::system('opening_equity')) : null,
        ]);
    }

    public function csv(Request $request, string $slug, Unduhan $unduh): StreamedResponse
    {
        $jenis = $this->jenis($slug, 'lihat');
        if ($jenis->sisi()) {
            return $this->csvDagang($request, $jenis, $unduh);
        }
        $rekening = match ($jenis) {
            Jenis::Kas => [['Jenis', 'Rekening', 'Pihak'], fn ($d) => [$d->masuk() ? 'Penerimaan' : 'Pembayaran', $d->cashAccount->label(), $d->party]],
            Jenis::PindahGudang => [['Dari', 'Ke'], fn ($d) => [$d->fromWarehouse->name, $d->toWarehouse->name]],
            Jenis::StokAwal, Jenis::Penyesuaian, Jenis::Opname => [['Gudang'], fn ($d) => [$d->warehouse->name]],
            Jenis::Aset => [['Nama', 'Lokasi', 'Diperoleh', 'Akun'], fn ($d) => [$d->name, $d->location, $d->acquired_on->format('d/m/Y'), $d->assetAccount->label()]],
            Jenis::Pelepasan => [['Aset'], fn ($d) => [$d->asset->label()]],
            Jenis::Reimburse => [['Yang menalangi', 'Keadaan'], fn ($d) => [$d->party, $d->keadaan()]],
            Jenis::Transfer => [['Dari', 'Ke', 'Biaya'], fn ($d) => [$d->from->label(), $d->to->label(), $d->fee]],
            default => [[], fn () => []],
        };

        return $unduh->download($slug, ['Tanggal', 'Nomor', ...$rekening[0], 'Keterangan', 'Status', 'Jumlah'], $this->daftar($request, $jenis)->lazy(500)
            ->map(fn ($d) => [$d->date->format('d/m/Y'), $d->number ?? 'Draf', ...$rekening[1]($d), $d->memo, $d->statusName(), $jenis->berstok() ? $d->ringkas() : $d->nilai()]));
    }

    private function csvDagang(Request $request, Jenis $jenis, Unduhan $unduh): StreamedResponse
    {
        $faktur = $jenis->tahap() === 'faktur';
        $berharga = $jenis->tahap() !== 'kirim';

        return $unduh->download($jenis->slug(), ['Tanggal', 'Nomor', $jenis->sisi()->kontak(), 'Keterangan', 'Status', ...($berharga ? ['Jumlah'] : ['Isi']), ...($faktur ? ['Jatuh tempo', 'Sisa'] : [])], (function () use ($request, $jenis, $faktur, $berharga) {
            foreach ($this->daftar($request, $jenis)->lazy(300)->chunk(300) as $potongan) {
                $sisa = $faktur ? Sisa::faktur($potongan->pluck('id')->all()) : [];
                foreach ($potongan as $d) {
                    yield [$d->date->format('d/m/Y'), $d->number ?? 'Draf', $d->contact->name, $d->memo, $d->statusName(), $berharga ? $d->nilai() : $d->ringkas(), ...($faktur ? [$d->due_date->format('d/m/Y'), $sisa[$d->id] ?? null] : [])];
                }
            }
        })());
    }

    /** Sisa tagihan faktur, atau keadaan pesanan, untuk satu halaman daftar. */
    private function keadaan(Jenis $jenis, Collection $dokumen): array
    {
        if ($jenis->tahap() === 'faktur') {
            return ['due' => Sisa::faktur($dokumen->pluck('id')->all()), 'states' => []];
        }
        if ($jenis->tahap() !== 'pesanan' || $jenis === Jenis::Penawaran) {
            return ['due' => [], 'states' => []];
        }
        $dokumen->load('lines');
        $sisa = Sisa::pesanan($dokumen->flatMap->lines);

        return ['due' => [], 'states' => $dokumen->mapWithKeys(fn ($d) => [$d->id => $d->keadaan($sisa)])->all()];
    }

    /** Pesanan yang bersisa boleh ditutup, supaya tidak lagi ditawarkan untuk dikirim atau difakturkan. */
    public function close(string $slug, int $id): RedirectResponse
    {
        $jenis = $this->jenis($slug, 'berlakukan');
        abort_unless($jenis->tahap() === 'pesanan' && $jenis !== Jenis::Penawaran, 404);
        DB::transaction(function () use ($jenis, $id) {
            $pesanan = $jenis->model()::lockForUpdate()->findOrFail($id);
            abort_unless($pesanan->isPosted(), 404);
            $pesanan->update(['closed_at' => $pesanan->closed_at ? null : now()]);
        });

        return back()->with('success', 'Pesanan diperbarui.');
    }

    private function daftar(Request $request, Jenis $jenis): Builder
    {
        $status = $this->teks($request, 'status');
        $cari = $this->teks($request, 'q');
        $dari = $this->tanggal($request, 'from');
        $sampai = $this->tanggal($request, 'to');
        $arah = $this->teks($request, 'arah');
        $bayar = $this->teks($request, 'bayar');
        $berbaris = in_array($jenis, [Jenis::Jurnal, Jenis::SaldoAwal], true);

        return $jenis->model()::query()
            ->when(in_array($status, ['draft', 'posted', 'void'], true), fn ($q) => $q->where('status', $status))
            ->when(in_array($jenis, [Jenis::Kas, Jenis::Penyesuaian], true) && in_array($arah, ['in', 'out'], true), fn ($q) => $q->where('direction', $arah))
            ->when($dari, fn ($q) => $q->where('date', '>=', $dari->toDateString()))
            ->when($sampai, fn ($q) => $q->where('date', '<=', $sampai->toDateString()))
            ->when($cari !== '', function ($q) use ($cari, $jenis) {
                $seperti = '%'.addcslashes($cari, '%_\\').'%';
                $q->where(fn ($q) => $q->where('number', 'like', $seperti)->orWhere('memo', 'like', $seperti)
                    ->when(in_array($jenis, [Jenis::Kas, Jenis::Reimburse], true), fn ($q) => $q->orWhere('party', 'like', $seperti))
                    ->when($jenis === Jenis::Aset, fn ($q) => $q->orWhere('name', 'like', $seperti))
                    ->when($jenis->sisi(), fn ($q) => $q->orWhereHas('contact', fn ($q) => $q->where('name', 'like', $seperti))));
            })
            ->when($jenis->sisi(), fn ($q) => $q->with('contact')->when($jenis->tahap() === 'kirim', fn ($q) => $q->withCount('lines')))
            ->when($jenis->tahap() === 'faktur' && in_array($bayar, ['belum', 'lewat'], true), fn ($q) => $q->whereIn('id', DB::query()->fromSub(Sisa::tagihan($jenis->sisi()), 't')->where('sisa', '>', 0)
                ->when($bayar === 'lewat', fn ($q) => $q->where('due_date', '<', today()->toDateString()))->select('id')))
            ->when($berbaris, fn ($q) => $q->withSum('lines', 'debit')->withSum('lines', 'credit'))
            ->when($jenis === Jenis::Kas, fn ($q) => $q->with('cashAccount'))
            ->when($jenis === Jenis::Reimburse, fn ($q) => $q->with('payments')->when($bayar === 'belum', fn ($q) => $q->unpaid()))
            ->when($jenis === Jenis::Transfer, fn ($q) => $q->with('from', 'to'))
            ->when($jenis === Jenis::Aset, fn ($q) => $q->with('assetAccount'))
            ->when($jenis === Jenis::Pelepasan, fn ($q) => $q->with('asset'))
            ->when($jenis->berstok(), fn ($q) => $q->withCount('lines')->with($jenis === Jenis::PindahGudang ? ['fromWarehouse', 'toWarehouse'] : ['warehouse']))
            ->orderByDesc('date')->orderByDesc('id');
    }

    public function create(Request $request, string $slug): View
    {
        $jenis = $this->jenis($slug, 'kelola');
        if ($jenis->sisi()) {
            return $this->formDagang($jenis, ...$this->dagang->awal($jenis, $request));
        }
        $dokumen = new ($jenis->model())(['date' => today()->toDateString(), 'status' => 'draft']);
        if (in_array($jenis, [Jenis::Kas, Jenis::Penyesuaian], true)) {
            $dokumen->direction = $this->teks($request, 'arah') === 'in' ? 'in' : 'out';
        }

        if ($jenis === Jenis::Pelepasan && ctype_digit($aset = $this->teks($request, 'aset'))) {
            $dokumen->asset_id = (int) $aset;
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

        return view('dokumen.show', ['jenis' => $jenis, 'document' => $dokumen, 'cashAccounts' => $jenis === Jenis::Reimburse ? Account::cash()->where('is_active', true)->get() : collect(), 'history' => ActivityLog::where('subject_type', $dokumen->getTable())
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
        // Bukti potong PPh sering menyusul, jadi nomornya boleh diisi belakangan.
        $dokumen->update($request->validate(['memo' => 'nullable|string|max:500'] + ($dokumen instanceof Payment && $dokumen->withheld ? ['withholding_ref' => 'nullable|string|max:100'] : [])));

        return back()->with('success', 'Keterangan disimpan.');
    }

    public function copy(Request $request, string $slug, int $id): RedirectResponse
    {
        $jenis = $this->jenis($slug, 'kelola');
        $asal = $this->cari($jenis, $id);
        if ($asal instanceof CashEntry && $asal->reimbursement_id) {
            return redirect()->route('dokumen.show', ['reimburse', $asal->reimbursement_id])->with('error', 'Pembayaran reimburse tidak disalin. Bayar lagi dari halaman ini.');
        }
        $baru = $this->proses->salin($asal, $request->user());

        return redirect()->route('dokumen.edit', [$slug, $baru->id])->with('success', 'Salinan dibuat sebagai draf.');
    }

    private function simpan(Request $request, Jenis $jenis, ?int $id = null): RedirectResponse
    {
        $lampiran = $request->validate(['lampiran' => 'nullable|'.Attachment::ATURAN], array_combine(array_map(fn ($k) => "lampiran.$k", array_keys(Attachment::PESAN)), Attachment::PESAN))['lampiran'] ?? null;
        $dokumen = $this->formulir->simpan($jenis, $request, $request->user(), $id);
        if ($lampiran) {
            Attachment::simpan($dokumen, $lampiran, $request->user());
        }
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

    private function formDagang(Jenis $jenis, Model $dokumen, array $baris): View
    {
        $baris = is_array(old('lines')) ? old('lines') : $baris;
        foreach (['contact_id', 'invoice_id', 'shipment_id', 'order_id', 'quote_id'] as $kolom) {
            if (is_numeric(old($kolom)) && $dokumen->$kolom === null) {
                $dokumen->$kolom = (int) old($kolom);
            }
        }

        return view('dokumen.form-dagang', ['jenis' => $jenis, 'document' => $dokumen, 'materials' => $dokumen->exists || $baris !== [] ? collect() : $this->dagang->bahan($jenis)]
            + $this->dagang->pilihan($jenis, $dokumen, $baris, auth()->user()));
    }

    private function form(Jenis $jenis, Model $dokumen): View
    {
        if ($jenis->sisi()) {
            return $this->formDagang($jenis, $dokumen, $dokumen->lines()->get()->map(fn ($l) => ['saved' => '1'] + $l->attributesToArray())->all());
        }

        return view('dokumen.form', ['jenis' => $jenis, 'document' => $dokumen, 'lines' => $dokumen->exists && method_exists($dokumen, 'lines') ? $dokumen->lines()->get() : collect()]
            + $this->formulir->pilihan($jenis, $dokumen));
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
            Jenis::Kas => ['cashAccount', 'lines.account', 'lines.category', 'reimbursement'],
            Jenis::Reimburse => ['lines.account', 'lines.category', 'payments'],
            Jenis::Transfer => ['from', 'to', 'feeAccount'],
            Jenis::Aset => ['assetAccount', 'accumulatedAccount', 'expenseAccount', 'offsetAccount'],
            Jenis::Penyusutan => ['lines.asset'],
            Jenis::Pelepasan => ['asset', 'cashAccount', 'resultAccount'],
            Jenis::PindahGudang => ['fromWarehouse', 'toWarehouse', 'lines.item'],
            Jenis::Penyesuaian => ['warehouse', 'account', 'lines.item'],
            Jenis::StokAwal, Jenis::Opname => ['warehouse', 'lines.item'],
            Jenis::Jurnal, Jenis::SaldoAwal => ['lines.account'],
            default => ['contact', ...match ($jenis->tahap()) {
                'pesanan' => ['lines.item', 'lines.taxRate'],
                'kirim' => ['lines.item', 'warehouse'],
                'faktur' => ['lines.item', 'lines.account', 'lines.taxRate', 'warehouse'],
                'retur' => ['lines.item', 'warehouse'],
                'bayar' => ['lines', 'cashAccount', 'discountAccount', 'withholding'],
                'saldo' => ['lines', 'invoice'],
                'kembali' => ['lines', 'cashAccount'],
            }],
        }))->findOrFail($id);
    }
}
