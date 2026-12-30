@php $income = $month['pendapatan'] + $month['pendapatan_lain']; $cost = $month['hpp'] + $month['beban'] + $month['beban_lain']; $scale = max(1, $income, $cost); @endphp
<x-layout title="Dashboard">
    @unless ($startDate)
        <x-notice>Tanggal mulai pembukuan belum diatur, jadi transaksi belum bisa diberlakukan.
            @can('kelola-perusahaan')<a class="font-medium underline" href="{{ route('perusahaan') }}">Atur sekarang</a>@else Minta admin mengaturnya.@endcan</x-notice>
    @endunless
    @if ($check && $check['masalah'])
        <x-notice tone="error" role="alert"><p class="font-medium">Pemeriksaan {{ \Carbon\Carbon::parse($check['waktu'])->format('d/m/Y H:i') }} menemukan angka yang tidak cocok.</p>@foreach (array_slice($check['masalah'], 0, 5) as $m)<p>{{ $m }}</p>@endforeach</x-notice>
    @endif
    <div class="grid gap-4 lg:grid-cols-5">
        <section class="card flex flex-col p-5 lg:col-span-2">
            <h2 class="text-sm text-muted">Kas dan bank</h2>
            <p class="mt-1 text-3xl font-semibold tracking-tight break-words tabular-nums {{ $cash->sum('balance') < 0 ? 'text-red-700' : '' }}">{{ rupiah($cash->sum('balance')) }}</p>
            <ul class="mt-4 divide-y divide-stone-100 border-t border-line text-sm">
                @foreach ($cash as $row)
                    <li><a class="flex justify-between gap-3 py-2 hover:text-rose-700" href="{{ route('laporan', ['riwayat-bank', 'account_id' => $row['account']->id]) }}"><span class="truncate">{{ $row['account']->name }}</span><span class="tabular-nums {{ $row['balance'] < 0 ? 'text-red-700' : '' }}">{{ rupiah($row['balance']) }}</span></a></li>
                @endforeach
            </ul>
        </section>
        <section class="card flex flex-col p-5 lg:col-span-3">
            <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
                <div><h2 class="text-sm text-muted">Laba {{ today()->translatedFormat('F') }}</h2><p class="mt-1 text-3xl font-semibold tracking-tight break-words tabular-nums {{ $month['laba'] < 0 ? 'text-red-700' : '' }}">{{ rupiah($month['laba']) }}</p></div>
                <div class="sm:text-right"><p class="text-sm text-muted">Sejak Januari</p><p class="mt-1 font-semibold tabular-nums {{ $year < 0 ? 'text-red-700' : '' }}">{{ rupiah($year) }}</p></div>
            </div>
            <dl class="mt-5 space-y-3 text-sm">
                @foreach (['Pendapatan' => [$income, '#007fa8'], 'Beban' => [$cost, '#b4234f']] as $label => [$amount, $color])
                    <div><div class="flex justify-between gap-3"><dt>{{ $label }}</dt><dd class="font-medium tabular-nums">{{ rupiah($amount) }}</dd></div><div class="mt-1.5 h-2 rounded-full bg-sand"><div class="h-2 rounded-full" style="width: {{ max(0, $amount) / $scale * 100 }}%; background: {{ $color }}"></div></div></div>
                @endforeach
            </dl>
        </section>
    </div>
    <div class="mt-4 grid items-start gap-4 md:grid-cols-2">@foreach ($bills as $bill)<x-bills :$bill />@endforeach</div>
    <div class="mt-4 grid items-start gap-4 lg:grid-cols-3">
        <section class="card p-5 lg:col-span-2"><h2 class="font-semibold">Pendapatan dan beban 12 bulan terakhir</h2><x-chart :$chart /></section>
        <div class="space-y-4">
        @if ($reimburse->count)<a href="{{ route('dokumen.index', ['reimburse', 'bayar' => 'belum']) }}" class="card flex items-baseline justify-between gap-3 px-5 py-4 hover:border-stone-400"><span><span class="block font-semibold">Reimburse belum diganti</span><span class="text-sm text-muted">{{ $reimburse->count }} catatan</span></span><span class="font-semibold tabular-nums">{{ rupiah((int) $reimburse->total) }}</span></a>@endif
        @if ($low->isNotEmpty())<x-low-stock :$low />@endif
        <section class="card overflow-hidden"><h2 class="border-b border-line px-5 py-3.5 font-semibold">Draf yang belum berlaku</h2>
            <div class="divide-y divide-stone-100">
            @forelse ($drafts as $d)
                <a href="{{ route('dokumen.show', [$d::jenis()->slug(), $d->id]) }}" class="flex justify-between gap-3 px-5 py-3 text-sm hover:bg-cream"><span class="min-w-0"><span class="block truncate font-medium">{{ $d->memo ?: $d::jenis()->nama() }}</span><span class="text-xs text-muted">{{ $d->date->format('d/m/Y') }}</span></span><span class="whitespace-nowrap tabular-nums">{{ $d->ringkas() }}</span></a>
            @empty<p class="px-5 py-4 text-sm text-muted">Tidak ada draf. Semua catatan sudah masuk laporan.</p>@endforelse
            </div>
        </section>
        </div>
    </div>
</x-layout>
