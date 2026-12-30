@props(['jenis', 'document', 'plain' => false])
@php
    use App\Models\Jenis;
    $num = $plain ? 'r' : 'num';
    $hpp = auth()->user()->can('lihat-hpp'); $done = ! $document->isDraft();
    $qty = fn ($l) => jumlah($l->qty).' '.$l->unit.((float) $l->factor === 1.0 ? '' : ' ('.jumlah($l->base_qty).' '.$l->item->unit.')');
    [$columns, $rows] = match ($jenis) {
        Jenis::PindahGudang => [['Barang', '~Jumlah'], $document->lines->map(fn ($l) => [$l->item->label(), $qty($l)])],
        Jenis::StokAwal => [['Barang', '~Jumlah', '~Harga satuan', '#Nilai'], $document->lines->map(fn ($l) => [$l->item->label(), $qty($l), jumlah($l->unit_cost), (int) \App\Support\Kuantitas::harga($l->qty, $l->unit_cost)])],
        Jenis::Penyesuaian => [['Barang', '~Jumlah', ...($hpp ? ($document->masuk() ? ['~Harga satuan', '#Nilai'] : ['#Nilai']) : [])], $document->lines->map(fn ($l) => [$l->item->label(), $qty($l),
            ...($hpp ? [...($document->masuk() ? [$l->unit_cost === null ? 'HPP rata-rata' : jumlah($l->unit_cost)] : []), $l->value] : [])])],
        Jenis::Opname => [['Barang', '~Dihitung', ...($done ? ['~Menurut sistem', '~Selisih', ...($hpp ? ['#Nilai'] : [])] : [])], $document->lines->map(fn ($l) => [$l->item->label(), $qty($l),
            ...($done ? [jumlah($l->system_qty), jumlah(bcsub($l->base_qty, $l->system_qty, 4)), ...($hpp ? [$l->value] : [])] : [])])],
        Jenis::Kas, Jenis::Reimburse => [['Untuk', 'Keterangan', '#Jumlah'], $document->lines->map(fn ($l) => [$l->category?->name ?? $l->account->name, $l->memo, $l->amount])->push(['Total', '', $document->total])],
        Jenis::Transfer => [['Rincian', '#Jumlah'], collect([['Transfer', $document->amount], ['Biaya transfer', $document->fee], ['Total keluar', $document->amount + $document->fee]])],
        Jenis::Aset => [['Rincian', '#Jumlah'], collect([['Harga perolehan', $document->cost], ['Nilai sisa', $document->salvage], ['Akumulasi penyusutan', $document->akumulasi()], ['Nilai buku', $document->cost - $document->akumulasi()]])],
        Jenis::Penyusutan => [['Aset', '#Jumlah'], $document->lines->map(fn ($l) => [$l->asset->label(), $l->amount])->push(['Total', $document->total])],
        Jenis::Pelepasan => [['Rincian', '#Jumlah'], collect([['Harga perolehan', $document->asset->cost], ['Akumulasi penyusutan', $done ? $document->accumulated : $document->asset->akumulasi()], ['Harga jual', $document->proceeds],
            ...($done ? [[$document->hasil() < 0 ? 'Rugi' : 'Laba', abs($document->hasil())]] : [])])],
        Jenis::SaldoAwal => [['Akun', '#Debit', '#Kredit'], $document->lines->map(fn ($l) => [$l->account->label(), $l->debit, $l->credit])->push(['Total', (int) $document->lines->sum('debit'), (int) $document->lines->sum('credit')])],
        default => [['Akun', 'Keterangan', '#Debit', '#Kredit'], $document->lines->map(fn ($l) => [$l->account->label(), $l->memo, $l->debit, $l->credit])->push(['Total', '', (int) $document->lines->sum('debit'), (int) $document->lines->sum('credit')])],
    };
@endphp
<table @class(['table' => ! $plain])>
    <thead><tr>@foreach ($columns as $c)<th class="{{ in_array($c[0], ['#', '~'], true) ? $num : '' }}">{{ ltrim($c, '#~') }}</th>@endforeach</tr></thead>
    <tbody>@foreach ($rows as $row)<tr @class(['total font-semibold' => $loop->last && ! $jenis->berstok()])>@foreach ($columns as $i => $c)<td class="{{ in_array($c[0], ['#', '~'], true) ? $num : '' }}">{{ $c[0] === '#' ? angka($row[$i]) : $row[$i] }}</td>@endforeach</tr>@endforeach</tbody>
</table>
