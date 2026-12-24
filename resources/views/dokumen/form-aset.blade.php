@php use App\Models\Jenis; @endphp
@if ($jenis === Jenis::Aset)
    @php $mode = old('mode', $document->exists ? ($document->offset_account_id ? 'baru' : 'lama') : 'baru'); $default = fn (string $code) => $accounts->firstWhere('code', $code)?->id; @endphp
    <div class="grid gap-x-5 gap-y-4 p-5 sm:grid-cols-2" x-data="{ mode: @js($mode) }">
        <div class="flex flex-wrap gap-x-5 gap-y-2 text-sm sm:col-span-2" role="radiogroup" aria-label="Asal aset">
            <label class="flex items-center gap-2"><input type="radio" name="mode" value="baru" class="size-4 accent-rose-700" x-model="mode">Baru dibeli</label>
            <label class="flex items-center gap-2"><input type="radio" name="mode" value="lama" class="size-4 accent-rose-700" x-model="mode">Nilainya sudah ada di buku</label>
            <p class="w-full text-muted" x-show="mode === 'lama'" x-cloak>Untuk aset dari saldo awal atau dari faktur pembelian. Tidak membuat jurnal lagi, hanya didaftarkan supaya bisa disusutkan.</p>
        </div>
        <x-input name="name" label="Nama aset" :value="$document->name" required maxlength="200" />
        <x-input name="location" label="Lokasi" :value="$document->location" maxlength="150" />
        <x-input name="acquired_on" label="Tanggal diperoleh" type="date" :value="$document->acquired_on ?? today()" required />
        <x-money name="cost" label="Harga perolehan" :value="$document->cost" required />
        <x-field name="asset_account_id" label="Akun aset" required><x-account-select id="asset_account_id" name="asset_account_id" :accounts="$accounts->where('group', 'aset_tetap')" :value="old('asset_account_id', $document->asset_account_id)" required /></x-field>
        <div x-show="mode === 'baru'"><x-field name="offset_account_id" label="Dibayar dari" required hint="Rekening kas atau bank, atau akun utang."><x-account-select id="offset_account_id" name="offset_account_id" :accounts="$offsets" :value="old('offset_account_id', $document->offset_account_id)" /></x-field></div>
        <div x-show="mode === 'lama'" x-cloak><x-money name="opening_accumulated" label="Akumulasi penyusutan sampai sekarang" :value="$document->opening_accumulated" hint="Yang sudah tercatat sebelum didaftarkan di sini." /></div>
        <h2 class="border-t border-line pt-4 font-semibold sm:col-span-2">Penyusutan garis lurus</h2>
        <x-field name="life_months" label="Umur manfaat (bulan)" required><input id="life_months" name="life_months" type="number" min="0" max="1200" required class="input" value="{{ old('life_months', $document->exists ? $document->life_months : '') }}"><p class="mt-1 text-xs text-muted"><span x-show="mode === 'lama'" x-cloak>Isi sisa umurnya, dihitung sejak bulan mulai di bawah. </span>Isi 0 jika tidak disusutkan, misalnya tanah.</p></x-field>
        <x-money name="salvage" label="Nilai sisa" :value="$document->salvage" hint="Perkiraan nilai di akhir umur. Biasanya 0." />
        <x-field name="starts_on" label="Mulai disusutkan bulan"><input id="starts_on" name="starts_on" type="month" class="input" value="{{ old('starts_on', $document->starts_on?->format('Y-m')) }}"><p class="mt-1 text-xs text-muted">Kosong berarti bulan aset diperoleh.</p></x-field>
        <div class="hidden sm:block"></div>
        <x-field name="expense_account_id" label="Akun beban penyusutan" required><x-account-select id="expense_account_id" name="expense_account_id" :accounts="$accounts->whereIn('group', ['beban', 'hpp', 'beban_lain'])" :value="old('expense_account_id', $document->exists ? $document->expense_account_id : $default('6108'))" /></x-field>
        <x-field name="accumulated_account_id" label="Akun akumulasi penyusutan" required><x-account-select id="accumulated_account_id" name="accumulated_account_id" :accounts="$accounts->where('group', 'aset_tetap')" :value="old('accumulated_account_id', $document->exists ? $document->accumulated_account_id : $default('1590'))" /></x-field>
        <x-input name="memo" label="Keterangan" :value="$document->memo" span maxlength="500" />
    </div>
@elseif ($jenis === Jenis::Penyusutan)
    <div class="p-5">
        @if (! $month)<p class="text-sm text-muted">Tidak ada yang perlu disusutkan. Semua bulan yang sudah berakhir sudah dicatat, atau belum ada aset yang disusutkan.</p>
        @else
            <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
            <p class="text-sm"><span class="text-muted">Bulan</span> <strong>{{ $month->translatedFormat('F Y') }}</strong>, dicatat per {{ tanggal($month) }}.</p>
            <div class="table-wrap -mx-5 mt-4 border-t border-line"><table class="table"><thead><tr><th>Aset</th><th class="num">Harga perolehan</th><th class="num">Penyusutan</th></tr></thead>
                <tbody>@foreach ($plan as $p)<tr><td>{{ $p->aset->label() }}</td><td class="num">{{ angka($p->aset->cost) }}</td><td class="num">{{ angka($p->jumlah) }}</td></tr>@endforeach
                <tr class="font-semibold"><td>Total</td><td></td><td class="num">{{ angka((int) $plan->sum('jumlah')) }}</td></tr></tbody></table></div>
            <div class="mt-4 max-w-xl"><x-input name="memo" label="Keterangan" :value="$document->memo ?? 'Penyusutan '.$month->translatedFormat('F Y')" maxlength="500" /></div>
        @endif
    </div>
@else
    <div class="grid gap-x-5 gap-y-4 p-5 sm:grid-cols-2" x-data="{ sold: @js((int) old('proceeds', $document->proceeds) > 0 || ! $document->exists) }">
        <x-field name="asset_id" label="Aset" required><select id="asset_id" name="asset_id" class="input" required><option value="">Pilih aset</option>@foreach ($assets as $a)<option value="{{ $a->id }}" @selected((string) old('asset_id', $document->asset_id) === (string) $a->id)>{{ $a->label() }}</option>@endforeach</select></x-field>
        <x-input name="date" label="Tanggal" type="date" :value="$document->date" required />
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" class="size-4 accent-rose-700" x-model="sold">Dijual, ada uang yang diterima</label>
        <template x-if="sold"><div class="contents"><x-money name="proceeds" label="Harga jual" :value="$document->proceeds" /><x-field name="cash_account_id" label="Masuk ke rekening" required><x-account-select id="cash_account_id" name="cash_account_id" :accounts="$cashAccounts" :value="old('cash_account_id', $document->cash_account_id)" empty="Pilih rekening" /></x-field></div></template>
        <x-field name="result_account_id" label="Akun laba atau rugi" required hint="Selisih harga jual dengan nilai buku dicatat di sini."><x-account-select id="result_account_id" name="result_account_id" :accounts="$accounts" :value="old('result_account_id', $document->result_account_id ?? $accounts->firstWhere('code', '7199')?->id)" required /></x-field>
        <x-input name="memo" label="Keterangan" :value="$document->memo" maxlength="500" />
    </div>
@endif
