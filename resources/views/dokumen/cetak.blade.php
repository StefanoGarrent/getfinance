@php
    use App\Models\Jenis;
    $d = $document; $kas = $jenis === Jenis::Kas;
    $title = $kas ? ($d->masuk() ? 'Bukti kas masuk' : 'Bukti kas keluar') : 'Bukti '.mb_strtolower($jenis->nama());
@endphp
<x-print :title="$title.' '.$d->number" :notice="$company['company_name'] ? null : 'Nama perusahaan belum diisi.'">
    <x-slot:style>td, th { padding: 6px 8px; border-bottom: 1px solid #e7e5e4; } .total td { font-weight: 600; border-top: 1px solid #111; } .sign { margin-top: 40px; display: grid; grid-template-columns: repeat(3, 1fr); gap: 24px; text-align: center; } .sign span { display: block; margin-top: 64px; border-top: 1px solid #111; }</x-slot:style>
    <div class="row"><div><h2>{{ $company['company_name'] }}</h2><p class="muted" style="white-space: pre-line">{{ $company['company_address'] }}</p><p class="muted">{{ $company['company_phone'] }}</p></div>
        <div><h2>{{ $title }}</h2><p>{{ $d->number }}</p><p>{{ tanggal($d->date) }}</p>@if ($d->isVoid())<p style="color: #b91c1c; font-weight: 600">BATAL</p>@endif</div></div>
    <div style="margin: 20px 0">
        @if ($kas)<p>{{ $d->masuk() ? 'Diterima dari' : 'Dibayar kepada' }}: {{ $d->party ?: '-' }}</p><p>Rekening: {{ $d->cashAccount->name }}</p>
        @elseif ($jenis === Jenis::PindahGudang)<p>Dari: {{ $d->fromWarehouse->name }}</p><p>Ke: {{ $d->toWarehouse->name }}</p>
        @elseif ($jenis->berstok())<p>Gudang: {{ $d->warehouse->name }}</p>
        @elseif ($jenis === Jenis::Transfer)<p>Dari: {{ $d->from->name }}</p><p>Ke: {{ $d->to->name }}</p>@endif
        @if ($d->memo)<p>Keterangan: {{ $d->memo }}</p>@endif
    </div>
    <x-document-lines :$jenis :$document plain />
    @if ($kas || $jenis === Jenis::Transfer)<p style="margin-top: 12px">Terbilang: {{ terbilang($d->nilai()) }}</p>@endif
    <div class="sign"><div>Dibuat<span>{{ $d->creator->name }}</span></div><div>Disetujui<span>&nbsp;</span></div><div>{{ $kas && ! $d->masuk() ? 'Diterima' : 'Diketahui' }}<span>&nbsp;</span></div></div>
</x-print>
