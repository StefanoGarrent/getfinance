<div x-data="tradeLines(@js(['rows' => $rows, 'items' => []]))">
    <p class="px-5 pt-5 text-sm">Retur atas @if ($source)<a class="link" href="{{ route('dokumen.show', [$source::jenis()->slug(), $source->id]) }}">{{ $source->number }}</a>, {{ $contact?->name }}@endif. {{ $document->invoice_id ? 'Nilainya mengurangi sisa faktur; kelebihannya menjadi saldo kredit.' : 'Barang ini belum difakturkan, jadi tidak mengubah tagihan.' }}</p>
    <div class="grid gap-x-5 gap-y-4 p-5 sm:grid-cols-2">
        <x-input name="date" label="Tanggal" type="date" :value="$document->date" required />
        @if (collect($rows)->contains(fn ($r) => $r['goods'] ?? false))<x-warehouse-field :$warehouses :$document required :label="$side->jual() ? 'Barang kembali ke gudang' : 'Barang keluar dari gudang'" />@endif
        <x-input name="memo" label="Alasan" :value="$document->memo" span maxlength="500" />
    </div>
    <div class="table-wrap border-t border-line"><table class="table">
        <thead><tr><th>Barang</th><th class="num">Bisa diretur</th><th class="num">Diretur</th></tr></thead>
        <tbody>
            <template x-for="(row, i) in rows" :key="row.key">
                <tr><td class="!align-middle" x-text="row.label"></td><td class="num !align-middle" x-text="`${grouped(row.max) || 0} ${row.unit}`"></td>
                    <td class="num w-40"><input class="input text-right" type="text" inputmode="decimal" autocomplete="off" :aria-label="`Jumlah retur ${row.label}`" x-init="$el.value = grouped(row.qty)" @input="type(row, 'qty', $event)"><input type="hidden" :name="`lines[${i}][qty]`" :value="row.qty"><input type="hidden" :name="`lines[${i}][{{ $document->invoice_id ? 'invoice_line_id' : 'shipment_line_id' }}]`" :value="row.source_line"></td></tr>
            </template>
        </tbody>
    </table></div>
</div>
