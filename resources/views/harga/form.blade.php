<x-layout :title="$level->exists ? 'Edit tingkat harga' : 'Tambah tingkat harga'" width="max-w-4xl" :back="['Tingkat harga', route('harga.index')]">
    @if ($level->exists && ! $level->isUsed())<x-slot:actions><x-delete :action="route('harga.destroy', $level->id)" confirm="Hapus tingkat harga ini?" /></x-slot:actions>
    @endif
    <form method="post" action="{{ $level->exists ? route('harga.update', $level->id) : route('harga.store') }}" class="card overflow-hidden" x-data="priceList(@js($items))">@csrf @if ($level->exists) @method('PUT') @endif
        <input type="hidden" name="prices" :value="json()">
        <div class="grid gap-4 p-5 sm:grid-cols-2">
            <x-input name="name" label="Nama" :value="$level->name" required maxlength="60" placeholder="Grosir" />
            <div><label class="label" for="find">Cari barang</label><input id="find" type="search" class="input" x-model="query" @keydown.enter.prevent></div>
            @error('prices')<p class="text-sm text-red-700 sm:col-span-2" role="alert">{{ $message }}</p>@enderror
        </div>
        <div class="table-wrap max-h-[60vh] overflow-y-auto border-t border-line"><table class="table"><thead class="sticky top-0"><tr><th>Barang</th><th class="num">Harga biasa</th><th class="num">Harga khusus</th></tr></thead>
            <tbody><template x-for="i in shown()" :key="i.id"><tr><td class="!align-middle" x-text="i.label"></td><td class="num !align-middle text-muted" x-text="grouped(i.normal) || '-'"></td>
                <td class="num w-44 min-w-32"><input class="input text-right" inputmode="decimal" autocomplete="off" placeholder="Sama" :aria-label="`Harga khusus ${i.label}`" x-init="$el.value = grouped(i.price)" @input="type(i, $event)"></td></tr></template></tbody></table></div>
        <div class="flex items-center gap-2 border-t border-line bg-cream px-5 py-4"><button class="btn btn-primary">Simpan</button><a href="{{ route('harga.index') }}" class="btn">Batal</a><span class="ml-auto text-sm text-muted">Kosong berarti memakai harga biasa.</span></div>
    </form>
</x-layout>
