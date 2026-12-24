<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Contact;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Support\Kuantitas;
use App\Support\Sisi;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Aturan menyimpan kontak, barang, dan akun. Dipakai formulir dan impor Excel, sehingga keduanya selalu sama. */
class DataInduk
{
    private const NAMA = ['code' => 'kode', 'name' => 'nama', 'person' => 'nama orang', 'phone' => 'telepon', 'address' => 'alamat', 'npwp' => 'NPWP', 'terms' => 'tempo',
        'unit' => 'satuan dasar', 'sell_price' => 'harga jual', 'min_stock' => 'stok minimum', 'units.*.name' => 'satuan lain', 'units.*.factor' => 'isi satuan lain', 'group' => 'kelompok',
        'bank_name' => 'nama bank', 'bank_number' => 'nomor rekening', 'bank_holder' => 'atas nama'];

    private const ANGKA = 'regex:/^\d{1,11}(\.\d{1,4})?$/';

    public function __construct(private Pembukuan $buku) {}

    /** @param  bool|null  $keduanya  sekaligus pelanggan dan pemasok; null berarti tidak diubah */
    public function kontak(Sisi $sisi, array $isi, ?Contact $kontak = null, ?bool $keduanya = null): Contact
    {
        $data = Validator::make($isi, [
            'code' => ['required', 'string', 'max:30', 'regex:/^\S+$/u', Rule::unique('contacts')->ignore($kontak)],
            'name' => 'required|string|max:200', 'person' => 'nullable|string|max:150', 'phone' => 'nullable|string|max:50', 'email' => 'nullable|email|max:200',
            'address' => 'nullable|string|max:500', 'npwp' => 'nullable|string|max:50', 'terms' => 'required|integer|min:0|max:365',
        ], ['code.regex' => 'Kode tidak boleh berisi spasi.'], self::NAMA)->validate();
        if (array_key_exists('price_level_id', $isi)) { // impor Excel tidak membawa tingkat harga, jadi tidak diubah
            $data['price_level_id'] = Validator::make($isi, ['price_level_id' => 'nullable|integer|exists:price_levels,id'])->validate()['price_level_id'];
        }
        $data[$sisi->kolomKontak()] = true;
        $data['is_active'] = (bool) ($isi['is_active'] ?? false);
        if ($keduanya !== null) {
            $lain = $sisi->jual() ? Sisi::Beli : Sisi::Jual;
            $data[$lain->kolomKontak()] = $keduanya || ($kontak?->isUsed($lain) ?? false);
        }

        $kontak ??= new Contact;
        $kontak->fill($data)->save();

        return $kontak;
    }

    public function barang(array $isi, ?int $id = null): Item
    {
        $satuan = $isi['units'] ?? null;
        $isi['units'] = is_array($satuan) ? array_values(array_filter($satuan, fn ($u) => is_array($u) && (filled($u['name'] ?? null) || filled($u['factor'] ?? null)))) : [];
        $data = Validator::make($isi, [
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
        ], ['units.*.name.distinct' => 'Nama satuan tidak boleh sama.'], self::NAMA)->validate();
        foreach ($data['units'] as $i => $u) {
            if (Kuantitas::int($u['factor']) <= 0 || mb_strtolower($u['name']) === mb_strtolower($data['unit'])) {
                $this->tolak("units.$i.name", 'Satuan tambahan harus berbeda dari satuan dasar dan isinya lebih dari nol.');
            }
        }

        return DB::transaction(function () use ($isi, $data, $id) {
            $this->buku->kunci();
            $barang = $id ? Item::with('category')->findOrFail($id) : new Item;
            $aktif = $id ? (bool) ($isi['is_active'] ?? false) : true;
            if ($id) {
                $this->barangBolehDiubah($barang, $data, $aktif);
            }
            $barang->fill(collect($data)->except('units')->all() + ['is_active' => $aktif]);
            $barang->sell_price = $data['sell_price'] ?? '0';
            $barang->min_stock = $data['kind'] === 'goods' ? ($data['min_stock'] ?? '0') : '0';
            $barang->save();
            $barang->units()->delete();
            $barang->units()->createMany($data['kind'] === 'goods' ? $data['units'] : []);

            return $barang;
        });
    }

    private function barangBolehDiubah(Item $barang, array $data, bool $aktif): void
    {
        $ganti = (int) $data['category_id'] !== $barang->category_id;
        $pesan = match (true) {
            ($data['kind'] !== $barang->kind || $data['unit'] !== $barang->unit) && $barang->isUsed() => ['unit', 'Jenis dan satuan dasar tidak bisa diganti karena barang ini sudah dipakai.'],
            $ganti && $barang->value !== 0 && ItemCategory::find($data['category_id'])->inventory_account_id !== $barang->category->inventory_account_id => ['category_id', 'Kategori ini memakai akun persediaan lain. Barang bisa dipindah setelah stoknya nol.'],
            ! $aktif && Kuantitas::int($barang->qty) > 0 => ['is_active', 'Barang ini masih punya stok, jadi belum bisa dinonaktifkan.'],
            default => null,
        };
        if ($pesan) {
            $this->tolak(...$pesan);
        }
    }

    public function akun(array $isi, ?Account $akun = null): Account
    {
        $data = Validator::make($isi, [
            'code' => ['required', 'string', 'regex:/^[A-Za-z0-9.-]{1,20}$/', Rule::unique('accounts')->ignore($akun)],
            'name' => 'required|string|max:150',
            'group' => ['required', Rule::in(array_keys(Account::GROUPS))],
            'parent_id' => 'nullable|integer',
            'bank_name' => 'nullable|string|max:100',
            'bank_number' => 'nullable|string|max:50',
            'bank_holder' => 'nullable|string|max:150',
        ], ['code.regex' => 'Kode akun 1-20 karakter: huruf, angka, titik, atau strip.'], self::NAMA)->validate();
        $data['is_postable'] = ! ($isi['is_header'] ?? false);
        $data['is_active'] = $akun ? (bool) ($isi['is_active'] ?? false) : true;
        $data['parent_id'] = ($data['parent_id'] ?? null) ?: null;

        if ($data['parent_id']) {
            $induk = Account::find($data['parent_id']);
            if (! $induk || $induk->is_postable || $induk->group !== $data['group']) {
                $this->tolak('parent_id', 'Akun induk harus berupa judul dalam kelompok yang sama.');
            }
            for ($x = $induk; $x; $x = $x->parent()->first()) {
                if ($akun && $x->is($akun)) {
                    $this->tolak('parent_id', 'Akun tidak bisa berada di bawah dirinya sendiri.');
                }
            }
        }
        if ($akun && ($akun->system_key || $akun->isUsed() || $akun->children()->exists()) && ($data['group'] !== $akun->group || $data['is_postable'] !== $akun->is_postable)) {
            $this->tolak('group', 'Kelompok dan jenis akun ini tidak bisa diganti karena sudah dipakai.');
        }
        if ($akun?->system_key && ! $data['is_active']) {
            $this->tolak('is_active', 'Akun ini dipakai aplikasi, jadi tidak bisa dinonaktifkan.');
        }

        $akun ??= new Account;
        $akun->fill($data)->save();

        return $akun;
    }

    private function tolak(string $isian, string $pesan): never
    {
        throw ValidationException::withMessages([$isian => $pesan]);
    }
}
