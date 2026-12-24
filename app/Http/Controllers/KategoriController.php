<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\ItemCategory;
use App\Models\JournalLine;
use App\Services\Pembukuan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class KategoriController extends Controller
{
    public function index(): View
    {
        return view('kategori.index', ['categories' => ItemCategory::with('inventoryAccount', 'cogsAccount', 'salesAccount')->withCount('items')->orderBy('name')->get()]);
    }

    public function create(): View
    {
        return $this->form(new ItemCategory([
            'inventory_account_id' => Account::system('inventory')->id, 'cogs_account_id' => Account::system('cogs')->id, 'sales_account_id' => Account::system('sales')->id,
        ]));
    }

    public function store(Request $request, Pembukuan $buku): RedirectResponse
    {
        return $this->simpan($request, $buku);
    }

    public function edit(int $id): View
    {
        return $this->form(ItemCategory::findOrFail($id));
    }

    public function update(Request $request, Pembukuan $buku, int $id): RedirectResponse
    {
        return $this->simpan($request, $buku, $id);
    }

    public function destroy(int $id): RedirectResponse
    {
        $kategori = ItemCategory::withCount('items')->findOrFail($id);
        if ($kategori->items_count > 0 || ItemCategory::count() === 1) {
            return back()->with('error', $kategori->items_count > 0 ? 'Kategori ini masih dipakai barang.' : 'Harus ada minimal satu kategori.');
        }
        $kategori->delete();

        return redirect()->route('kategori.index')->with('success', 'Kategori dihapus.');
    }

    private function simpan(Request $request, Pembukuan $buku, ?int $id = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('item_categories')->ignore($id)],
            'inventory_account_id' => 'required|integer', 'cogs_account_id' => 'required|integer', 'sales_account_id' => 'required|integer',
        ]);

        DB::transaction(function () use ($data, $buku, $id) {
            $buku->kunci();
            $kategori = $id ? ItemCategory::findOrFail($id) : new ItemCategory;
            foreach (['cogs_account_id' => ['hpp', 'beban', 'beban_lain'], 'sales_account_id' => ['pendapatan', 'pendapatan_lain']] as $kolom => $kelompok) {
                if (! Account::selectable()->whereIn('group', $kelompok)->whereKey($data[$kolom])->exists()) {
                    throw ValidationException::withMessages([$kolom => 'Akun ini tidak bisa dipakai di sini.']);
                }
            }
            if ((int) $data['inventory_account_id'] !== $kategori->inventory_account_id) {
                if ($id && $kategori->items()->where('value', '!=', 0)->exists()) {
                    throw ValidationException::withMessages(['inventory_account_id' => 'Tidak bisa diganti selama barang di kategori ini masih punya nilai stok.']);
                }
                $this->jadikanAkunPersediaan((int) $data['inventory_account_id']);
            }
            $kategori->fill($data)->save();
        });

        return redirect()->route('kategori.index')->with('success', 'Kategori disimpan.');
    }

    /** Akun persediaan hanya boleh diisi dokumen stok, supaya selalu cocok dengan kartu stok. */
    private function jadikanAkunPersediaan(int $id): void
    {
        $akun = Account::where('group', 'persediaan')->where('is_postable', true)->where('is_active', true)->find($id);
        $sebab = match (true) {
            $akun === null || ! in_array($akun->control, [null, 'inventory'], true) => 'Akun ini tidak bisa dipakai di sini.',
            $akun->control === null && JournalLine::where('account_id', $id)->exists() => 'Akun ini sudah pernah diisi jurnal lain. Buat akun persediaan baru.',
            default => null,
        };
        if ($sebab) {
            throw ValidationException::withMessages(['inventory_account_id' => $sebab]);
        }
        if ($akun->control === null) {
            $akun->update(['control' => 'inventory']);
        }
    }

    private function form(ItemCategory $kategori): View
    {
        return view('kategori.form', [
            'category' => $kategori,
            'inventory' => Account::where('group', 'persediaan')->where('is_postable', true)->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('control')->orWhere('control', 'inventory'))->orderBy('code')->get(),
            'cogs' => Account::selectable()->whereIn('group', ['hpp', 'beban', 'beban_lain'])->get(),
            'sales' => Account::selectable()->whereIn('group', ['pendapatan', 'pendapatan_lain'])->get(),
        ]);
    }
}
