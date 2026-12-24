<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Withholding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PphController extends Controller
{
    public function create(): View
    {
        return $this->form(new Withholding(['is_active' => true, 'prepaid_account_id' => Account::where('code', '1403')->value('id'), 'payable_account_id' => Account::where('code', '2105')->value('id')]));
    }

    public function store(Request $request): RedirectResponse
    {
        Withholding::create($this->validated($request) + ['is_active' => true]);

        return redirect()->route('pajak.index')->with('success', 'Jenis PPh ditambahkan.');
    }

    public function edit(int $id): View
    {
        return $this->form(Withholding::findOrFail($id));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        DB::transaction(function () use ($request, $id) {
            $pph = Withholding::lockForUpdate()->findOrFail($id);
            $pph->fill($this->validated($request, $pph) + ['is_active' => $request->boolean('is_active')]);
            if ($pph->isDirty('rate') && $pph->isUsed()) {
                throw ValidationException::withMessages(['rate' => 'Tarif ini sudah dipakai, jadi angkanya tidak bisa diubah. Buat jenis baru, lalu nonaktifkan yang ini.']);
            }
            $pph->save();
        });

        return redirect()->route('pajak.index')->with('success', 'Jenis PPh diperbarui.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $pph = Withholding::findOrFail($id);
        if ($pph->isUsed()) {
            return back()->with('error', 'Jenis PPh ini sudah dipakai. Nonaktifkan saja.');
        }
        $pph->delete();

        return redirect()->route('pajak.index')->with('success', 'Jenis PPh dihapus.');
    }

    private function form(Withholding $pph): View
    {
        return view('pajak.pph', ['pph' => $pph, 'prepaid' => $this->akun('aset_lancar')->get(), 'payable' => $this->akun('utang_lancar')->get()]);
    }

    private function akun(string $kelompok): Builder
    {
        return Account::selectable()->where('group', $kelompok);
    }

    private function validated(Request $request, ?Withholding $pph = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('withholdings')->ignore($pph)], 'rate' => ['required', 'string', 'regex:/^\d{1,2}(\.\d{1,3})?$/'],
            'prepaid_account_id' => 'required|integer', 'payable_account_id' => 'required|integer',
        ], ['rate.regex' => 'Tarif antara 0 dan 99,999 persen.']);
        $data['rate'] = bcadd($data['rate'], '0', 3);
        foreach (['prepaid_account_id' => 'aset_lancar', 'payable_account_id' => 'utang_lancar'] as $isian => $kelompok) {
            if (! $this->akun($kelompok)->whereKey($data[$isian])->exists()) {
                throw ValidationException::withMessages([$isian => 'Akun ini tidak bisa dipakai di sini.']);
            }
        }
        if (bccomp($data['rate'], '0', 3) <= 0) {
            throw ValidationException::withMessages(['rate' => 'Tarif harus lebih dari nol.']);
        }

        return $data;
    }
}
