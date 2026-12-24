@php $units = old('units', $item->exists ? $item->units->map(fn ($u) => ['name' => $u->name, 'factor' => $u->factor])->all() : []); @endphp
<x-layout :title="$item->exists ? 'Edit barang' : 'Tambah barang'" width="max-w-3xl" :back="$item->exists ? [$item->name, route('barang.show', $item->id)] : ['Barang', route('barang.index')]">
    @if ($item->exists && ! $locked)
        <x-slot:actions><x-delete :action="route('barang.destroy', $item->id)" confirm="Hapus barang ini?" /></x-slot:actions>
    @endif
    <x-form :action="$item->exists ? route('barang.update', $item->id) : route('barang.store')" :method="$item->exists ? 'PUT' : 'POST'" :back="$item->exists ? route('barang.show', $item->id) : route('barang.index')"
            x-data="{ kind: {{ Js::from(old('kind', $item->kind)) }}, unit: {{ Js::from(old('unit', $item->unit)) }}, units: {{ Js::from(array_values($units)) }} }">
        <x-input name="code" label="Kode" :value="$item->code" required maxlength="50" />
        <x-input name="name" label="Nama" :value="$item->name" required maxlength="200" />
        <x-field name="kind" label="Jenis" required>
            @if ($locked)<input type="hidden" name="kind" value="{{ $item->kind }}"><input class="input" value="{{ \App\Models\Item::KINDS[$item->kind] }}" readonly>
            @else<select id="kind" name="kind" class="input" x-model="kind">@foreach (\App\Models\Item::KINDS as $key => $label)<option value="{{ $key }}" @selected(old('kind', $item->kind) === $key)>{{ $label }}</option>@endforeach</select>@endif
        </x-field>
        <x-field name="category_id" label="Kategori" required>
            <select id="category_id" name="category_id" class="input">@foreach ($categories as $c)<option value="{{ $c->id }}" @selected((string) old('category_id', $item->category_id) === (string) $c->id)>{{ $c->name }}</option>@endforeach</select>
        </x-field>
        <x-input name="unit" label="Satuan dasar" :value="$item->unit" required maxlength="20" x-model="unit" :readonly="$locked" :hint="$locked ? 'Tidak bisa diganti karena barang ini sudah dipakai.' : 'Stok dihitung dalam satuan ini, misalnya pcs atau kg.'" />
        <x-decimal name="sell_price" label="Harga jual" :value="$item->sell_price" prefix="Rp" />
        <div x-show="kind === 'goods'"><x-decimal name="min_stock" label="Stok minimum" :value="$item->min_stock" hint="Muncul di dashboard jika stok mencapai jumlah ini." /></div>
        <div class="sm:col-span-2" x-show="kind === 'goods'">
            <h2 class="label">Satuan lain <span class="font-normal text-muted">(opsional)</span></h2>
            <template x-for="(u, i) in units" :key="i">
                <div class="mb-2 flex items-center gap-2 text-sm">
                    <span>1</span><input class="input max-w-32 min-w-0" :name="`units[${i}][name]`" x-model="u.name" maxlength="20" placeholder="dus" aria-label="Nama satuan">
                    <span>=</span>
                    <div x-data="decimal(u.factor)"><input class="input w-24 text-right tabular-nums" inputmode="decimal" autocomplete="off" x-ref="view" @input="type($event); u.factor = raw" placeholder="12" aria-label="Isi satuan"><input type="hidden" :name="`units[${i}][factor]`" :value="raw"></div>
                    <span x-text="unit"></span>
                    <button type="button" class="btn-icon" @click="units.splice(i, 1)" aria-label="Hapus satuan"><x-icon name="x" class="size-4" /></button>
                </div>
            </template>
            @foreach ($errors->get('units.*') as $messages)<p class="mb-1 text-sm text-red-700" role="alert">{{ $messages[0] }}</p>@endforeach
            <button type="button" class="link inline-flex cursor-pointer items-center gap-1.5 text-sm" @click="units.push({ name: '', factor: '' })"><x-icon name="plus" class="size-4" />Tambah satuan</button>
        </div>
        @if ($item->exists)
            <div class="sm:col-span-2"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="size-4 accent-rose-700" @checked($errors->any() ? old('is_active') : $item->is_active)>Barang aktif dan bisa dipilih</label>
                @error('is_active')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror</div>
        @endif
    </x-form>
</x-layout>
