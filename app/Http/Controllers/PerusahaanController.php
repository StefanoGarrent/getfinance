<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Journal;
use App\Models\Setting;
use App\Models\StockMove;
use App\Services\MulaiResmi;
use App\Services\Pembukuan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PerusahaanController extends Controller
{
    public function edit(): View
    {
        return view('perusahaan', ['company' => Setting::company(), 'startDate' => Setting::startDate(), 'locked' => $this->sudahAdaTransaksi(), 'official' => MulaiResmi::sudah()]);
    }

    /** Sekali saja, dengan konfirmasi tertulis. */
    public function mulaiResmi(Request $request, MulaiResmi $mulai): RedirectResponse
    {
        abort_if(MulaiResmi::sudah(), 404);
        $request->validate(['confirm' => 'required|in:MULAI RESMI'], ['confirm.in' => 'Ketik MULAI RESMI persis seperti contoh.']);
        $mulai->jalankan();

        return redirect()->route('perusahaan')->with('success', 'Pembukuan resmi dimulai. Transaksi percobaan sudah dikosongkan. Periksa tanggal mulai, lalu isi saldo awal.');
    }

    private function sudahAdaTransaksi(): bool
    {
        return Journal::exists() || StockMove::exists();
    }

    public function update(Request $request, Pembukuan $buku): RedirectResponse
    {
        $data = $request->validate([
            'company_name' => 'required|string|max:200',
            'company_address' => 'nullable|string|max:500',
            'company_phone' => 'nullable|string|max:50',
            'company_email' => 'nullable|email|max:200',
            'company_npwp' => 'nullable|string|max:50',
            'start_date' => 'required|date_format:Y-m-d|after:1999-12-31|before:'.today()->addYear()->toDateString(),
        ]);

        DB::transaction(function () use ($data, $buku) {
            $buku->kunci();
            $lama = Setting::whereIn('key', array_keys($data))->pluck('value', 'key')->all();
            if (($lama['start_date'] ?? null) !== $data['start_date']) {
                if ($this->sudahAdaTransaksi()) {
                    throw ValidationException::withMessages(['start_date' => 'Tanggal mulai tidak bisa diganti karena sudah ada jurnal.']);
                }
                if (! str_ends_with($data['start_date'], '-01')) {
                    throw ValidationException::withMessages(['start_date' => 'Pembukuan harus mulai pada tanggal 1.']);
                }
            }
            $berubah = array_filter($data, fn ($v, $k) => ($lama[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH);
            foreach ($berubah as $key => $value) {
                Setting::put($key, $value);
            }
            if ($berubah !== []) {
                ActivityLog::tulis('diubah', new Setting(['key' => 'perusahaan']), ['lama' => array_intersect_key($lama, $berubah), 'baru' => $berubah]);
            }
        });

        return back()->with('success', 'Data perusahaan disimpan.');
    }
}
