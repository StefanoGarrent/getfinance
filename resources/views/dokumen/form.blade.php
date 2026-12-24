@php
    use App\Models\Jenis;
    $slug = $jenis->slug();
    $kas = $jenis === Jenis::Kas;
    $name = $kas ? ($document->masuk() ? 'penerimaan' : 'pembayaran') : mb_strtolower($jenis->nama());
    $title = ($document->exists ? 'Edit ' : 'Buat ').$name;
    $rows = old('lines', $lines->map(fn ($l) => $l->only('account_id', 'debit', 'credit', 'amount', 'memo'))->all());
@endphp
<x-layout :$title>
    <form method="post" action="{{ $document->exists ? route('dokumen.update', [$slug, $document->id]) : route('dokumen.store', $slug) }}" class="card p-5">
        @csrf
        @if ($document->exists) @method('PUT') @endif
        @if ($errors->any())
            <div role="alert" class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                @foreach (array_unique($errors->all()) as $message)<p>{{ $message }}</p>@endforeach
            </div>
        @endif
        <div class="grid gap-5 sm:grid-cols-2">
            @if ($jenis === Jenis::SaldoAwal)
                <p class="text-sm text-stone-600 sm:col-span-2">
                    @if ($startDate) Saldo per {{ tanggal($startDate->subDay()) }}, sehari sebelum pembukuan dimulai. Selisih debit dan kredit masuk ke Ekuitas saldo awal. Piutang, utang, dan persediaan diisi dari dokumennya sendiri.
                    @else Atur dulu tanggal mulai pembukuan di menu Perusahaan. @endif
                </p>
            @else
                <x-input name="date" label="Tanggal" type="date" :value="$document->date" required />
            @endif
            @if ($kas)
                <input type="hidden" name="direction" value="{{ $document->direction }}">
                <x-field name="cash_account_id" :label="$document->masuk() ? 'Masuk ke rekening' : 'Dibayar dari rekening'" required>
                    <x-account-select id="cash_account_id" name="cash_account_id" :accounts="$cashAccounts" :value="old('cash_account_id', $document->cash_account_id)" empty="Pilih rekening" required />
                </x-field>
                <x-input name="party" :label="$document->masuk() ? 'Diterima dari' : 'Dibayar kepada'" :value="$document->party" maxlength="200" />
            @elseif ($jenis === Jenis::Transfer)
                <div class="hidden sm:block"></div>
                <x-field name="from_id" label="Dari rekening" required><x-account-select id="from_id" name="from_id" :accounts="$cashAccounts" :value="old('from_id', $document->from_id)" empty="Pilih rekening" required /></x-field>
                <x-field name="to_id" label="Ke rekening" required><x-account-select id="to_id" name="to_id" :accounts="$cashAccounts" :value="old('to_id', $document->to_id)" empty="Pilih rekening" required /></x-field>
                <x-money name="amount" label="Jumlah" :value="$document->amount" required />
                <div class="hidden sm:block"></div>
                <x-money name="fee" label="Biaya transfer" :value="$document->fee" hint="Ditambahkan ke uang keluar dari rekening asal." />
                <x-field name="fee_account_id" label="Akun biaya">
                    <x-account-select id="fee_account_id" name="fee_account_id" :accounts="$feeAccounts" :value="old('fee_account_id', $document->fee_account_id ?? $feeAccounts->firstWhere('system_key', 'bank_fee')?->id)" />
                </x-field>
            @endif
            <x-input name="memo" label="Keterangan" :value="$document->memo" span maxlength="500" />
        </div>

        @if ($jenis === Jenis::Jurnal || $kas)
            @php $columns = $kas ? ['amount' => 'Jumlah'] : ['debit' => 'Debit', 'credit' => 'Kredit']; @endphp
            <div class="mt-6" x-data="lines(@js(array_values($rows)), @js(array_keys($columns)), {{ $kas ? 1 : 2 }})">
                <h2 class="mb-2 text-sm font-semibold">{{ $kas ? ($document->masuk() ? 'Diterima untuk' : 'Dibayar untuk') : 'Rincian' }}</h2>
                <template x-for="(row, i) in rows" :key="row.key">
                    <div class="mb-3 grid gap-2 border-b border-stone-200 pb-3 sm:border-0 sm:pb-0 {{ $kas ? 'grid-cols-1 sm:grid-cols-[2fr_2fr_1fr_auto]' : 'grid-cols-2 sm:grid-cols-[2fr_2fr_1fr_1fr_auto]' }}">
                        <div class="{{ $kas ? '' : 'col-span-2 sm:col-span-1' }}"><x-account-select ::name="`lines[${i}][account_id]`" x-model="row.account_id" :accounts="$accounts" aria-label="Akun" /></div>
                        <div class="{{ $kas ? '' : 'col-span-2 sm:col-span-1' }}"><input class="input" :name="`lines[${i}][memo]`" x-model="row.memo" maxlength="300" placeholder="Keterangan" aria-label="Keterangan"></div>
                        @foreach ($columns as $column => $label)
                            <div>
                                <input class="input text-right tabular-nums" type="text" inputmode="numeric" autocomplete="off" placeholder="{{ $label }}" aria-label="{{ $label }}"
                                       :value="grouped(row.{{ $column }})" @input="type(row, '{{ $column }}', $event)">
                                <input type="hidden" :name="`lines[${i}][{{ $column }}]`" :value="row.{{ $column }}">
                            </div>
                        @endforeach
                        <button type="button" class="btn btn-sm justify-self-start" @click="remove(i)" :aria-label="`Hapus baris ${i + 1}`">Hapus</button>
                    </div>
                </template>
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <button type="button" class="btn btn-sm" @click="add()">Tambah baris</button>
                    <div class="text-right text-sm tabular-nums">
                        @foreach ($columns as $column => $label)<p>{{ $kas ? 'Total' : 'Total '.mb_strtolower($label) }} <span class="ml-3 font-semibold" x-text="money(sum('{{ $column }}'))"></span></p>@endforeach
                        @unless ($kas)<p class="text-red-700" x-show="sum('debit') !== sum('credit')" x-cloak>Selisih <span class="ml-3 font-semibold" x-text="money(Math.abs(sum('debit') - sum('credit')))"></span></p>@endunless
                    </div>
                </div>
            </div>
        @elseif ($jenis === Jenis::SaldoAwal)
            @php
                $filled = collect($rows)->keyBy('account_id');
                $opening = $accounts->map(fn ($a) => ['account_id' => $a->id, 'debit' => $filled[$a->id]['debit'] ?? '', 'credit' => $filled[$a->id]['credit'] ?? ''])->values();
            @endphp
            <div class="mt-6" x-data="lines(@js($opening), ['debit', 'credit'])">
                <div class="table-wrap"><table class="table">
                    <thead><tr><th>Akun</th><th class="num">Debit</th><th class="num">Kredit</th></tr></thead>
                    <tbody>
                    @foreach ($accounts as $i => $a)
                        <tr>
                            <td class="min-w-44">{{ $a->label() }}<input type="hidden" name="lines[{{ $loop->index }}][account_id]" value="{{ $a->id }}"><input type="hidden" name="lines[{{ $loop->index }}][tetap]" value="1"></td>
                            @foreach (['debit' => 'Debit', 'credit' => 'Kredit'] as $column => $label)
                                <td class="min-w-36"><input class="input text-right tabular-nums" type="text" inputmode="numeric" autocomplete="off" aria-label="{{ $label }} {{ $a->name }}"
                                    :value="grouped(rows[{{ $loop->parent->index }}]?.{{ $column }})" @input="type(rows[{{ $loop->parent->index }}], '{{ $column }}', $event)">
                                    <input type="hidden" name="lines[{{ $loop->parent->index }}][{{ $column }}]" :value="rows[{{ $loop->parent->index }}]?.{{ $column }}"></td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot>
                        <tr><td>Total</td><td class="num" x-text="money(sum('debit'))"></td><td class="num" x-text="money(sum('credit'))"></td></tr>
                        <tr><td>Masuk ke Ekuitas saldo awal</td><td class="num" x-text="money(Math.max(0, sum('credit') - sum('debit')))"></td><td class="num" x-text="money(Math.max(0, sum('debit') - sum('credit')))"></td></tr>
                    </tfoot>
                </table></div>
            </div>
        @endif

        <div class="mt-6 flex flex-wrap gap-2">
            <button class="btn">Simpan draf</button>
            <button class="btn btn-primary order-first" name="post" value="1">Simpan dan berlakukan</button>
            <a href="{{ $document->exists ? route('dokumen.show', [$slug, $document->id]) : route('dokumen.index', $slug) }}" class="btn">Batal</a>
        </div>
    </form>
</x-layout>
