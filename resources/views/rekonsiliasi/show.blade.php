@php
    $manage = auth()->user()->can('kelola-pembukuan'); $edit = $manage && $rec->isOpen();
    $gap = $rec->ending_balance - $matched; $ready = $gap === 0 && $bank->isEmpty();
    $source = fn ($b) => route('dokumen.show', [\App\Models\Jenis::from($b->jenis)->slug(), $b->source_id]);
    $signed = fn (int $n) => ($n > 0 ? '+ ' : '− ').angka(abs($n));
@endphp
<x-layout :title="$rec->account->name.' sampai '.tanggal($rec->date)" :back="['Rekonsiliasi bank', route('rekonsiliasi.index')]">
    <x-slot:badge><x-state :state="$rec->isOpen() ? 'Belum selesai' : 'Selesai'" /></x-slot:badge>
    <x-slot:actions>
        <a href="{{ route('rekonsiliasi.print', $rec->id) }}" target="_blank" class="btn">Cetak</a>
        @if ($edit)
            <x-delete :action="route('rekonsiliasi.destroy', $rec->id)" confirm="Hapus rekonsiliasi ini? Catatan di buku tidak berubah." />
            <form method="post" action="{{ route('rekonsiliasi.finish', $rec->id) }}">@csrf<button class="btn btn-primary disabled:cursor-not-allowed disabled:opacity-40" @disabled(! $ready)>Selesaikan</button></form>
        @elseif ($manage && $rec->isLatest())
            <form method="post" action="{{ route('rekonsiliasi.reopen', $rec->id) }}">@csrf<button class="btn">Buka lagi</button></form>
        @endif
    </x-slot:actions>
    @if ($errors->any())<x-notice tone="error" role="alert">@foreach (array_unique($errors->all()) as $message)<p>{{ $message }}</p>@endforeach</x-notice>@endif

    <dl class="card grid divide-line text-sm sm:grid-cols-3 sm:divide-x max-sm:divide-y">
        <div class="px-5 py-4"><dt class="text-muted">Saldo rekening koran</dt><dd class="mt-1 text-xl font-semibold tabular-nums">{{ rupiah($rec->ending_balance) }}</dd>
            @if ($edit)<details class="mt-1" @if ($errors->has('ending_balance')) open @endif><summary class="link cursor-pointer text-xs">Ubah</summary><form method="post" action="{{ route('rekonsiliasi.update', $rec->id) }}" class="mt-2 space-y-2">@csrf @method('PUT')<x-money name="ending_balance" label="Saldo akhir" :value="abs($rec->ending_balance) ?: '0'" required /><label class="flex items-center gap-2 text-xs"><input type="checkbox" name="minus" value="1" class="size-3.5 accent-rose-700" @checked($rec->ending_balance < 0)>Saldonya minus</label><button class="btn btn-sm">Simpan</button></form></details>@endif</div>
        <div class="px-5 py-4"><dt class="text-muted">Sudah cocok di buku</dt><dd class="mt-1 text-xl font-semibold tabular-nums">{{ rupiah($matched) }}</dd></div>
        <div class="px-5 py-4"><dt class="text-muted">Selisih</dt><dd class="mt-1 text-xl font-semibold tabular-nums {{ $gap === 0 ? 'text-green-800' : 'text-red-700' }}">{{ rupiah($gap) }}</dd>
            @if ($rec->isOpen())<p class="mt-1 text-xs text-muted">{{ $ready ? 'Sudah bisa diselesaikan.' : ($gap === 0 ? 'Masih ada mutasi bank yang belum cocok.' : 'Harus nol sebelum selesai.') }}</p>@else<p class="mt-1 text-xs text-muted">Diselesaikan {{ $rec->finisher->name }}, {{ $rec->finished_at->format('d/m/Y') }}</p>@endif</div>
    </dl>

    @if ($edit)
        <div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
            <form method="post" action="{{ route('rekonsiliasi.import', $rec->id) }}" enctype="multipart/form-data">@csrf
                <label class="btn has-focus-visible:outline-2 has-focus-visible:outline-rose-700"><x-icon name="import" class="size-4" />{{ $hasFile ? 'Ganti mutasi bank' : 'Unggah mutasi bank' }}<input name="berkas" type="file" required accept=".csv,.txt,.xlsx" class="sr-only" onchange="this.files.length && this.form.requestSubmit()"></label></form>
            @if ($hasFile)
                @if ($bank->isNotEmpty() && $book->isNotEmpty())<form method="post" action="{{ route('rekonsiliasi.auto', $rec->id) }}">@csrf<button class="btn">Cocokkan otomatis</button></form>@endif
                <x-delete :action="route('rekonsiliasi.clear', $rec->id)" confirm="Hapus mutasi yang diunggah? Pencocokannya ikut dilepas." label="Hapus unggahan" />
            @else<span class="text-muted">CSV atau Excel dari internet banking. <a class="link" href="{{ route('rekonsiliasi.template') }}">Unduh contoh</a>. Tanpa berkas, centang saja satu per satu.</span>@endif
        </div>
    @endif

    <div class="mt-4" x-data="matcher(@js($book->pluck('amount', 'id')), @js($bank->pluck('amount', 'id')))">
        @if ($edit)<form id="match" method="post" action="{{ route('rekonsiliasi.match', $rec->id) }}">@csrf</form>@endif
        <div class="grid items-start gap-4 {{ $hasFile ? 'lg:grid-cols-2' : '' }}">
            <section class="card min-w-0 overflow-hidden">
                <h2 class="flex items-baseline justify-between gap-3 px-4 py-3 text-sm"><span class="font-semibold">Di buku, belum {{ $hasFile ? 'cocok' : 'ada di rekening koran' }}</span><span class="text-muted tabular-nums">{{ $book->count() }} catatan</span></h2>
                @if ($book->isEmpty())<p class="border-t border-line px-4 py-6 text-sm text-muted">Semua catatan sudah cocok.</p>
                @else<div class="table-wrap border-t border-line"><table class="table">
                    <thead><tr>@if ($edit)<th class="w-8"><input type="checkbox" class="size-4 accent-rose-700" aria-label="Pilih semua catatan buku" @change="all('book', $el.checked)" :checked="book.length === {{ $book->count() }}"></th>@endif<th>Tanggal</th><th>Catatan</th><th class="num">Jumlah</th></tr></thead>
                    <tbody>@foreach ($book as $b)
                        <tr :class="book.includes('{{ $b->id }}') && 'bg-rose-50'">@if ($edit)<td><input id="buku-{{ $b->id }}" form="match" type="checkbox" name="buku[]" value="{{ $b->id }}" x-model="book" class="size-4 accent-rose-700" aria-label="Pilih {{ $b->number }}"></td>@endif
                            <td class="whitespace-nowrap">{{ \Carbon\Carbon::parse($b->date)->format('d/m/Y') }}</td><td><a class="link whitespace-nowrap" href="{{ $source($b) }}">{{ $b->number }}</a>@if ($b->memo)<span class="block text-xs break-words text-muted">{{ $b->memo }}</span>@endif</td><td class="num {{ $b->amount > 0 ? 'text-green-800' : '' }}">{{ $signed($b->amount) }}</td></tr>@endforeach</tbody>
                </table></div>@endif
            </section>
            @if ($hasFile)
                <section class="card min-w-0 overflow-hidden">
                    <h2 class="flex items-baseline justify-between gap-3 px-4 py-3 text-sm"><span class="font-semibold">Di rekening koran, belum cocok</span><span class="text-muted tabular-nums">{{ $bank->count() }} mutasi</span></h2>
                    @if ($bank->isEmpty())<p class="border-t border-line px-4 py-6 text-sm text-muted">Semua mutasi bank sudah cocok.</p>
                    @else<div class="table-wrap border-t border-line"><table class="table">
                        <thead><tr>@if ($edit)<th class="w-8"><input type="checkbox" class="size-4 accent-rose-700" aria-label="Pilih semua mutasi bank" @change="all('bank', $el.checked)" :checked="bank.length === {{ $bank->count() }}"></th>@endif<th>Tanggal</th><th>Keterangan</th><th class="num">Jumlah</th></tr></thead>
                        <tbody>@foreach ($bank as $m)
                            <tr :class="bank.includes('{{ $m->id }}') && 'bg-rose-50'">@if ($edit)<td><input form="match" type="checkbox" name="bank[]" value="{{ $m->id }}" x-model="bank" class="size-4 accent-rose-700" aria-label="Pilih mutasi {{ $m->description }}"></td>@endif
                                <td class="whitespace-nowrap">{{ $m->date->format('d/m/Y') }}</td>
                                <td class="min-w-40"><span class="break-words">{{ $m->description ?: 'Tanpa keterangan' }}</span>
                                    @if ($edit)<details class="mt-1"><summary class="link cursor-pointer text-xs">Catat ke buku</summary>
                                        <form method="post" action="{{ route('rekonsiliasi.record', [$rec->id, $m->id]) }}" class="mt-2 max-w-72 space-y-2">@csrf
                                            <x-account-select name="account_id" :accounts="$accounts" :value="$m->amount < 0 ? $accounts->firstWhere('system_key', 'bank_fee')?->id : null" aria-label="Akun" required />
                                            <input name="memo" class="input" maxlength="500" value="{{ $m->description }}" placeholder="Keterangan" aria-label="Keterangan">
                                            <button class="btn btn-sm">Catat {{ $m->amount > 0 ? 'uang masuk' : 'uang keluar' }}</button></form></details>@endif</td>
                                <td class="num {{ $m->amount > 0 ? 'text-green-800' : '' }}">{{ $signed($m->amount) }}</td></tr>@endforeach</tbody>
                    </table></div>@endif
                </section>
            @endif
        </div>
        @if ($edit && $book->isNotEmpty())
            <div x-show="book.length || bank.length" x-cloak class="sticky bottom-3 z-10 mt-4 flex flex-wrap items-center gap-x-6 gap-y-2 rounded-xl border border-line bg-white px-4 py-3 text-sm shadow-lg">
                <span>Buku <strong class="tabular-nums" x-text="money(sum('book'))"></strong></span>
                @if ($hasFile)<span x-show="bank.length">Bank <strong class="tabular-nums" x-text="money(sum('bank'))"></strong></span><span x-show="bank.length && gap() !== 0" class="text-red-700">Selisih <strong class="tabular-nums" x-text="money(Math.abs(gap()))"></strong></span>@endif
                <button form="match" class="btn btn-primary ml-auto disabled:cursor-not-allowed disabled:opacity-40" :disabled="!ready()" x-text="bank.length ? 'Cocokkan' : 'Tandai ada di rekening koran'">Cocokkan</button>
            </div>
        @endif
    </div>

    @if ($groups->isNotEmpty())
        <details class="card mt-4 overflow-hidden" @if (! $rec->isOpen()) open @endif>
            <summary class="cursor-pointer px-4 py-3 text-sm font-semibold">Sudah cocok ({{ $groups->count() }})</summary>
            <div class="table-wrap border-t border-line"><table class="table">
                <thead><tr><th>Di buku</th>@if ($hasFile)<th>Di rekening koran</th>@endif<th class="num">Jumlah</th>@if ($edit)<th></th>@endif</tr></thead>
                <tbody>@foreach ($groups as $g)<tr>
                    <td>@foreach ($g->buku as $b)<span class="block"><a class="link" href="{{ $source($b) }}">{{ $b->number }}</a> <span class="text-muted">{{ \Carbon\Carbon::parse($b->date)->format('d/m/Y') }}</span></span>@endforeach</td>
                    @if ($hasFile)<td>@forelse ($g->bank as $m)<span class="block break-words">{{ $m->date->format('d/m/Y') }} <span class="text-muted">{{ $m->description }}</span></span>@empty<span class="text-muted">Ditandai manual</span>@endforelse</td>@endif
                    <td class="num">{{ $signed((int) $g->buku->sum('amount')) }}</td>
                    @if ($edit)<td class="text-right"><form method="post" action="{{ route('rekonsiliasi.unmatch', [$rec->id, $g->id]) }}">@csrf @method('DELETE')<button class="link cursor-pointer">Lepas</button></form></td>@endif</tr>@endforeach</tbody>
            </table></div>
        </details>
    @endif
</x-layout>
