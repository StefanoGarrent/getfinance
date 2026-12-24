@props(['chart'])
@php
    $series = ['pendapatan' => ['Pendapatan', '#007fa8'], 'beban' => ['Beban', '#b4234f']];
    $max = max(1, $chart->max('pendapatan'), $chart->max('beban'));
    $step = 10 ** floor(log10($max)); $top = collect([1, 2, 2.5, 5, 10])->map(fn ($n) => $n * $step)->first(fn ($n) => $n >= $max);
    $short = fn ($n) => match (true) { $n >= 1e9 => jumlah($n / 1e9).' M', $n >= 1e6 => jumlah($n / 1e6).' jt', $n >= 1e3 => jumlah($n / 1e3).' rb', default => jumlah($n) };
    $empty = $chart->every(fn ($c) => ! $c['pendapatan'] && ! $c['beban']);
@endphp
@if ($empty)
    <p class="mt-2 text-sm text-stone-500">Belum ada transaksi.</p>
@else
    <div class="mt-2 flex gap-4 text-sm">@foreach ($series as [$label, $color])<span class="flex items-center gap-1.5"><span class="size-3 rounded-sm" style="background: {{ $color }}"></span>{{ $label }}</span>@endforeach</div>
    <div class="mt-4 flex gap-2 text-xs text-stone-500" aria-hidden="true">
        <div class="relative h-48 w-14 shrink-0 text-right">@foreach ([1, .5, 0] as $y)<span class="absolute right-0 -translate-y-1/2" style="top: {{ 100 - $y * 100 }}%">{{ $short($top * $y) }}</span>@endforeach</div>
        <div class="min-w-0 grow">
            <div class="relative h-48">
                @foreach ([1, .5, 0] as $y)<div class="absolute inset-x-0 border-t border-stone-200" style="top: {{ 100 - $y * 100 }}%"></div>@endforeach
                <div class="absolute inset-0 grid grid-cols-12">
                    @foreach ($chart as $c)
                        <div class="group relative flex items-end justify-center gap-0.5 px-0.5 hover:bg-stone-100/60">
                            @foreach ($series as $key => [$label, $color])<div class="w-full max-w-4 rounded-t" style="height: {{ max(0, $c[$key]) / $top * 100 }}%; background: {{ $color }}"></div>@endforeach
                            <div class="pointer-events-none absolute top-0 z-10 hidden rounded-lg border border-stone-200 bg-white p-2 whitespace-nowrap text-black shadow-md group-hover:block {{ $loop->index < 6 ? 'left-0' : 'right-0' }}">
                                <p class="font-medium">{{ $c['bulan']->translatedFormat('F Y') }}</p>
                                @foreach ($series as $key => [$label, $color])<p class="flex items-center gap-1.5 tabular-nums"><span class="size-2 rounded-sm" style="background: {{ $color }}"></span>{{ $label }} {{ rupiah($c[$key]) }}</p>@endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="mt-1.5 grid grid-cols-12 text-center">@foreach ($chart as $c)<span class="{{ $loop->index % 2 ? '' : 'invisible sm:visible' }}">{{ $c['bulan']->translatedFormat('M') }}</span>@endforeach</div>
        </div>
    </div>
    <details class="mt-3 text-sm"><summary class="link cursor-pointer">Lihat sebagai tabel</summary>
        <div class="table-wrap"><table class="table"><thead><tr><th>Bulan</th><th class="num">Pendapatan</th><th class="num">Beban</th><th class="num">Laba</th></tr></thead>
            <tbody>@foreach ($chart as $c)<tr><td>{{ $c['bulan']->translatedFormat('F Y') }}</td><td class="num">{{ angka($c['pendapatan']) }}</td><td class="num">{{ angka($c['beban']) }}</td><td class="num">{{ angka($c['pendapatan'] - $c['beban']) }}</td></tr>@endforeach</tbody></table></div>
    </details>
@endif
