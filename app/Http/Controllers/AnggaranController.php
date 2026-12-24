<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Budget;
use App\Services\Laporan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AnggaranController extends Controller
{
    public function index(Request $request): View
    {
        $tahun = $this->tahun($request);

        return view('anggaran.index', ['year' => $tahun, 'accounts' => $this->akun($tahun)->get(), 'hasPrevious' => $this->anggaran($tahun - 1)->exists(),
            'totals' => $this->anggaran($tahun)->groupBy('account_id')->selectRaw('account_id, SUM(amount) as n')->pluck('n', 'account_id')]);
    }

    public function edit(int $tahun, int $id, Laporan $laporan): View
    {
        $akun = $this->akun($tahun)->findOrFail($id);

        return view('anggaran.form', ['year' => $tahun, 'account' => $akun, 'amounts' => $this->anggaran($tahun)->where('account_id', $id)->pluck('amount', 'month'),
            'previous' => $laporan->labaRugiPerBulan($tahun - 1, $akun)]);
    }

    public function update(Request $request, int $tahun, int $id): RedirectResponse
    {
        $akun = $this->akun($tahun)->findOrFail($id);
        $data = $request->validate(['amounts' => 'required|array|size:12', 'amounts.*' => 'nullable|'.$this->aturanUang()]);
        DB::transaction(function () use ($akun, $tahun, $data) {
            $lama = $this->anggaran($tahun)->where('account_id', $akun->id)->orderBy('month')->pluck('amount', 'month')->all();
            $baru = [];
            foreach (range(1, 12) as $b) {
                if ($n = (int) ($data['amounts'][$b] ?? 0)) {
                    $baru[sprintf('%d-%02d', $tahun, $b)] = $n;
                }
            }
            $this->anggaran($tahun)->where('account_id', $akun->id)->delete();
            Budget::insert(array_map(fn ($m, $n) => ['account_id' => $akun->id, 'month' => $m, 'amount' => $n], array_keys($baru), $baru));
            if ($baru !== $lama) {
                ActivityLog::tulis('diubah anggarannya', $akun, ['lama' => $lama, 'baru' => $baru]);
            }
        });

        return redirect()->route('anggaran.index', ['tahun' => $tahun])->with('success', "Anggaran {$akun->name} disimpan.");
    }

    /** Isi tahun yang masih kosong dari anggaran tahun sebelumnya. */
    public function copy(Request $request, int $tahun): RedirectResponse
    {
        $data = $request->validate(['naik' => 'nullable|integer|min:-90|max:500']);
        $jumlah = DB::transaction(function () use ($tahun, $data) {
            if ($this->anggaran($tahun)->exists()) {
                return null;
            }
            $baris = $this->anggaran($tahun - 1)->get()->map(fn ($b) => ['account_id' => $b->account_id, 'month' => $tahun.substr($b->month, 4), 'amount' => (int) round($b->amount * (100 + (int) ($data['naik'] ?? 0)) / 100)])->filter(fn ($b) => $b['amount'] > 0);
            Budget::insert($baris->values()->all());

            return $baris->count();
        });

        return redirect()->route('anggaran.index', ['tahun' => $tahun])->with(...($jumlah ? ['success', 'Anggaran disalin dari tahun '.($tahun - 1).'.'] : ['error', $jumlah === null ? "Anggaran $tahun sudah ada isinya." : 'Tidak ada anggaran yang bisa disalin.']));
    }

    private function tahun(Request $request): int
    {
        $t = $this->teks($request, 'tahun');

        return ctype_digit($t) && $t >= 2000 && $t <= 2100 ? (int) $t : CarbonImmutable::today()->year;
    }

    private function anggaran(int $tahun): Builder
    {
        return Budget::whereBetween('month', ["$tahun-01", "$tahun-12"]);
    }

    private function akun(int $tahun): Builder
    {
        return Account::whereIn('group', Account::groupsOf('pendapatan', 'beban'))->where('is_postable', true)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $this->anggaran($tahun)->select('account_id')))->orderBy('code');
    }
}
