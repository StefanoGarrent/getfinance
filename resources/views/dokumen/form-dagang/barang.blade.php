@php
    $priced = $stage !== 'kirim'; $estimate = $stage === 'kirim' && ! $side->jual() && auth()->user()->can('lihat-hpp') && ! $document->order_id;
    $fromShipment = collect($rows)->contains(fn ($r) => ! empty($r['shipment_line_id']));
    $taxed = $priced && $taxes->isNotEmpty();
    $grid = $taxed ? 'sm:grid-cols-[2.3fr_0.8fr_0.8fr_1.1fr_0.8fr_1.1fr_1.1fr_2.25rem]' : ($priced ? 'sm:grid-cols-[2.6fr_0.9fr_0.9fr_1.2fr_0.9fr_1.1fr_2.25rem]' : ($estimate ? 'sm:grid-cols-[2.6fr_1fr_1fr_1.2fr_2.25rem]' : 'sm:grid-cols-[2.6fr_1fr_1fr_2.25rem]'));
@endphp
<div x-data="tradeLines(@js(['rows' => $rows, 'items' => $items, 'discount' => old('discount', $document->discount), 'inclusive' => $taxed && (bool) old('price_includes_tax', $document->price_includes_tax), 'tax' => $taxed ? $tax['bawaan'] : null,
    'taxes' => $taxed ? $taxes->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'factor' => $t->pengali()])->values() : [], 'levels' => $levels, 'contact' => old('contact_id', $document->contact_id)]))" @change="$event.target.id === 'contact_id' && contactChanged($event.target.value)">
    @if ($source)<p class="px-5 pt-5 text-sm">Dari <a class="link" href="{{ route('dokumen.show', [$source::jenis()->slug(), $source->id]) }}">{{ $source->number }}</a>. {{ $document->quote_id ? '' : 'Hapus atau kosongkan jumlah barang yang belum ikut.' }}</p>@endif
    <div class="grid gap-x-5 gap-y-4 p-5 sm:grid-cols-2 lg:grid-cols-4">
        <x-contact-field :$side :$contacts :$document :$contact :$fixed />
        <x-input name="date" label="Tanggal" type="date" :value="$document->date" required />
        @if ($stage === 'faktur')
            <x-input name="due_date" label="Jatuh tempo" type="date" :value="$document->due_date" :hint="'Kosong berarti ikut tempo '.mb_strtolower($party).'.'" />
            <x-input name="reference" :label="$side->jual() ? 'Nomor PO pelanggan' : 'Nomor faktur pemasok'" :value="$document->reference" maxlength="100" />
@if ($fromShipment)<x-warehouse-field :$warehouses :$document x-show="needsWarehouse()" x-cloak />@else<x-warehouse-field :$warehouses :$document :hint="$side->jual() ? 'Asal barang yang dijual.' : 'Tujuan barang yang dibeli.'" />@endif
        @elseif ($stage === 'kirim')
            <x-warehouse-field :$warehouses :$document required />
            <x-input name="reference" :label="$side->jual() ? 'Nomor resi' : 'Nomor surat jalan'" :value="$document->reference" maxlength="100" />
        @else
            <x-input name="due_date" :label="$jenis === \App\Models\Jenis::Penawaran ? 'Berlaku sampai' : ($side->jual() ? 'Janji kirim' : 'Perkiraan datang')" type="date" :value="$document->due_date" />
        @endif
        <x-input name="memo" label="Keterangan" :value="$document->memo" span :class="$stage === 'faktur' && ! $fromShipment ? 'lg:col-span-3' : 'lg:col-span-4'" maxlength="500" />
    </div>
    <div class="border-t border-line p-5">
        @if ($taxed)<div class="mb-4 flex flex-wrap gap-x-5 gap-y-2 text-sm" role="radiogroup" aria-label="Harga"><label class="flex items-center gap-2"><input type="radio" name="price_includes_tax" value="0" class="size-4 accent-rose-700" :checked="!inclusive" @change="inclusive = false">Harga belum termasuk pajak</label><label class="flex items-center gap-2"><input type="radio" name="price_includes_tax" value="1" class="size-4 accent-rose-700" :checked="inclusive" @change="inclusive = true">Harga sudah termasuk pajak</label></div>@endif
        <div class="mb-1.5 hidden gap-2 text-xs font-medium text-muted sm:grid {{ $grid }}" aria-hidden="true"><span>Barang</span><span>Satuan</span><span class="text-right">Jumlah</span>@if ($priced)<span class="text-right">Harga</span><span class="text-right">Diskon</span>@if ($taxed)<span>Pajak</span>@endif<span class="text-right">Nilai</span>@elseif ($estimate)<span class="text-right">Perkiraan harga</span>@endif<span></span></div>
        <template x-for="(row, i) in rows" :key="row.key">
            <div class="mb-3 grid grid-cols-2 items-start gap-2 border-b border-line pb-3 sm:mb-2 sm:border-0 sm:pb-0 {{ $grid }}">
                <div class="relative col-span-2 sm:col-span-1">
                    <template x-if="row.locked"><p class="py-1.5 text-sm"><span class="font-medium" x-text="row.label"></span><span class="block text-xs text-muted" x-text="`Sisa ${grouped(row.max) || 0} ${row.unit}`"></span></p></template>
                    <template x-if="!row.locked && row.kind === 'item'"><div class="relative"><x-item-picker :empty="$items->isEmpty()" /></div></template>
                    @if ($accounts->isNotEmpty())<template x-if="!row.locked && row.kind === 'account'"><x-account-select ::name="`lines[${i}][account_id]`" x-model="row.account_id" :accounts="$accounts" aria-label="Akun" /></template>@endif
                    <input type="hidden" :name="`lines[${i}][item_id]`" :value="row.item_id"><input type="hidden" :name="`lines[${i}][order_line_id]`" :value="row.order_line_id"><input type="hidden" :name="`lines[${i}][shipment_line_id]`" :value="row.shipment_line_id">
                    <input x-show="row.describe" class="input mt-1.5" :name="`lines[${i}][description]`" x-model="row.description" maxlength="300" placeholder="Keterangan" aria-label="Keterangan baris">
                    <button type="button" x-show="!row.describe && (row.item_id || row.locked)" class="mt-1 cursor-pointer text-xs text-muted hover:text-black hover:underline" @click="row.describe = true">Tambah keterangan</button>
                </div>
                <div>
                    <template x-if="row.locked || row.kind === 'account'"><input class="input" :name="`lines[${i}][unit]`" x-model="row.unit" :readonly="row.locked" maxlength="20" placeholder="Satuan" aria-label="Satuan"></template>
                    <template x-if="!row.locked && row.kind === 'item'"><select class="input" aria-label="Satuan" :name="`lines[${i}][unit]`" x-model="row.unit" @change="unitChanged(row)"><template x-for="u in unitsOf(row)" :key="u"><option :value="u" :selected="u === row.unit" x-text="u"></option></template></select></template>
                </div>
                <div><input class="input text-right tabular-nums" type="text" inputmode="decimal" autocomplete="off" placeholder="Jumlah" aria-label="Jumlah" x-init="$el.value = grouped(row.qty)" @input="type(row, 'qty', $event)"><input type="hidden" :name="`lines[${i}][qty]`" :value="row.qty">
                    <p class="mt-1 text-xs text-red-700" x-show="row.locked && Number(row.qty) > Number(row.max)" x-cloak>Melebihi sisa</p></div>
                @if ($priced || $estimate)
                    <div><input class="input text-right tabular-nums" type="text" inputmode="decimal" autocomplete="off" placeholder="Harga" aria-label="Harga" x-effect="if (document.activeElement !== $el) $el.value = grouped(row.price)" @input="type(row, 'price', $event)"><input type="hidden" :name="`lines[${i}][price]`" :value="row.price"></div>
                @endif
                @if ($priced)
                    <div><input class="input text-right tabular-nums" :name="`lines[${i}][discount]`" x-model="row.discount" autocomplete="off" maxlength="20" placeholder="10% / 5.000" aria-label="Diskon"></div>
                    @if ($taxed)<div class="max-sm:col-span-2"><select class="input" :name="`lines[${i}][tax_id]`" x-model="row.tax_id" aria-label="Pajak"><option value="">Tanpa pajak</option>@foreach ($taxes as $t)<option value="{{ $t->id }}" :selected="row.tax_id === '{{ $t->id }}'">{{ $t->name }}</option>@endforeach</select></div>@endif
                    <p class="py-2 text-right text-sm tabular-nums max-sm:col-span-2" x-text="grouped(amount(row)) || 0"></p>
                @endif
                <button type="button" class="btn-icon max-sm:col-span-2 max-sm:w-auto max-sm:justify-self-start max-sm:px-2 max-sm:text-sm" @click="remove(i)" :aria-label="`Hapus baris ${i + 1}`"><x-icon name="x" class="size-4 max-sm:hidden" /><span class="sm:hidden">Hapus baris</span></button>
            </div>
        </template>
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex flex-wrap gap-x-5">
                @if (! $document->order_id || $stage === 'faktur')<button type="button" class="link inline-flex cursor-pointer items-center gap-1.5 py-1.5 text-sm" @click="add()"><x-icon name="plus" class="size-4" />Tambah barang</button>@endif
                @if ($accounts->isNotEmpty())<button type="button" class="link inline-flex cursor-pointer items-center gap-1.5 py-1.5 text-sm" @click="addAccount()"><x-icon name="plus" class="size-4" />Tambah {{ $side->jual() ? 'pendapatan lain' : 'biaya lain' }}</button>@endif
            </div>
            @if ($priced)
                <dl class="ml-auto w-full max-w-80 space-y-2 text-sm tabular-nums sm:pr-11">
                    <div class="flex justify-between gap-4"><dt>Subtotal</dt><dd x-text="grouped(subtotal()) || 0"></dd></div>
                    <div class="flex items-center justify-between gap-4"><dt><label for="discount">Diskon</label></dt><dd class="flex items-center gap-3"><input id="discount" name="discount" class="input h-8 w-28 text-right" x-model="discount" autocomplete="off" maxlength="20" placeholder="10% / 5.000"><span class="min-w-16 text-right" x-text="cut() ? '−' + grouped(cut()) : 0"></span></dd></div>
                    @if ($taxed)<template x-for="t in taxes()" :key="t.id"><div class="flex justify-between gap-4"><dt x-text="(inclusive ? 'Termasuk ' : '') + t.name"></dt><dd x-text="grouped(t.amount)"></dd></div></template>@endif
                    <div class="flex justify-between gap-4 border-t border-line pt-2 text-base font-semibold"><dt>Total</dt><dd x-text="'Rp ' + (grouped(grandTotal()) || 0)"></dd></div>
                </dl>
            @endif
        </div>
    </div>
</div>
