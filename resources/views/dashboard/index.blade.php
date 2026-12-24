@php $income = $month['pendapatan'] + $month['pendapatan_lain']; $cost = $month['hpp'] + $month['beban'] + $month['beban_lain']; @endphp
<x-layout title="Dashboard">
    @unless ($startDate)
        <p class="mb-5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">Tanggal mulai pembukuan belum diatur, jadi transaksi belum bisa diberlakukan.
            @can('kelola-perusahaan')<a class="font-medium underline" href="{{ route('perusahaan') }}">Atur sekarang</a>@else Minta admin mengaturnya.@endcan</p>
    @endunless
    @if ($check && $check['masalah'])
        <div role="alert" class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"><p class="font-medium">Pemeriksaan {{ \Carbon\Carbon::parse($check['waktu'])->format('d/m/Y H:i') }} menemukan angka yang tidak cocok.</p>@foreach (array_slice($check['masalah'], 0, 5) as $m)<p>{{ $m }}</p>@endforeach</div>
    @endif
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat label="Kas dan bank" :value="rupiah($cash->sum('balance'))" />
        <x-stat label="Pendapatan bulan ini" :value="rupiah($income)" />
        <x-stat label="Beban bulan ini" :value="rupiah($cost)" />
        <x-stat label="Laba bulan ini" :value="rupiah($month['laba'])" :tone="$month['laba'] < 0 ? 'bad' : null" :note="'Sejak Januari '.rupiah($year)" />
    </div>
    <section class="card mt-5 p-4"><h2 class="font-semibold">Pendapatan dan beban 12 bulan terakhir</h2><x-chart :$chart /></section>
    <div class="mt-5 grid gap-5 lg:grid-cols-2">
        <section class="card"><h2 class="px-4 pt-3 font-semibold">Saldo rekening</h2>
            <div class="table-wrap"><table class="table"><tbody>
                @foreach ($cash as $row)<tr><td><a class="hover:underline" href="{{ route('laporan', ['buku-besar', 'account_id' => $row['account']->id]) }}">{{ $row['account']->name }}</a></td><td class="num {{ $row['balance'] < 0 ? 'text-red-700' : '' }}">{{ rupiah($row['balance']) }}</td></tr>@endforeach
            </tbody></table></div></section>
        <section class="card"><h2 class="px-4 pt-3 font-semibold">Draf yang belum berlaku</h2>
            @forelse ($drafts as $d)
                <a href="{{ route('dokumen.show', [$d::jenis()->slug(), $d->id]) }}" class="flex justify-between gap-3 px-4 py-2.5 text-sm hover:bg-stone-50"><span class="min-w-0"><span class="block truncate">{{ $d->memo ?: $d::jenis()->nama() }}</span><span class="text-xs text-stone-500">{{ $d::jenis()->nama() }}, {{ $d->date->format('d/m/Y') }}</span></span><span class="whitespace-nowrap tabular-nums">{{ rupiah($d->nilai()) }}</span></a>
            @empty<p class="px-4 py-3 text-sm text-stone-500">Tidak ada draf.</p>@endforelse
        </section>
    </div>
</x-layout>
