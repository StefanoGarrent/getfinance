<x-layout :title="$warehouse->exists ? 'Edit gudang' : 'Tambah gudang'" width="max-w-3xl" :back="['Gudang', route('gudang.index')]">
    @if ($warehouse->exists && ! $warehouse->isUsed())
        <x-slot:actions><x-delete :action="route('gudang.destroy', $warehouse->id)" confirm="Hapus gudang ini?" /></x-slot:actions>
    @endif
    <x-form :action="$warehouse->exists ? route('gudang.update', $warehouse->id) : route('gudang.store')" :method="$warehouse->exists ? 'PUT' : 'POST'" :back="route('gudang.index')">
        <x-input name="code" label="Kode" :value="$warehouse->code" required maxlength="20" />
        <x-input name="name" label="Nama" :value="$warehouse->name" required maxlength="100" />
        <x-input name="address" label="Alamat" :value="$warehouse->address" type="textarea" span maxlength="500" />
        @if ($warehouse->exists)
            <div class="sm:col-span-2"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="size-4 accent-rose-700" @checked($errors->any() ? old('is_active') : $warehouse->is_active)>Gudang aktif dan bisa dipilih</label>
                @error('is_active')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror</div>
        @endif
    </x-form>
</x-layout>
