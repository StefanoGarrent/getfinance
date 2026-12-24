<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\Tax;
use App\Models\Withholding;
use App\Support\Ppn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PajakController extends Controller
{
    public function index(): View
    {
        return view('pajak.index', ['settings' => Ppn::pengaturan(), 'taxes' => Tax::orderByDesc('is_active')->orderBy('id')->get(), 'withholdings' => Withholding::orderByDesc('is_active')->orderBy('name')->get()]);
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate(['ppn_bawaan' => ['nullable', 'integer', Rule::exists('taxes', 'id')->where('is_active', true)]]);
        $baru = ['ppn_aktif' => $request->boolean('ppn_aktif') ? '1' : '0', 'ppn_bawaan' => isset($data['ppn_bawaan']) ? (string) $data['ppn_bawaan'] : null,
            'ppn_termasuk' => $request->boolean('ppn_termasuk') ? '1' : '0', 'ppn_uang_muka' => $request->boolean('ppn_uang_muka') ? '1' : '0'];
        DB::transaction(function () use ($baru) {
            $lama = Setting::whereIn('key', Ppn::PENGATURAN)->pluck('value', 'key')->all();
            $berubah = array_filter($baru, fn ($v, $k) => ($lama[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH);
            foreach ($berubah as $kunci => $nilai) {
                Setting::put($kunci, $nilai);
            }
            if ($berubah !== []) {
                ActivityLog::tulis('diubah', new Setting(['key' => 'pengaturan PPN']), ['lama' => array_intersect_key($lama, $berubah), 'baru' => $berubah]);
            }
        });

        return back()->with('success', $baru['ppn_aktif'] === '1' ? 'Pengaturan disimpan. PPN aktif untuk dokumen baru.' : 'Pengaturan disimpan. PPN tidak dipakai di dokumen baru.');
    }

    public function create(): View
    {
        return view('pajak.form', ['tax' => new Tax(['base_num' => 1, 'base_den' => 1, 'is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        Tax::create($this->validated($request) + ['is_active' => true]);

        return redirect()->route('pajak.index')->with('success', 'Tarif ditambahkan.');
    }

    public function edit(int $id): View
    {
        return view('pajak.form', ['tax' => Tax::findOrFail($id)]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        DB::transaction(function () use ($request, $id) {
            $pajak = Tax::lockForUpdate()->findOrFail($id);
            $data = $this->validated($request, $pajak);
            $pajak->fill($data);
            if ($pajak->isDirty(['rate', 'base_num', 'base_den']) && $pajak->isUsed()) {
                throw ValidationException::withMessages(['rate' => 'Tarif ini sudah dipakai, jadi angkanya tidak bisa diubah. Buat tarif baru, lalu nonaktifkan yang ini.']);
            }
            $aktif = $request->boolean('is_active');
            if (! $aktif && Ppn::pengaturan()['bawaan'] === $id) {
                throw ValidationException::withMessages(['is_active' => 'Tarif ini masih menjadi tarif bawaan. Ganti dulu tarif bawaannya.']);
            }
            $pajak->is_active = $aktif;
            $pajak->save();
        });

        return redirect()->route('pajak.index')->with('success', 'Tarif diperbarui.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $pajak = Tax::findOrFail($id);
        if ($pajak->isUsed() || Ppn::pengaturan()['bawaan'] === $id) {
            return back()->with('error', 'Tarif ini masih dipakai. Nonaktifkan saja.');
        }
        $pajak->delete();

        return redirect()->route('pajak.index')->with('success', 'Tarif dihapus.');
    }

    private function validated(Request $request, ?Tax $pajak = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('taxes')->ignore($pajak)],
            'rate' => ['required', 'string', 'regex:/^\d{1,2}(\.\d{1,3})?$/'],
            'base_num' => 'required|integer|min:1|max:1000', 'base_den' => 'required|integer|min:1|max:1000|gte:base_num',
        ], ['rate.regex' => 'Tarif antara 0 dan 99,999 persen.', 'base_den.gte' => 'Dasar pengenaan tidak boleh lebih dari seluruh nilai.']);
        if (bccomp($data['rate'], '0', 3) <= 0) {
            throw ValidationException::withMessages(['rate' => 'Tarif harus lebih dari nol. Untuk tanpa pajak, pilih Tanpa pajak di dokumen.']);
        }
        $data['rate'] = bcadd($data['rate'], '0', 3); // supaya tarif yang sama tidak dianggap berubah
        $data['base_num'] = (int) $data['base_num'];
        $data['base_den'] = (int) $data['base_den'];

        return $data;
    }
}
