@php
    $query = request()->query();
    $today = today()->toImmutable();
    $presets = $single ? ['Hari ini' => [$today, $today], 'Akhir bulan lalu' => [$today->startOfMonth(), $today->startOfMonth()->subDay()], 'Akhir tahun lalu' => [$today->startOfYear(), $today->startOfYear()->subDay()]] : ['Bulan ini' => [$today->startOfMonth(), $today], 'Bulan lalu' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()], 'Tahun ini' => [$today->startOfYear(), $today], 'Tahun lalu' => [$today->subYear()->startOfYear(), $today->subYear()->endOfYear()]];
@endphp
<x-layout :title="$report['judul']" :width="count($report['kolom']) > 3 ? 'max-w-6xl' : 'max-w-3xl'" :back="$name === 'riwayat-bank' ? null : ['Laporan', route('laporan.index')]">
    <x-slot:actions>
        <x-download route="laporan.csv" :params="[$name] + $query" />
        <a href="{{ route('laporan.cetak', [$name] + $query) }}" target="_blank" class="btn">Cetak</a>
    </x-slot:actions>
    @if (($report['seimbang'] ?? true) === false)<x-notice tone="error" role="alert">Laporan ini tidak seimbang. Hubungi pengelola aplikasi.</x-notice>@endif
    @if (! empty($report['catatan']))<x-notice><p>Ada akun aset yang berbeda dengan daftar ini. Biasanya karena asetnya belum didaftarkan.</p>@foreach ($report['catatan'] as $c)<p>{{ $c }}</p>@endforeach</x-notice>@endif
    <div class="card overflow-hidden">
        <form method="get" class="flex flex-wrap items-center gap-2.5 border-b border-line p-3">
            @if ($accounts)<div class="w-full sm:w-64"><x-account-select name="account_id" :accounts="$accounts" :value="$account->id" aria-label="Akun" /></div>@endif
            @if ($items)<div class="w-full sm:w-64"><select name="item_id" class="input" aria-label="Barang">@foreach ($items as $i)<option value="{{ $i->id }}" @selected($item?->id === $i->id)>{{ $i->label() }}</option>@endforeach</select></div>@endif
            @if ($contacts)<div class="w-full sm:w-64"><select name="contact_id" class="input" aria-label="Kontak">@foreach ($contacts as $c)<option value="{{ $c->id }}" @selected($contact?->id === $c->id)>{{ $c->name }}</option>@endforeach</select></div>@endif
            @if ($warehouses)<div class="w-full sm:w-44"><select name="warehouse_id" class="input" aria-label="Gudang"><option value="">Semua gudang</option>@foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected($warehouse?->id === $w->id)>{{ $w->name }}</option>@endforeach</select></div>@endif
            <div class="flex w-full items-center gap-2 sm:w-auto">
                @if (! $single)
                    <input name="from" type="date" class="input min-w-0 max-sm:px-2 sm:w-36" aria-label="Dari tanggal" value="{{ $from->toDateString() }}"><span class="text-sm text-muted">s.d.</span>
                @else<span class="text-sm text-muted">Per</span>@endif
                <input name="to" type="date" class="input min-w-0 max-sm:px-2 sm:w-36" aria-label="{{ $single ? 'Per tanggal' : 'Sampai tanggal' }}" value="{{ $to->toDateString() }}">
            </div>
            @if ($comparisons)<div class="w-full sm:w-52"><select name="banding" class="input" aria-label="Bandingkan"><option value="">Tanpa pembanding</option>@foreach ($comparisons as $key => $label)<option value="{{ $key }}" @selected($comparison === $key)>{{ $label }}</option>@endforeach</select></div>@endif
            <button class="btn">Terapkan</button>
            <div class="flex flex-wrap gap-x-3 text-sm sm:ml-auto">
                @foreach ($presets as $label => [$a, $b])<a href="{{ route('laporan', array_filter([$name, 'account_id' => $account?->id, 'item_id' => $item?->id, 'contact_id' => $contact?->id, 'warehouse_id' => $warehouse?->id, 'banding' => $comparison, 'from' => $single ? null : $a->toDateString(), 'to' => $b->toDateString()])) }}" class="py-1 {{ $to->isSameDay($b) && ($single || $from->isSameDay($a)) ? 'font-medium text-rose-700' : 'text-muted hover:text-black' }}">{{ $label }}</a>@endforeach
            </div>
        </form>
        <p class="px-5 py-2.5 text-sm text-muted">{{ $report['periode'] }}{{ collect($report['kolom'])->contains(fn ($k) => $k[0] === '#') ? ', dalam rupiah' : '' }}{{ isset($report['satuan']) ? ', jumlah dalam '.$report['satuan'] : '' }}</p>
        @if ($report['baris'] === [])<p class="border-t border-line px-5 py-10 text-center text-sm text-muted">Belum ada data untuk ditampilkan.</p>@else<div class="table-wrap border-t border-line"><x-report :$report /></div>@endif
    </div>
</x-layout>
