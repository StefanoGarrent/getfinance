<?php

namespace App\Http\Controllers;

use App\Models\Warehouse;
use App\Services\Pembukuan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class GudangController extends Controller
{
    public function index(): View
    {
        return view('gudang.index', ['warehouses' => Warehouse::orderBy('name')->get(),
            'counts' => DB::table('stock_levels')->where('qty', '>', 0)->groupBy('warehouse_id')->selectRaw('warehouse_id, COUNT(*) as n')->pluck('n', 'warehouse_id')]);
    }

    public function create(): View
    {
        return view('gudang.form', ['warehouse' => new Warehouse(['is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        Warehouse::create($this->validated($request) + ['is_active' => true]);

        return redirect()->route('gudang.index')->with('success', 'Gudang ditambahkan.');
    }

    public function edit(int $id): View
    {
        return view('gudang.form', ['warehouse' => Warehouse::findOrFail($id)]);
    }

    public function update(Request $request, Pembukuan $buku, int $id): RedirectResponse
    {
        DB::transaction(function () use ($request, $buku, $id) {
            $buku->kunci();
            $gudang = Warehouse::findOrFail($id);
            $aktif = $request->boolean('is_active');
            if (! $aktif && $gudang->hasStock()) {
                throw ValidationException::withMessages(['is_active' => 'Gudang ini masih punya stok. Pindahkan dulu isinya.']);
            }
            $gudang->update($this->validated($request, $gudang) + ['is_active' => $aktif]);
        });

        return redirect()->route('gudang.index')->with('success', 'Gudang diperbarui.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $gudang = Warehouse::findOrFail($id);
        if ($gudang->isUsed()) {
            return back()->with('error', 'Gudang ini sudah pernah dipakai. Nonaktifkan saja.');
        }
        $gudang->delete();

        return redirect()->route('gudang.index')->with('success', 'Gudang dihapus.');
    }

    private function validated(Request $request, ?Warehouse $gudang = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'regex:/^[A-Za-z0-9.-]{1,20}$/', Rule::unique('warehouses')->ignore($gudang)],
            'name' => 'required|string|max:100',
            'address' => 'nullable|string|max:500',
        ], ['code.regex' => 'Kode gudang 1-20 karakter: huruf, angka, titik, atau strip.']);
    }
}
