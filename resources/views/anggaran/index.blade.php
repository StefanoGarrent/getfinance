@php $manage = auth()->user()->can('kelola-pembukuan'); $sum = fn (string ...$g) => (int) $accounts->whereIn('group', $g)->sum(fn ($a) => $totals[$a->id] ?? 0);
    $profit = $sum('pendapatan', 'pendapatan_lain') - $sum('hpp', 'beban', 'beban_lain'); @endphp
<x-layout :title="'Anggaran '.$year" width="max-w-4xl">
    <x-slot:actions><a class="btn" href="{{ route('anggaran.index', ['tahun' => $year - 1]) }}">{{ $year - 1 }}</a><a class="btn" href="{{ route('anggaran.index', ['tahun' => $year + 1]) }}">{{ $year + 1 }}</a>
        <a class="btn btn-primary" href="{{ route('laporan', ['anggaran', 'from' => "$year-01-01", 'to' => $year == today()->year ? today()->endOfMonth()->toDateString() : "$year-12-31"]) }}">Bandingkan realisasi</a></x-slot:actions>
    @if ($manage && $totals->isEmpty() && $hasPrevious)
        <form method="post" action="{{ route('anggaran.copy', $year) }}" class="card mb-4 flex flex-wrap items-center gap-3 p-4 text-sm">@csrf
            <span>Mulai dari anggaran {{ $year - 1 }}, dinaikkan</span><input name="naik" type="number" min="-90" max="500" value="{{ old('naik', 0) }}" class="input w-20 text-right" aria-label="Kenaikan persen"><span>persen</span><button class="btn">Salin</button></form>
    @endif
    <div class="card table-wrap"><table class="table table-hover">
        <thead><tr><th>Akun</th><th class="num">Setahun</th>@if ($manage)<th></th>@endif</tr></thead>
        <tbody>@foreach ($accounts->groupBy('group')->sortBy(fn ($g, $k) => array_search($k, array_keys(\App\Models\Account::GROUPS))) as $group => $items)
            <tr><td colspan="3" class="bg-cream/60 font-medium">{{ \App\Models\Account::GROUPS[$group][0] }}</td></tr>
            @foreach ($items as $a)<tr><td class="pl-8!">{{ $a->label() }}</td><td class="num">{{ angka((int) ($totals[$a->id] ?? 0)) }}</td>@if ($manage)<td class="text-right"><a class="link" href="{{ route('anggaran.edit', [$year, $a->id]) }}" aria-label="Atur anggaran {{ $a->name }}">Atur</a></td>@endif</tr>@endforeach
        @endforeach
        <tr class="font-semibold"><td>Laba yang dianggarkan</td><td class="num">{{ angka($profit) }}</td>@if ($manage)<td></td>@endif</tr></tbody>
    </table></div>
</x-layout>
