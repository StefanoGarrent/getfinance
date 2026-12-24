@php $parts = $invoices->map(fn ($f) => ['id' => $f->id, 'due' => $f->sisa, 'amount' => $f->isi, 'discount' => $f->potongan, 'withheld' => $f->pph, 'base' => $f->dasar, 'taken' => $f->dipotong]); $any = $invoices->contains(fn ($f) => (int) $f->potongan > 0); @endphp
<div x-data="{ ...allocation(@js(['amount' => old('amount', $document->amount), 'rows' => $parts, 'spread' => true, 'rates' => $withholdings->mapWithKeys(fn ($w) => [$w->id => (float) $w->rate]), 'withholding' => (string) old('withholding_id', $document->withholding_id)])), cuts: @js($any) }">
    <input type="hidden" name="contact_id" value="{{ $document->contact_id }}">
    <div class="grid gap-x-5 gap-y-4 p-5 sm:grid-cols-2 lg:grid-cols-4">
        <div><p class="label">{{ $side->kontak() }}</p><p class="flex h-9 items-center gap-2 text-sm font-medium">{{ $contact->name }}@unless ($document->exists)<a href="{{ route('dokumen.create', $slug) }}" class="link text-xs">Ganti</a>@endunless</p></div>
        <x-input name="date" label="Tanggal" type="date" :value="$document->date" required />
        <x-field name="cash_account_id" :label="$side->jual() ? 'Masuk ke rekening' : 'Dibayar dari rekening'" required><x-account-select id="cash_account_id" name="cash_account_id" :accounts="$cashAccounts" :value="old('cash_account_id', $document->cash_account_id)" empty="Pilih rekening" required /></x-field>
        <x-field name="amount" :label="$side->jual() ? 'Uang diterima' : 'Uang dibayar'" required>
            <div class="relative"><span class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm text-muted">Rp</span><input id="amount" type="text" inputmode="numeric" autocomplete="off" class="input pl-9 text-right font-semibold tabular-nums" x-effect="if (document.activeElement !== $el) $el.value = grouped(amount)" @input="type($event)"><input type="hidden" name="amount" :value="amount || 0"></div>
        </x-field>
        <x-input name="reference" label="Nomor bukti" :value="$document->reference" maxlength="100" />
        <x-input name="memo" label="Keterangan" :value="$document->memo" class="sm:col-span-1 lg:col-span-3" maxlength="500" />
    </div>
    <div class="border-t border-line">
        @if ($invoices->isEmpty())<p class="px-5 py-5 text-sm text-muted">Tidak ada faktur yang belum lunas. Uang ini dicatat sebagai uang muka.</p>
        @else
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Faktur</th><th class="max-sm:hidden">Jatuh tempo</th><th class="num">Sisa</th><th class="num" x-show="cuts">Potongan</th>@if ($withholdings->isNotEmpty())<th class="num" x-show="withholding">PPh</th>@endif<th class="num">Dibayar</th></tr></thead>
            <tbody>@foreach ($invoices as $f)
                <tr><td class="!align-middle"><span class="font-medium">{{ $f->number }}</span>@if ($f->reference)<span class="block text-xs text-muted">{{ $f->reference }}</span>@endif<input type="hidden" name="lines[{{ $loop->index }}][invoice_id]" value="{{ $f->id }}"></td>
                    <td class="!align-middle whitespace-nowrap max-sm:hidden {{ $f->due_date < today()->toDateString() ? 'text-red-700' : '' }}">{{ \Carbon\Carbon::parse($f->due_date)->format('d/m/Y') }}</td><td class="num !align-middle">{{ angka($f->sisa) }}</td>
                    @foreach (['discount' => 'Potongan', ...($withholdings->isNotEmpty() ? ['withheld' => 'PPh'] : []), 'amount' => 'Dibayar'] as $column => $label)
                        <td class="num w-40 min-w-28" @if ($column === 'discount') x-show="cuts" @elseif ($column === 'withheld') x-show="withholding" @endif><input class="input text-right" type="text" inputmode="numeric" autocomplete="off" aria-label="{{ $label }} {{ $f->number }}" x-effect="if (document.activeElement !== $el) $el.value = grouped(rows[{{ $loop->parent->index }}].{{ $column }})" @input="put(rows[{{ $loop->parent->index }}], '{{ $column }}', $event)"><input type="hidden" name="lines[{{ $loop->parent->index }}][{{ $column }}]" :value="rows[{{ $loop->parent->index }}].{{ $column }}"></td>
                    @endforeach</tr>
            @endforeach</tbody>
        </table></div>
        @endif
        <div class="flex flex-wrap items-start justify-between gap-4 border-t border-line p-5 text-sm">
            <div class="w-full space-y-3 sm:w-72">@if ($invoices->isNotEmpty())<button type="button" class="link cursor-pointer" x-show="!cuts" @click="cuts = true">Ada potongan atau biaya</button>
                <div x-show="cuts" x-cloak><x-field name="discount_account_id" label="Akun potongan" hint="Misalnya diskon pelunasan atau biaya transfer yang ditanggung."><x-account-select id="discount_account_id" name="discount_account_id" :accounts="$discountAccounts" :value="old('discount_account_id', $document->discount_account_id)" /></x-field></div>@endif
                @if ($invoices->isNotEmpty() && $withholdings->isNotEmpty())<x-field name="withholding_id" label="PPh dipotong"><select id="withholding_id" name="withholding_id" class="input" x-model="withholding" @change="withhold()"><option value="">Tidak ada</option>@foreach ($withholdings as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach</select></x-field>
                    <div x-show="withholding" x-cloak><x-input name="withholding_ref" label="Nomor bukti potong" :value="$document->withholding_ref" maxlength="100" hint="Bisa dikosongkan jika belum ada." /></div>@endif
                @if ($tax['aktif'] && $tax['uang_muka'])<div x-show="rest() > 0" x-cloak><x-field name="deposit_tax_id" label="Pajak uang muka" hint="Uang mukanya dianggap sudah termasuk pajak."><select id="deposit_tax_id" name="deposit_tax_id" class="input"><option value="">Tanpa pajak</option>@foreach ($taxes as $t)<option value="{{ $t->id }}" @selected((string) old('deposit_tax_id', $document->deposit_tax_id) === (string) $t->id)>{{ $t->name }}</option>@endforeach</select></x-field></div>@endif</div>
            <dl class="ml-auto w-full max-w-72 space-y-1.5 tabular-nums"><div class="flex justify-between"><dt>Untuk faktur</dt><dd x-text="money(used())"></dd></div>@if ($withholdings->isNotEmpty())<div class="flex justify-between" x-show="withholding" x-cloak><dt>PPh dipotong</dt><dd x-text="money(held())"></dd></div>@endif<div class="flex justify-between font-semibold" :class="rest() < 0 && 'text-red-700'"><dt x-text="rest() < 0 ? 'Kelebihan dibagikan' : 'Menjadi uang muka'"></dt><dd x-text="money(Math.abs(rest()))"></dd></div></dl>
        </div>
    </div>
</div>
