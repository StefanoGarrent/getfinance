<x-layout :title="$category->exists ? 'Edit kategori' : 'Tambah kategori'" width="max-w-3xl" :back="['Kategori barang', route('kategori.index')]">
    @if ($category->exists)
        <x-slot:actions><x-delete :action="route('kategori.destroy', $category->id)" confirm="Hapus kategori ini?" /></x-slot:actions>
    @endif
    <x-form :action="$category->exists ? route('kategori.update', $category->id) : route('kategori.store')" :method="$category->exists ? 'PUT' : 'POST'" :back="route('kategori.index')">
        <x-input name="name" label="Nama" :value="$category->name" required maxlength="100" span />
        @foreach (['inventory_account_id' => ['Akun persediaan', $inventory, 'Setelah dipilih, akun ini hanya bisa diisi oleh dokumen stok.'], 'cogs_account_id' => ['Akun HPP', $cogs, null], 'sales_account_id' => ['Akun penjualan', $sales, null]] as $field => [$label, $accounts, $hint])
            <x-field :name="$field" :$label :$hint required><x-account-select :id="$field" :name="$field" :$accounts :value="old($field, $category->$field)" required /></x-field>
        @endforeach
    </x-form>
</x-layout>
