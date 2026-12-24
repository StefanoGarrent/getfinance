@props(['report', 'plain' => false])
@php $num = $plain ? 'r' : 'num'; $cols = $report['kolom']; $ledger = $cols[0] === 'Tanggal'; @endphp
<table @class(['table report' => ! $plain])>
    <thead><tr>@foreach ($cols as $c)<th class="{{ in_array($c[0], ['#', '~'], true) ? $num : '' }}">{{ ltrim($c, '#~') }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach ($report['baris'] as $row)
        @if ($row['jenis'] === 'judul')
            <tr class="head"><td colspan="{{ count($cols) }}">@if ($row['url'] && ! $plain)<a class="hover:text-rose-700 hover:underline" href="{{ $row['url'] }}">{{ $row['sel'][0] }}</a>@else{{ $row['sel'][0] }}@endif</td></tr>
        @else
            <tr @class(['total' => $row['jenis'] === 'total'])>
                @foreach ($cols as $i => $c)
                    @php $cell = $row['sel'][$i] ?? null; $link = $row['url'] && ! $plain && $i === ($ledger ? 1 : 0); @endphp
                    <td class="{{ in_array($c[0], ['#', '~'], true) ? $num : ($ledger && $i < 2 ? 'whitespace-nowrap' : '') }}" @if ($i === 0 && $row['tingkat']) style="padding-left: {{ 1.25 + $row['tingkat'] * 1.1 }}rem" @endif>@if ($link)<a class="hover:text-rose-700 hover:underline" href="{{ $row['url'] }}">{{ $cell }}</a>@else{{ match ($c[0]) { '#' => angka($cell), '~' => $cell === null ? '' : jumlah($cell), default => $cell } }}@endif</td>
                @endforeach
            </tr>
        @endif
    @endforeach
    </tbody>
</table>
