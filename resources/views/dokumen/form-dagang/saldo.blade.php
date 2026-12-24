@php $use = $stage === 'saldo'; $parts = $balances->map(fn ($b) => ['id' => $b->id, 'due' => $b->sisa, 'amount' => $b->isi, 'discount' => '']); @endphp
<div x-data="allocation(@js(['amount' => $due ?? 0, 'rows' => $parts, 'spread' => false]))">
    @if ($use)<p class="px-5 pt-5 text-sm">Untuk melunasi <a class="link" href="{{ route('dokumen.show', [$invoice::jenis()->slug(), $invoice->id]) }}">{{ $invoice->number }}</a>, {{ $contact->name }}. Sisa tagihan {{ rupiah($due) }}.</p>
    @else<input type="hidden" name="contact_id" value="{{ $document->contact_id }}"><p class="px-5 pt-5 text-sm">{{ $side->jual() ? 'Uang dikembalikan ke' : 'Uang diterima kembali dari' }} <span class="font-medium">{{ $contact->name }}</span>.</p>@endif
    <div class="grid gap-x-5 gap-y-4 p-5 sm:grid-cols-2">
        <x-input name="date" label="Tanggal" type="date" :value="$document->date" required />
        @unless ($use)<x-field name="cash_account_id" :label="$side->jual() ? 'Dibayar dari rekening' : 'Masuk ke rekening'" required><x-account-select id="cash_account_id" name="cash_account_id" :accounts="$cashAccounts" :value="old('cash_account_id', $document->cash_account_id)" empty="Pilih rekening" required /></x-field>@endunless
        <x-input name="memo" label="Keterangan" :value="$document->memo" span maxlength="500" />
    </div>
    @if ($balances->isEmpty())<p class="border-t border-line px-5 py-5 text-sm text-muted">Tidak ada uang muka atau saldo kredit yang tersisa.</p>
    @else
    <div class="table-wrap border-t border-line"><table class="table">
        <thead><tr><th>Asal saldo</th><th>Tanggal</th><th class="num">Sisa</th><th class="num">{{ $use ? 'Dipakai' : 'Dikembalikan' }}</th></tr></thead>
        <tbody>@foreach ($balances as $b)<tr><td class="!align-middle">{{ $b->jenis === 'payment' ? 'Uang muka' : 'Kredit retur' }} {{ $b->number }}<input type="hidden" name="lines[{{ $loop->index }}][{{ $b->jenis }}_id]" value="{{ $b->id }}"></td><td class="!align-middle">{{ \Carbon\Carbon::parse($b->date)->format('d/m/Y') }}</td><td class="num !align-middle">{{ angka($b->sisa) }}</td>
            <td class="num w-44 min-w-36"><input class="input text-right" type="text" inputmode="numeric" autocomplete="off" aria-label="Jumlah dari {{ $b->number }}" x-effect="if (document.activeElement !== $el) $el.value = grouped(rows[{{ $loop->index }}].amount)" @input="put(rows[{{ $loop->index }}], 'amount', $event)"><input type="hidden" name="lines[{{ $loop->index }}][amount]" :value="rows[{{ $loop->index }}].amount"></td></tr>@endforeach</tbody>
        <tfoot><tr><td colspan="3">Total</td><td class="num" x-text="money(used())"></td></tr></tfoot>
    </table></div>
    @if ($use && $document->exists === false && ! old('lines'))<div x-init="fill()"></div>@endif
    @endif
</div>
