@php [$in, $out] = $book->partition(fn ($b) => $b->amount > 0); @endphp
<x-print title="Rekonsiliasi bank">
    <x-slot:style>td, th { padding: 4px 6px; border-bottom: 1px solid #e7e5e4; } .total td { font-weight: 600; border-top: 1px solid #111; } .head td { font-weight: 600; padding-top: 12px; } tr { break-inside: avoid; }</x-slot:style>
    <div style="text-align: center; margin-bottom: 16px"><h2>{{ $company['company_name'] ?: 'Get Finance' }}</h2><h3>Rekonsiliasi {{ $rec->account->label() }}</h3><p class="muted">Per {{ tanggal($rec->date) }}, dalam rupiah{{ $rec->isOpen() ? '. Belum selesai' : '' }}</p></div>
    <table>
        <tr class="total"><td colspan="3">Saldo menurut buku</td><td class="r">{{ angka($ledger) }}</td></tr>
        @foreach ([['Dikurangi: uang masuk yang belum ada di rekening koran', $in], ['Ditambah: uang keluar yang belum ada di rekening koran', $out]] as [$label, $rows])
            <tr class="head"><td colspan="4">{{ $label }}</td></tr>
            @forelse ($rows as $b)<tr><td>{{ \Carbon\Carbon::parse($b->date)->format('d/m/Y') }}</td><td>{{ $b->number }}</td><td>{{ $b->memo }}</td><td class="r">{{ angka(-$b->amount) }}</td></tr>@empty<tr><td colspan="3" class="muted">Tidak ada</td><td class="r">-</td></tr>@endforelse
        @endforeach
        <tr class="total"><td colspan="3">Seharusnya di rekening koran</td><td class="r">{{ angka($ledger - (int) $book->sum('amount')) }}</td></tr>
        <tr><td colspan="3">Saldo rekening koran</td><td class="r">{{ angka($rec->ending_balance) }}</td></tr>
        <tr class="total"><td colspan="3">Selisih</td><td class="r">{{ angka($rec->ending_balance - $matched) }}</td></tr>
    </table>
</x-print>
