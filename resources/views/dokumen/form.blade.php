@php
    use App\Models\Jenis;
    $slug = $jenis->slug();
    $kas = $jenis === Jenis::Kas;
    $name = $jenis === Jenis::Penyesuaian ? ($document->masuk() ? 'penambahan stok' : 'pengurangan stok') : ($kas ? ($document->masuk() ? 'penerimaan' : 'pembayaran') : mb_strtolower($jenis->nama()));
    $title = ($document->exists ? 'Edit ' : 'Buat ').$name;
    $rows = old('lines', $lines->map(fn ($l) => $l->only('account_id', 'debit', 'credit', 'amount', 'memo', 'item_id', 'unit', 'qty', 'unit_cost'))->all());
@endphp
<x-layout :$title width="max-w-5xl" :back="[$jenis->nama(), route('dokumen.index', $slug)]">
    <form method="post" action="{{ $document->exists ? route('dokumen.update', [$slug, $document->id]) : route('dokumen.store', $slug) }}" class="card">
        @csrf
        @if ($document->exists) @method('PUT') @endif
        @if ($errors->any())
            <x-notice tone="error" role="alert" class="mx-5 mt-5 mb-0">
                @foreach (array_unique($errors->all()) as $message)<p>{{ $message }}</p>@endforeach
            </x-notice>
        @endif
        @if ($jenis->berstok())
            @include('dokumen.form-stok')
        @elseif ($jenis->aset())
            @include('dokumen.form-aset')
        @else
        <div class="grid gap-x-5 gap-y-4 p-5 sm:grid-cols-2 {{ $kas ? 'lg:grid-cols-3' : '' }}">
            @if ($jenis === Jenis::SaldoAwal)
                <p class="text-sm text-muted sm:col-span-2">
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
            <x-input name="memo" label="Keterangan" :value="$document->memo" span maxlength="500" :class="$kas ? 'lg:col-span-3' : ''" />
        </div>

        @if ($jenis === Jenis::Jurnal || $kas)
            @php $columns = $kas ? ['amount' => 'Jumlah'] : ['debit' => 'Debit', 'credit' => 'Kredit']; $grid = $kas ? 'sm:grid-cols-[2fr_2fr_1.2fr_2.25rem]' : 'sm:grid-cols-[2fr_1.6fr_1.1fr_1.1fr_2.25rem]'; @endphp
            <div class="border-t border-line p-5" x-data="lines(@js(array_values($rows)), @js(array_keys($columns)), {{ $kas ? 1 : 2 }})">
                <h2 class="mb-3 font-semibold">{{ $kas ? ($document->masuk() ? 'Diterima untuk' : 'Dibayar untuk') : 'Rincian' }}</h2>
                <div class="mb-1.5 hidden gap-2 text-xs font-medium text-muted sm:grid {{ $grid }}" aria-hidden="true"><span>Akun</span><span>Keterangan</span>@foreach ($columns as $label)<span class="text-right">{{ $label }}</span>@endforeach<span></span></div>
                <template x-for="(row, i) in rows" :key="row.key">
                    <div class="mb-3 grid gap-2 border-b border-line pb-3 sm:mb-2 sm:border-0 sm:pb-0 {{ $kas ? 'grid-cols-1' : 'grid-cols-2' }} {{ $grid }}">
                        <div class="{{ $kas ? '' : 'col-span-2 sm:col-span-1' }}"><x-account-select ::name="`lines[${i}][account_id]`" x-model="row.account_id" :accounts="$accounts" aria-label="Akun" /></div>
                        <div class="{{ $kas ? '' : 'col-span-2 sm:col-span-1' }}"><input class="input" :name="`lines[${i}][memo]`" x-model="row.memo" maxlength="300" placeholder="Keterangan" aria-label="Keterangan"></div>
                        @foreach ($columns as $column => $label)
                            <div>
                                <input class="input text-right tabular-nums" type="text" inputmode="numeric" autocomplete="off" placeholder="{{ $label }}" aria-label="{{ $label }}"
                                       :value="grouped(row.{{ $column }})" @input="type(row, '{{ $column }}', $event)">
                                <input type="hidden" :name="`lines[${i}][{{ $column }}]`" :value="row.{{ $column }}">
                            </div>
                        @endforeach
                        <button type="button" class="btn-icon max-sm:w-auto max-sm:justify-self-start max-sm:px-2 max-sm:text-sm" @click="remove(i)" :aria-label="`Hapus baris ${i + 1}`"><x-icon name="x" class="size-4 max-sm:hidden" /><span class="sm:hidden">Hapus baris</span></button>
                    </div>
                </template>
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <button type="button" class="link inline-flex cursor-pointer items-center gap-1.5 py-1.5 text-sm" @click="add()"><x-icon name="plus" class="size-4" />Tambah baris</button>
                    <div class="ml-auto min-w-56 space-y-1 text-right text-sm tabular-nums sm:pr-11">
                        @foreach ($columns as $column => $label)<p class="flex justify-between gap-6 {{ $kas ? 'text-base' : '' }}"><span>{{ $kas ? 'Total' : 'Total '.mb_strtolower($label) }}</span><span class="font-semibold" x-text="money(sum('{{ $column }}'))"></span></p>@endforeach
                        @unless ($kas)<p class="flex justify-between gap-6 text-red-700" x-show="sum('debit') !== sum('credit')" x-cloak><span>Selisih</span><span class="font-semibold" x-text="money(Math.abs(sum('debit') - sum('credit')))"></span></p>@endunless
                    </div>
                </div>
            </div>
        @elseif ($jenis === Jenis::SaldoAwal)
            @php
                $filled = collect($rows)->keyBy('account_id');
                $opening = $accounts->map(fn ($a) => ['account_id' => $a->id, 'debit' => $filled[$a->id]['debit'] ?? '', 'credit' => $filled[$a->id]['credit'] ?? ''])->values();
            @endphp
            <div class="border-t border-line" x-data="lines(@js($opening), ['debit', 'credit'])">
                <div class="table-wrap"><table class="table table-hover">
                    <thead><tr><th>Akun</th><th class="num">Debit</th><th class="num">Kredit</th></tr></thead>
                    <tbody>
                    @foreach ($accounts as $i => $a)
                        <tr>
                            <td class="min-w-44 !align-middle">{{ $a->label() }}<input type="hidden" name="lines[{{ $loop->index }}][account_id]" value="{{ $a->id }}"><input type="hidden" name="lines[{{ $loop->index }}][tetap]" value="1"></td>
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
        @endif

        <div class="flex flex-wrap gap-2 rounded-b-xl border-t border-line bg-cream px-5 py-4">
            <button class="btn">Simpan draf</button>
            @can($jenis->akses()[2])<button class="btn btn-primary order-first" name="post" value="1">Simpan dan berlakukan</button>@endcan
            <a href="{{ $document->exists ? route('dokumen.show', [$slug, $document->id]) : route('dokumen.index', $slug) }}" class="btn">Batal</a>
        </div>
    </form>
</x-layout>
