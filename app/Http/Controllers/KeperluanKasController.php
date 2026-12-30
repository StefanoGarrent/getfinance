<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\CashCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class KeperluanKasController extends Controller
{
    public function index(): View
    {
        return view('keperluan.index', ['categories' => CashCategory::with('account')->orderByDesc('is_active')->orderBy('id')->get()->groupBy('direction')]);
    }

    public function create(Request $request): View
    {
        return $this->form(new CashCategory(['direction' => $this->teks($request, 'arah') === 'in' ? 'in' : 'out', 'is_active' => true]));
    }

    public function store(Request $request): RedirectResponse
    {
        CashCategory::create($this->validated($request) + ['is_active' => true]);

        return redirect()->route('keperluan.index')->with('success', 'Keperluan ditambahkan.');
    }

    public function edit(int $id): View
    {
        return $this->form(CashCategory::findOrFail($id));
    }

    /** Mengganti akun hanya berlaku untuk catatan baru; yang sudah berlaku tetap di akun lamanya. */
    public function update(Request $request, int $id): RedirectResponse
    {
        $keperluan = CashCategory::findOrFail($id);
        $keperluan->update($this->validated($request, $keperluan) + ['is_active' => $request->boolean('is_active')]);

        return redirect()->route('keperluan.index')->with('success', 'Keperluan diperbarui.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $keperluan = CashCategory::findOrFail($id);
        if ($keperluan->isUsed()) {
            return back()->with('error', 'Keperluan ini sudah pernah dipakai. Nonaktifkan saja.');
        }
        $keperluan->delete();

        return redirect()->route('keperluan.index')->with('success', 'Keperluan dihapus.');
    }

    private function form(CashCategory $keperluan): View
    {
        return view('keperluan.form', ['category' => $keperluan, 'accounts' => $this->akun()->get()]);
    }

    private function akun(): Builder
    {
        return Account::selectable()->where('group', '!=', 'kas_bank');
    }

    private function validated(Request $request, ?CashCategory $lama = null): array
    {
        $arah = $lama->direction ?? $request->input('direction');
        $data = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('cash_categories')->where('direction', $arah)->ignore($lama)], 'account_id' => 'required|integer'] + ($lama ? [] : ['direction' => 'required|in:in,out']));
        if (! $this->akun()->whereKey($data['account_id'])->exists()) {
            throw ValidationException::withMessages(['account_id' => 'Akun ini tidak bisa dipakai di sini.']);
        }

        return $data;
    }
}
