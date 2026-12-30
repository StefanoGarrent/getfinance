<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Contact;
use App\Models\Item;
use App\Models\Jenis;
use App\Models\Reimbursement;
use App\Models\Setting;
use App\Services\Laporan;
use App\Services\Pemeriksaan;
use App\Services\Sisa;
use App\Support\Sisi;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, Laporan $laporan): View
    {
        if (! $request->user()->can('lihat-pembukuan')) {
            $jenis = array_filter([Jenis::Penawaran, Jenis::PesananJual, Jenis::PesananBeli, Jenis::Pengiriman, Jenis::Penerimaan, Jenis::PindahGudang, Jenis::Penyesuaian, Jenis::Opname], fn (Jenis $j) => $request->user()->can($j->akses()[1]));

            $sisi = array_values(array_filter(Sisi::cases(), fn (Sisi $s) => $request->user()->can($s->jual() ? 'lihat-penjualan' : 'lihat-pembelian')));

            return view('dashboard.stok', ['bills' => array_map($this->tagihan(...), $sisi), 'low' => $this->menipis(), 'drafts' => $this->draf($jenis)]);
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
            'reimburse' => Reimbursement::unpaid()->toBase()->selectRaw('COUNT(*) as count, COALESCE(SUM(total), 0) as total')->first(),
            'bills' => collect(Sisi::cases())->mapWithKeys(fn (Sisi $s) => [$s->value => $this->tagihan($s)]),
            'check' => $request->user()->can('kelola-pembukuan') ? Pemeriksaan::terakhir() : null,
        ]);
    }

    /** @param  array<int, Jenis>  $jenis */
    private function draf(array $jenis): Collection
    {
        return collect($jenis)->flatMap(fn (Jenis $j) => $j->model()::where('status', 'draft')->latest('id')->limit(5)->get())->sortByDesc('created_at')->take(6);
    }

    /** @return array{side: Sisi, total: int, late: int, next: Collection} */
    private function tagihan(Sisi $sisi): array
    {
        $faktur = Sisa::tagihan($sisi)->orderBy('i.due_date')->get()->filter(fn ($f) => $f->sisa > 0);
        $nama = Contact::whereIn('id', $faktur->take(5)->pluck('contact_id'))->pluck('name', 'id');

        return ['side' => $sisi, 'total' => (int) $faktur->sum('sisa'), 'late' => (int) $faktur->filter(fn ($f) => $f->due_date < today()->toDateString())->sum('sisa'),
            'next' => $faktur->take(5)->each(fn ($f) => $f->name = $nama[$f->contact_id])->values()];
    }

    private function menipis(): Collection
    {
        return Item::stocked()->where('min_stock', '>', 0)->whereColumn('qty', '<=', 'min_stock')->limit(6)->get();
    }
}
