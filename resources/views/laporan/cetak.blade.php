<x-print :title="$report['judul']" :landscape="count($report['kolom']) > 6">
    <x-slot:style>td, th { padding: 4px 6px; border-bottom: 1px solid #e7e5e4; } .head td { padding-top: 12px; font-weight: 600; } .total td { font-weight: 600; border-top: 1px solid #111; } tr { break-inside: avoid; }</x-slot:style>
    <div style="text-align: center; margin-bottom: 16px"><h2>{{ $company['company_name'] ?: 'Get Finance' }}</h2><h3>{{ $report['judul'] }}</h3><p class="muted">{{ $report['periode'] }}{{ collect($report['kolom'])->contains(fn ($k) => $k[0] === '#') ? ', dalam rupiah' : '' }}{{ isset($report['satuan']) ? ', jumlah dalam '.$report['satuan'] : '' }}</p></div>
    <x-report :$report plain />
</x-print>
