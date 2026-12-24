<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Contact;
use App\Models\Item;
use App\Models\PriceLevel;
use App\Support\Kuantitas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TingkatHargaController extends Controller
{
    public function index(): View
    {
        return view('harga.index', ['levels' => PriceLevel::orderBy('name')->get(), 'prices' => DB::table('item_prices')->groupBy('price_level_id')->selectRaw('price_level_id, COUNT(*) as n')->pluck('n', 'price_level_id'),
            'customers' => Contact::whereNotNull('price_level_id')->groupBy('price_level_id')->selectRaw('price_level_id, COUNT(*) as n')->pluck('n', 'price_level_id')]);
    }

    public function create(): View
    {
        return $this->form(new PriceLevel);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->simpan($request, new PriceLevel);
    }

    public function edit(int $id): View
    {
        return $this->form(PriceLevel::findOrFail($id));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        return $this->simpan($request, PriceLevel::findOrFail($id));
    }

    public function destroy(int $id): RedirectResponse
    {
        $tingkat = PriceLevel::findOrFail($id);
        if ($tingkat->isUsed()) {
            return back()->with('error', 'Tingkat harga ini masih dipakai pelanggan. Ganti dulu di data pelanggannya.');
        }
        $tingkat->delete();

        return redirect()->route('harga.index')->with('success', 'Tingkat harga dihapus.');
    }

    private function form(PriceLevel $tingkat): View
    {
        $harga = $tingkat->exists ? $tingkat->harga() : collect();
        $lama = json_decode((string) old('prices'), true);

        return view('harga.form', ['level' => $tingkat, 'items' => Item::where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $harga->keys()))->orderBy('name')->get()
            ->map(fn ($i) => ['id' => $i->id, 'label' => $i->label(), 'unit' => $i->unit, 'normal' => (string) $i->sell_price, 'price' => is_array($lama) ? (string) ($lama[$i->id] ?? '') : (string) ($harga[$i->id] ?? '')])]);
    }

    /** Harga dikirim sebagai satu isian JSON, supaya daftar barang yang panjang tidak terpotong batas jumlah isian PHP. */
    private function simpan(Request $request, PriceLevel $tingkat): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60', Rule::unique('price_levels')->ignore($tingkat)], 'prices' => 'required|json|max:2000000']);
        $isi = json_decode($data['prices'], true);
        $barang = Item::pluck('id')->flip();
        $baru = [];
        foreach (is_array($isi) ? $isi : [] as $id => $harga) {
            if (! is_string($harga) || ! preg_match('/^\d{1,11}(\.\d{1,4})?$/', $harga) || ! isset($barang[$id])) {
                throw ValidationException::withMessages(['prices' => 'Ada harga yang tidak terbaca. Periksa kembali angkanya.']);
            }
            if (Kuantitas::int($harga) > 0) {
                $baru[(int) $id] = bcadd($harga, '0', 4);
            }
        }
        DB::transaction(function () use ($tingkat, $data, $baru) {
            $lama = $tingkat->exists ? $tingkat->harga()->all() : [];
            $tingkat->fill(['name' => $data['name']])->save();
            DB::table('item_prices')->where('price_level_id', $tingkat->id)->delete();
            foreach (array_chunk($baru, 500, true) as $potongan) {
                DB::table('item_prices')->insert(array_map(fn ($id, $h) => ['price_level_id' => $tingkat->id, 'item_id' => $id, 'price' => $h], array_keys($potongan), $potongan));
            }
            if ($berubah = array_diff_assoc($baru, $lama) + array_diff_key($lama, $baru)) {
                ActivityLog::tulis('diubah harganya', $tingkat, ['lama' => array_intersect_key($lama, $berubah), 'baru' => array_intersect_key($baru, $berubah)]);
            }
        });

        return redirect()->route('harga.index')->with('success', 'Tingkat harga disimpan.');
    }
}
