<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\ItemCategory;
use App\Services\Csv;
use App\Services\Pembukuan;
use App\Support\Kuantitas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BarangController extends Controller
{
    private const ANGKA = 'regex:/^\d{1,11}(\.\d{1,4})?$/';

    public function index(Request $request): View
    {
        return view('barang.index', ['items' => $this->daftar($request)->paginate(50)->withQueryString(), 'categories' => ItemCategory::orderBy('name')->get()]);
    }

    public function csv(Request $request, Csv $csv): StreamedResponse
    {
        $hpp = $request->user()->can('lihat-hpp');

        return $csv->download('barang', ['Kode', 'Nama', 'Jenis', 'Kategori', 'Satuan', 'Harga jual', 'Stok', 'Stok minimum', ...($hpp ? ['HPP rata-rata', 'Nilai stok'] : []), 'Status'],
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

    public function store(Request $request, Pembukuan $buku): RedirectResponse
    {
        return $this->simpan($request, $buku);
    }

    public function edit(int $id): View
    {
        return $this->form(Item::with('units')->findOrFail($id));
    }

    public function update(Request $request, Pembukuan $buku, int $id): RedirectResponse
    {
        return $this->simpan($request, $buku, $id);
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

    private function simpan(Request $request, Pembukuan $buku, ?int $id = null): RedirectResponse
    {
        $satuan = $request->input('units');
        $request->merge(['units' => is_array($satuan) ? array_values(array_filter($satuan, fn ($u) => is_array($u) && (filled($u['name'] ?? null) || filled($u['factor'] ?? null)))) : []]);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'regex:/^[^\s].*$/u', Rule::unique('items')->ignore($id)],
            'name' => 'required|string|max:200',
            'kind' => ['required', Rule::in(array_keys(Item::KINDS))],
            'category_id' => 'required|integer|exists:item_categories,id',
            'unit' => 'required|string|max:20',
            'sell_price' => ['nullable', 'string', self::ANGKA],
            'min_stock' => ['nullable', 'string', self::ANGKA],
            'units' => 'array|max:10',
            'units.*.name' => 'required|string|max:20|distinct:ignore_case',
            'units.*.factor' => ['required', 'string', self::ANGKA],
        ], ['units.*.name.distinct' => 'Nama satuan tidak boleh sama.']);
        foreach ($data['units'] as $i => $u) {
            if (Kuantitas::int($u['factor']) <= 0 || mb_strtolower($u['name']) === mb_strtolower($data['unit'])) {
                throw ValidationException::withMessages(["units.$i.name" => 'Satuan tambahan harus berbeda dari satuan dasar dan isinya lebih dari nol.']);
            }
        }

        $barang = DB::transaction(function () use ($request, $data, $buku, $id) {
            $buku->kunci();
            $barang = $id ? Item::with('category')->findOrFail($id) : new Item;
            $aktif = $id ? $request->boolean('is_active') : true;
            if ($id) {
                $this->bolehDiubah($barang, $data, $aktif);
            }
            $barang->fill(collect($data)->except('units')->all() + ['is_active' => $aktif]);
            $barang->sell_price = $data['sell_price'] ?? '0';
            $barang->min_stock = $data['kind'] === 'goods' ? ($data['min_stock'] ?? '0') : '0';
            $barang->save();
            $barang->units()->delete();
            $barang->units()->createMany($data['kind'] === 'goods' ? $data['units'] : []);

            return $barang;
        });

        return redirect()->route('barang.show', $barang->id)->with('success', 'Barang disimpan.');
    }

    private function bolehDiubah(Item $barang, array $data, bool $aktif): void
    {
        $ganti = (int) $data['category_id'] !== $barang->category_id;
        $pesan = match (true) {
            ($data['kind'] !== $barang->kind || $data['unit'] !== $barang->unit) && $barang->isUsed() => ['unit', 'Jenis dan satuan dasar tidak bisa diganti karena barang ini sudah dipakai.'],
            $ganti && $barang->value !== 0 && ItemCategory::find($data['category_id'])->inventory_account_id !== $barang->category->inventory_account_id => ['category_id', 'Kategori ini memakai akun persediaan lain. Barang bisa dipindah setelah stoknya nol.'],
            ! $aktif && Kuantitas::int($barang->qty) > 0 => ['is_active', 'Barang ini masih punya stok, jadi belum bisa dinonaktifkan.'],
            default => null,
        };
        if ($pesan) {
            throw ValidationException::withMessages([$pesan[0] => $pesan[1]]);
        }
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
