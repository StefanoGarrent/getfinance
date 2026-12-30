@php
    $in = $kas && $document->masuk();
    $lines = collect($rows)->filter(fn ($r) => is_array($r))->map(function ($r) use ($categories) {
        $k = $r['cash_category_id'] ?? null;

        return ['pilih' => (string) ($r['pilih'] ?? ($k && $categories->contains('id', $k) ? "k$k" : (($r['account_id'] ?? null) ? 'a'.$r['account_id'] : ''))), 'memo' => $r['memo'] ?? '', 'amount' => $r['amount'] ?? ''];
    })->values();
    $names = $categories->mapWithKeys(fn ($c) => ["k{$c->id}" => $accounts->firstWhere('id', $c->account_id)?->name])->filter()->union($accounts->mapWithKeys(fn ($a) => ["a{$a->id}" => $a->name]));
    $cash = $kas ? $cashAccounts->pluck('name', 'id') : [];
    $default = $kas && ! $document->exists ? $cashAccounts->first()?->id : $document->cash_account_id;
@endphp
<div x-data="cashForm(@js(['rows' => $lines, 'names' => $names, 'cash' => $cash, 'account' => (string) old('cash_account_id', $default), 'incoming' => $in, 'other' => $kas ? null : $payable->name]))">
    @if ($kas)<input type="hidden" name="direction" value="{{ $document->direction }}">@endif
    <div class="grid gap-x-5 gap-y-4 p-5 sm:grid-cols-2 lg:grid-cols-3">
        <x-input name="date" label="Tanggal" type="date" :value="$document->date" required />
        @if ($kas)
            <x-field name="cash_account_id" :label="$in ? 'Masuk ke' : 'Dibayar dari'" required><select id="cash_account_id" name="cash_account_id" class="input" required x-model="account"><option value="">Pilih rekening</option>@foreach ($cashAccounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></x-field>
        @endif
        <x-field name="party" :label="$kas ? ($in ? 'Diterima dari' : 'Dibayar kepada') : 'Yang menalangi'" :required="! $kas"><input id="party" name="party" class="input" list="parties" maxlength="200" autocomplete="off" value="{{ old('party', $document->party) }}" @required(! $kas)><datalist id="parties">@foreach ($parties as $p)<option value="{{ $p }}"></option>@endforeach</datalist></x-field>
    </div>
    <div class="border-t border-line p-5">
        <div class="mb-1.5 hidden gap-2 text-xs font-medium text-muted sm:grid sm:grid-cols-[2fr_2fr_1.2fr_2.25rem]" aria-hidden="true"><span>Untuk apa</span><span>Keterangan</span><span class="text-right">Jumlah</span><span></span></div>
        <template x-for="(row, i) in rows" :key="row.key">
            <div class="mb-3 grid gap-2 border-b border-line pb-3 sm:mb-2 sm:grid-cols-[2fr_2fr_1.2fr_2.25rem] sm:border-0 sm:pb-0">
                <select class="input" :name="`lines[${i}][pilih]`" x-model="row.pilih" aria-label="Untuk apa"><option value="">Pilih keperluan</option>
                    @if ($categories->isNotEmpty())<optgroup label="Keperluan">@foreach ($categories as $c)@if (isset($names["k{$c->id}"]))<option value="k{{ $c->id }}" :selected="row.pilih === 'k{{ $c->id }}'">{{ $c->name }}</option>@endif @endforeach</optgroup>@endif
                    @foreach ($accounts->groupBy('group') as $group => $items)<optgroup label="Akun: {{ \App\Models\Account::GROUPS[$group][0] }}">@foreach ($items as $a)<option value="a{{ $a->id }}" :selected="row.pilih === 'a{{ $a->id }}'">{{ $a->label() }}</option>@endforeach</optgroup>@endforeach
                </select>
                <input class="input" :name="`lines[${i}][memo]`" x-model="row.memo" maxlength="300" placeholder="Keterangan (opsional)" aria-label="Keterangan">
                <div><input class="input text-right tabular-nums" type="text" inputmode="numeric" autocomplete="off" placeholder="Jumlah" aria-label="Jumlah" x-init="$el.value = grouped(row.amount)" @input="type(row, $event)"><input type="hidden" :name="`lines[${i}][amount]`" :value="row.amount"></div>
                <button type="button" class="btn-icon max-sm:w-auto max-sm:justify-self-start max-sm:px-2 max-sm:text-sm" @click="remove(i)" :aria-label="`Hapus baris ${i + 1}`"><x-icon name="x" class="size-4 max-sm:hidden" /><span class="sm:hidden">Hapus baris</span></button>
            </div>
        </template>
        <div class="flex flex-wrap items-center justify-between gap-3"><button type="button" class="link inline-flex cursor-pointer items-center gap-1.5 py-1.5 text-sm" @click="add()"><x-icon name="plus" class="size-4" />Tambah keperluan</button>
            <p class="ml-auto flex gap-6 tabular-nums sm:pr-11"><span>Total</span><span class="font-semibold" x-text="'Rp ' + (grouped(total()) || 0)"></span></p></div>
        @if (! $in && auth()->user()->can('kelola-pembukuan'))<p class="mt-1 text-xs text-muted">Keperluannya belum ada di daftar? <a class="link" href="{{ route('keperluan.index') }}" target="_blank">Atur keperluan kas</a>.</p>@endif
    </div>
    <div class="grid gap-x-5 gap-y-4 border-t border-line p-5 sm:grid-cols-2">
        <x-input name="memo" label="Catatan" :value="$document->memo" maxlength="500" />
        <x-field name="lampiran" label="Foto nota" hint="PDF atau foto, maksimal 10 MB. Bisa ditambah lagi setelah disimpan."><input id="lampiran" name="lampiran" type="file" class="input" accept=".pdf,image/jpeg,image/png,image/webp"></x-field>
    </div>
    <div class="border-t border-line bg-cream/50 px-5 py-4 text-sm" x-show="journal().length" x-cloak aria-live="polite">
        <h2 class="mb-2 font-semibold">Jurnal yang dibuat otomatis</h2>
        <table class="w-full max-w-xl"><thead class="text-xs text-muted"><tr><th class="pb-1 text-left font-medium">Akun</th><th class="pb-1 text-right font-medium">Debit</th><th class="pb-1 text-right font-medium">Kredit</th></tr></thead>
            <tbody><template x-for="(j, n) in journal()" :key="n"><tr><td class="py-0.5" :class="j.credit && 'pl-6'" x-text="j.name"></td><td class="py-0.5 text-right tabular-nums" x-text="j.debit ? grouped(j.debit) : ''"></td><td class="py-0.5 text-right tabular-nums" x-text="j.credit ? grouped(j.credit) : ''"></td></tr></template></tbody></table>
    </div>
</div>
