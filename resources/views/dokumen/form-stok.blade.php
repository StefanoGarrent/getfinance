@php
    use App\Models\Jenis;
    $count = $jenis === Jenis::Opname; $opening = $jenis === Jenis::StokAwal; $move = $jenis === Jenis::PindahGudang; $adjust = $jenis === Jenis::Penyesuaian;
    $priced = $opening || ($adjust && $document->masuk() && auth()->user()->can('lihat-hpp'));
    $house = $move ? 'from_warehouse_id' : 'warehouse_id';
    $grid = $priced ? 'sm:grid-cols-[2.4fr_1fr_1fr_1.2fr_1.2fr_2.25rem]' : ($count ? 'sm:grid-cols-[2.4fr_1.2fr_1.2fr_2.25rem]' : 'sm:grid-cols-[2.4fr_1.2fr_1fr_1fr_2.25rem]');
    $chosen = old($house, $document->$house ?? ($warehouses->count() === 1 ? $warehouses->first()->id : null));
@endphp
<div x-data="itemLines(@js(['rows' => array_values($rows), 'items' => $items, 'levels' => $levels, 'warehouse' => $chosen, 'count' => $count]))">
    <div class="grid gap-x-5 gap-y-4 p-5 sm:grid-cols-2 lg:grid-cols-3">
        @if ($opening)
            <p class="text-sm text-muted sm:col-span-2 lg:col-span-3">@if ($startDate)Stok per {{ tanggal($startDate->subDay()) }}, sehari sebelum pembukuan dimulai. Nilainya masuk ke akun persediaan dan Ekuitas saldo awal.@else Atur dulu tanggal mulai pembukuan di menu Perusahaan.@endif</p>
        @elseif ($count)
            <p class="text-sm text-muted sm:col-span-2 lg:col-span-3">Isi jumlah yang benar-benar ada di gudang. Selisihnya dihitung terhadap stok pada akhir tanggal opname. Barang yang dikosongkan tidak diubah.</p>
        @endif
        @unless ($opening)<x-input name="date" label="Tanggal" type="date" :value="$document->date" required />@endunless
        @if ($adjust)<input type="hidden" name="direction" value="{{ $document->direction }}">@endif
        <x-field :name="$house" :label="$move ? 'Dari gudang' : 'Gudang'" required>
            <select id="{{ $house }}" name="{{ $house }}" class="input" x-model="warehouse" required><option value="">Pilih gudang</option>@foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected((string) $chosen === (string) $w->id)>{{ $w->name }}</option>@endforeach</select>
        </x-field>
        @if ($move)
            <x-field name="to_warehouse_id" label="Ke gudang" required>
                <select id="to_warehouse_id" name="to_warehouse_id" class="input" required><option value="">Pilih gudang</option>@foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected((string) old('to_warehouse_id', $document->to_warehouse_id) === (string) $w->id)>{{ $w->name }}</option>@endforeach</select>
            </x-field>
        @elseif ($adjust && auth()->user()->can('lihat-hpp'))
            <x-field name="account_id" label="Akun lawan" required>
                <x-account-select id="account_id" name="account_id" :accounts="$accounts" :value="old('account_id', $document->account_id ?? $accounts->firstWhere('system_key', 'stock_adjustment')?->id)" required />
            </x-field>
        @endif
        <x-input name="memo" :label="$adjust ? 'Alasan' : 'Keterangan'" :value="$document->memo" span class="lg:col-span-3" maxlength="500" />
    </div>

    <div class="border-t border-line p-5">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">Barang</h2>
            @if ($count)<button type="button" class="btn btn-sm" @click="loadStock()" :disabled="!warehouse">Muat semua barang di gudang ini</button>@endif</div>
        <div class="mb-1.5 hidden gap-2 text-xs font-medium text-muted sm:grid {{ $grid }}" aria-hidden="true"><span>Barang</span>@unless ($priced)<span class="text-right">Stok sekarang</span>@endunless @unless ($count)<span>Satuan</span>@endunless<span class="text-right">{{ $count ? 'Jumlah dihitung' : 'Jumlah' }}</span>@if ($priced)<span class="text-right">Harga satuan</span><span class="text-right">Nilai</span>@endif<span></span></div>
        <template x-for="(row, i) in rows" :key="row.key">
            <div class="mb-3 grid grid-cols-2 items-center gap-2 border-b border-line pb-3 sm:mb-2 sm:border-0 sm:pb-0 {{ $grid }}">
                <div class="relative col-span-2 sm:col-span-1">
                    <input class="input" type="text" autocomplete="off" role="combobox" aria-label="Barang" placeholder="Ketik kode atau nama" :aria-expanded="open === row.key" x-model="row.search"
                           @focus="open = row.key; active = 0; $el.select()" @input="open = row.key; active = 0" @blur="leave(row)"
                           @keydown.arrow-down.prevent="move(row, 1)" @keydown.arrow-up.prevent="move(row, -1)" @keydown.enter.prevent="enter(row)" @keydown.escape="open = null">
                    <input type="hidden" :name="`lines[${i}][item_id]`" :value="row.item_id">
                    <ul x-show="open === row.key" x-cloak role="listbox" class="absolute z-20 mt-1 max-h-64 w-full min-w-64 overflow-y-auto rounded-xl border border-line bg-white p-1.5 text-sm shadow-lg">
                        <template x-for="(item, n) in (open === row.key ? matches(row) : [])" :key="item.id">
                            <li role="option" :data-active="n === active" :aria-selected="n === active" class="cursor-pointer rounded-lg px-2.5 py-1.5" :class="n === active && 'bg-cream'" @mouseenter="active = n" @mousedown.prevent="pick(row, item)" x-text="item.label"></li>
                        </template>
                        <li class="px-2.5 py-1.5 text-muted" x-show="open === row.key && !matches(row).length">{{ $items->isEmpty() ? 'Belum ada barang. Tambahkan dulu di menu Barang.' : 'Barang tidak ditemukan.' }}</li>
                    </ul>
                </div>
                @unless ($priced)<p class="text-sm text-muted tabular-nums max-sm:col-span-2 sm:text-right"><span class="sm:hidden" x-show="stock(row)">Stok sekarang </span><span x-text="stock(row)"></span></p>@endunless
                @unless ($count)
                    <select class="input" aria-label="Satuan" :name="`lines[${i}][unit]`" x-model="row.unit"><template x-for="u in unitsOf(row)" :key="u"><option :value="u" :selected="u === row.unit" x-text="u"></option></template></select>
                @endunless
                <div class="{{ $count ? 'max-sm:col-span-2' : '' }}"><input class="input text-right tabular-nums" type="text" inputmode="decimal" autocomplete="off" placeholder="{{ $count ? 'Dihitung' : 'Jumlah' }}" aria-label="Jumlah" x-init="$el.value = grouped(row.qty)" @input="type(row, 'qty', $event)"><input type="hidden" :name="`lines[${i}][qty]`" :value="row.qty"></div>
                @if ($priced)
                    <div><input class="input text-right tabular-nums" type="text" inputmode="decimal" autocomplete="off" placeholder="{{ $opening ? 'Harga satuan' : 'HPP rata-rata' }}" aria-label="Harga satuan" x-init="$el.value = grouped(row.unit_cost)" @input="type(row, 'unit_cost', $event)"><input type="hidden" :name="`lines[${i}][unit_cost]`" :value="row.unit_cost"></div>
                    <p class="text-right text-sm tabular-nums" x-text="subtotal(row) ? grouped(subtotal(row)) : ''"></p>
                @endif
                <button type="button" class="btn-icon max-sm:col-span-2 max-sm:w-auto max-sm:justify-self-start max-sm:px-2 max-sm:text-sm" @click="remove(i)" :aria-label="`Hapus baris ${i + 1}`"><x-icon name="x" class="size-4 max-sm:hidden" /><span class="sm:hidden">Hapus baris</span></button>
            </div>
        </template>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <button type="button" class="link inline-flex cursor-pointer items-center gap-1.5 py-1.5 text-sm" @click="add()"><x-icon name="plus" class="size-4" />Tambah baris</button>
            @if ($priced)<p class="ml-auto flex min-w-56 justify-between gap-6 py-1.5 tabular-nums sm:pr-11"><span>Total</span><span class="font-semibold" x-text="'Rp ' + (grouped(total()) || 0)"></span></p>@endif
        </div>
        @if ($adjust && $priced)<p class="mt-2 text-xs text-muted">Kosongkan harga satuan untuk memakai HPP rata-rata sekarang.</p>@endif
    </div>
</div>
