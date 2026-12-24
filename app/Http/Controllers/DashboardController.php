<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Jenis;
use App\Models\Setting;
use App\Services\Laporan;
use App\Services\Pemeriksaan;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, Laporan $laporan): View
    {
        if (! $request->user()->can('lihat-pembukuan')) {
            return view('dashboard.kosong');
        }

        $hari = today()->toImmutable();
        $kas = $laporan->saldoKas($hari);

        return view('dashboard.index', [
            'startDate' => Setting::startDate(),
            'cash' => Account::cash()->get()->map(fn (Account $a) => ['account' => $a, 'balance' => $kas[$a->id] ?? 0]),
            'month' => $laporan->labaRugi($hari->startOfMonth(), $hari)['total'],
            'year' => $laporan->labaRugi($hari->startOfYear(), $hari)['total']['laba'],
            'chart' => $laporan->perBulan($hari->endOfMonth()),
            'drafts' => collect(Jenis::cases())->flatMap(fn (Jenis $j) => $j->model()::where('status', 'draft')->latest('id')->limit(5)->get())->sortByDesc('created_at')->take(6),
            'check' => $request->user()->can('kelola-pembukuan') ? Pemeriksaan::terakhir() : null,
        ]);
    }
}
