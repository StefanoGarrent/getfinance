<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Item;
use App\Models\Jenis;
use App\Models\Setting;
use App\Services\Laporan;
use App\Services\Pemeriksaan;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, Laporan $laporan): View
    {
        if (! $request->user()->can('lihat-pembukuan')) {
            $jenis = array_filter([Jenis::PindahGudang, Jenis::Penyesuaian, Jenis::Opname], fn (Jenis $j) => $request->user()->can($j->akses()[1]));

            return view('dashboard.stok', ['low' => $this->menipis(), 'drafts' => $this->draf($jenis)]);
        }

        $hari = today()->toImmutable();
        $kas = $laporan->saldoKas($hari);

        return view('dashboard.index', [
            'startDate' => Setting::startDate(),
            'cash' => Account::cash()->get()->map(fn (Account $a) => ['account' => $a, 'balance' => $kas[$a->id] ?? 0]),
            'month' => $laporan->labaRugi($hari->startOfMonth(), $hari)['total'],
            'year' => $laporan->labaRugi($hari->startOfYear(), $hari)['total']['laba'],
            'chart' => $laporan->perBulan($hari->endOfMonth()),
            'drafts' => $this->draf(Jenis::cases()),
            'low' => $this->menipis(),
            'check' => $request->user()->can('kelola-pembukuan') ? Pemeriksaan::terakhir() : null,
        ]);
    }

    /** @param  array<int, Jenis>  $jenis */
    private function draf(array $jenis): Collection
    {
        return collect($jenis)->flatMap(fn (Jenis $j) => $j->model()::where('status', 'draft')->latest('id')->limit(5)->get())->sortByDesc('created_at')->take(6);
    }

    private function menipis(): Collection
    {
        return Item::stocked()->where('min_stock', '>', 0)->whereColumn('qty', '<=', 'min_stock')->limit(6)->get();
    }
}
