@props(['jenis', 'document', 'plain' => false])
@php
    use App\Models\Jenis;
    $num = $plain ? 'r' : 'num';
    [$columns, $rows] = match ($jenis) {
        Jenis::Kas => [['Akun', 'Keterangan', '#Jumlah'], $document->lines->map(fn ($l) => [$l->account->label(), $l->memo, $l->amount])->push(['Total', '', $document->total])],
        Jenis::Transfer => [['Rincian', '#Jumlah'], collect([['Transfer', $document->amount], ['Biaya transfer', $document->fee], ['Total keluar', $document->amount + $document->fee]])],
        Jenis::SaldoAwal => [['Akun', '#Debit', '#Kredit'], $document->lines->map(fn ($l) => [$l->account->label(), $l->debit, $l->credit])->push(['Total', (int) $document->lines->sum('debit'), (int) $document->lines->sum('credit')])],
        default => [['Akun', 'Keterangan', '#Debit', '#Kredit'], $document->lines->map(fn ($l) => [$l->account->label(), $l->memo, $l->debit, $l->credit])->push(['Total', '', (int) $document->lines->sum('debit'), (int) $document->lines->sum('credit')])],
    };
@endphp
<table @class(['table' => ! $plain])>
    <thead><tr>@foreach ($columns as $c)<th class="{{ $c[0] === '#' ? $num : '' }}">{{ ltrim($c, '#') }}</th>@endforeach</tr></thead>
    <tbody>@foreach ($rows as $row)<tr @class(['total font-semibold' => $loop->last])>@foreach ($columns as $i => $c)<td class="{{ $c[0] === '#' ? $num : '' }}">{{ $c[0] === '#' ? angka($row[$i]) : $row[$i] }}</td>@endforeach</tr>@endforeach</tbody>
</table>
