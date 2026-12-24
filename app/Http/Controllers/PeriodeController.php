<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Jenis;
use App\Models\Period;
use App\Models\Setting;
use App\Services\Pembukuan;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PeriodeController extends Controller
{
    public function index(): View
    {
        $berikut = $this->berikut();
        $draf = $berikut ? collect(Jenis::cases())->sum(fn (Jenis $j) => $j->model()::where('status', 'draft')
            ->whereBetween('date', [$berikut->toDateString(), $berikut->endOfMonth()->toDateString()])->count()) : 0;

        return view('periode', ['periods' => Period::with('closer:id,name')->orderByDesc('month')->get(), 'next' => $berikut, 'drafts' => $draf]);
    }

    public function store(Request $request, Pembukuan $buku): RedirectResponse
    {
        $bulan = DB::transaction(function () use ($request, $buku) {
            $buku->kunci();
            $berikut = $this->berikut();
            // Bulan yang dikirim harus sama dengan yang dilihat pengguna, supaya tekan dua kali tidak menutup dua bulan.
            if (! $berikut || $request->input('month') !== $berikut->format('Y-m')) {
                return null;
            }
            $periode = Period::create(['month' => $berikut->format('Y-m'), 'closed_by' => $request->user()->id, 'closed_at' => now()]);
            ActivityLog::tulis('ditutup', $periode);

            return $berikut;
        });

        return $bulan
            ? back()->with('success', 'Periode '.$bulan->translatedFormat('F Y').' ditutup.')
            : back()->with('error', 'Periode itu belum bisa ditutup. Muat ulang halaman ini.');
    }

    public function destroy(Request $request, Pembukuan $buku): RedirectResponse
    {
        $dibuka = DB::transaction(function () use ($request, $buku) {
            $buku->kunci();
            $terakhir = Period::orderByDesc('month')->first();
            if (! $terakhir || $request->input('month') !== $terakhir->month) {
                return null;
            }
            $terakhir->delete();
            ActivityLog::tulis('dibuka', $terakhir);

            return $terakhir->month;
        });

        return $dibuka ? back()->with('success', "Periode {$dibuka} dibuka lagi.") : back()->with('error', 'Hanya periode terakhir yang bisa dibuka.');
    }

    /** Bulan berikutnya yang bisa ditutup, hanya jika sudah berakhir. */
    private function berikut(): ?CarbonImmutable
    {
        $terakhir = Period::lastClosed();
        $berikut = $terakhir ? CarbonImmutable::parse($terakhir.'-01')->addMonth() : Setting::startDate();

        return $berikut && $berikut->endOfMonth()->isPast() ? $berikut : null;
    }
}
