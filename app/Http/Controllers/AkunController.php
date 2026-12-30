<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\CashCategory;
use App\Services\DataInduk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

    public function store(Request $request, DataInduk $induk): RedirectResponse
    {
        $induk->akun(['is_header' => $request->boolean('is_header')] + $request->all());

        return redirect()->route('akun.index')->with('success', 'Akun ditambahkan.');
    }

    public function edit(int $id): View
    {
        return $this->form(Account::findOrFail($id));
    }

    public function update(Request $request, DataInduk $induk, int $id): RedirectResponse
    {
        DB::transaction(function () use ($request, $induk, $id) {
            $akun = Account::lockForUpdate()->findOrFail($id);
            $induk->akun(['is_header' => $request->boolean('is_header'), 'is_active' => $request->boolean('is_active')] + $request->all(), $akun);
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
        DB::transaction(function () use ($akun) {
            CashCategory::where('account_id', $akun->id)->get()->each->delete(); // keperluan bawaan yang belum pernah dipakai
            $akun->delete();
        });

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
}
