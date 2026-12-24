<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\ItemCategory;
use App\Services\DataInduk;
use App\Services\Unduhan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BarangController extends Controller
{
    public function index(Request $request): View
    {
        return view('barang.index', ['items' => $this->daftar($request)->paginate(50)->withQueryString(), 'categories' => ItemCategory::orderBy('name')->get()]);
    }

    public function csv(Request $request, Unduhan $unduh): StreamedResponse
    {
        $hpp = $request->user()->can('lihat-hpp');

        return $unduh->download('barang', ['Kode', 'Nama', 'Jenis', 'Kategori', 'Satuan', 'Harga jual', 'Stok', 'Stok minimum', ...($hpp ? ['HPP rata-rata', 'Nilai stok'] : []), 'Status'],
            $this->daftar($request)->lazy(500)->map(fn (Item $i) => [$i->code, $i->name, Item::KINDS[$i->kind], $i->category->name, $i->unit, (float) $i->sell_price,
                (float) $i->qty, (float) $i->min_stock, ...($hpp ? [$i->averageCost() === null ? null : (float) $i->averageCost(), $i->value] : []), $i->is_active ? 'Aktif' : 'Nonaktif']));
    }

    public function show(int $id): View
    {
        $barang = Item::with('category', 'units')->findOrFail($id);

        return view('barang.show', [
            'item' => $barang,
            'levels' => DB::table('stock_levels as s')->join('warehouses as w', 'w.id', '=', 's.warehouse_id')->where('s.item_id', $id)->where('s.qty', '>', 0)
                ->orderBy('w.name')->get(['w.id', 'w.name', 's.qty']),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Item(['kind' => 'goods', 'is_active' => true, 'unit' => 'pcs', 'category_id' => ItemCategory::orderBy('id')->value('id')]));
    }

    public function store(Request $request, DataInduk $induk): RedirectResponse
    {
        return $this->simpan($request, $induk);
    }

    public function edit(int $id): View
    {
        return $this->form(Item::with('units')->findOrFail($id));
    }

    public function update(Request $request, DataInduk $induk, int $id): RedirectResponse
    {
        return $this->simpan($request, $induk, $id);
    }

    public function destroy(int $id): RedirectResponse
    {
        $barang = Item::findOrFail($id);
        if ($barang->isUsed()) {
            return back()->with('error', 'Barang ini sudah pernah dipakai. Nonaktifkan saja.');
        }
        $barang->delete();

        return redirect()->route('barang.index')->with('success', 'Barang dihapus.');
    }

    private function simpan(Request $request, DataInduk $induk, ?int $id = null): RedirectResponse
    {
        $barang = $induk->barang(['is_active' => $request->boolean('is_active')] + $request->all(), $id);

        return redirect()->route('barang.show', $barang->id)->with('success', 'Barang disimpan.');
    }

    private function daftar(Request $request): Builder
    {
        $cari = $this->teks($request, 'q');
        $kategori = $this->teks($request, 'category_id');

        return Item::with('category')
            ->when($cari !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.addcslashes($cari, '%_\\').'%')->orWhere('code', 'like', '%'.addcslashes($cari, '%_\\').'%')))
            ->when(ctype_digit($kategori), fn ($q) => $q->where('category_id', $kategori))
            ->when($this->teks($request, 'stok') === 'menipis', fn ($q) => $q->where('min_stock', '>', 0)->whereColumn('qty', '<=', 'min_stock')->where('is_active', true))
            ->when($this->teks($request, 'status') !== 'semua', fn ($q) => $q->where('is_active', true))
            ->orderBy('name')->orderBy('id');
    }

    private function form(Item $barang): View
    {
        return view('barang.form', ['item' => $barang, 'categories' => ItemCategory::orderBy('name')->get(), 'locked' => $barang->exists && $barang->isUsed()]);
    }
}
