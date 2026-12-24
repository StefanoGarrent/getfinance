<?php

namespace App\Http\Controllers;

use App\Models\Account;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AkunController extends Controller
{
    public function index(): View
    {
        return view('akun.index', ['groups' => Account::orderBy('code')->get()->groupBy('group')]);
    }

    public function create(Request $request): View
    {
        $group = $this->teks($request, 'group');

        return $this->form(new Account(['is_postable' => true, 'is_active' => true, 'group' => isset(Account::GROUPS[$group]) ? $group : 'beban']));
    }

    public function store(Request $request): RedirectResponse
    {
        Account::create($this->validated($request));

        return redirect()->route('akun.index')->with('success', 'Akun ditambahkan.');
    }

    public function edit(int $id): View
    {
        return $this->form(Account::findOrFail($id));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        DB::transaction(function () use ($request, $id) {
            $akun = Account::lockForUpdate()->findOrFail($id);
            $akun->update($this->validated($request, $akun));
        });

        return redirect()->route('akun.index')->with('success', 'Akun diperbarui.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $akun = Account::findOrFail($id);
        $sebab = match (true) {
            $akun->system_key !== null => 'Akun ini dipakai aplikasi, jadi tidak bisa dihapus.',
            $akun->children()->exists() => 'Akun ini masih punya akun di bawahnya.',
            $akun->isUsed() => 'Akun ini sudah dipakai. Nonaktifkan saja lewat Edit.',
            default => null,
        };
        if ($sebab) {
            return back()->with('error', $sebab);
        }
        $akun->delete();

        return redirect()->route('akun.index')->with('success', 'Akun dihapus.');
    }

    private function form(Account $akun): View
    {
        return view('akun.form', [
            'account' => $akun,
            'locked' => $akun->exists && ($akun->system_key !== null || $akun->isUsed() || $akun->children()->exists()),
            'parents' => Account::where('is_postable', false)->when($akun->exists, fn ($q) => $q->whereKeyNot($akun->id))->orderBy('code')->get(),
        ]);
    }

    private function validated(Request $request, ?Account $akun = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'regex:/^[A-Za-z0-9.-]{1,20}$/', Rule::unique('accounts')->ignore($akun)],
            'name' => 'required|string|max:150',
            'group' => ['required', Rule::in(array_keys(Account::GROUPS))],
            'parent_id' => 'nullable|integer',
            'bank_name' => 'nullable|string|max:100',
            'bank_number' => 'nullable|string|max:50',
            'bank_holder' => 'nullable|string|max:150',
        ], ['code.regex' => 'Kode akun 1-20 karakter: huruf, angka, titik, atau strip.']);
        $data['is_postable'] = ! $request->boolean('is_header');
        $data['is_active'] = $akun ? $request->boolean('is_active') : true;

        $tolak = fn (string $isian, string $pesan) => throw ValidationException::withMessages([$isian => $pesan]);

        if ($data['parent_id'] ?? null) {
            $induk = Account::find($data['parent_id']);
            if (! $induk || $induk->is_postable || $induk->group !== $data['group']) {
                $tolak('parent_id', 'Akun induk harus berupa judul dalam kelompok yang sama.');
            }
            for ($x = $induk; $x; $x = $x->parent()->first()) {
                if ($akun && $x->is($akun)) {
                    $tolak('parent_id', 'Akun tidak bisa berada di bawah dirinya sendiri.');
                }
            }
        } else {
            $data['parent_id'] = null;
        }

        if ($akun) {
            if (($akun->system_key || $akun->isUsed() || $akun->children()->exists())
                && ($data['group'] !== $akun->group || $data['is_postable'] !== $akun->is_postable)) {
                $tolak('group', 'Kelompok dan jenis akun ini tidak bisa diganti karena sudah dipakai.');
            }
            if ($akun->system_key && ! $data['is_active']) {
                $tolak('is_active', 'Akun ini dipakai aplikasi, jadi tidak bisa dinonaktifkan.');
            }
        }

        return $data;
    }
}
