@php
    use App\Models\Jenis;
    $d = $document; $kas = $jenis === Jenis::Kas;
    $trade = $jenis->sisi() !== null; $stage = $jenis->tahap(); $side = $jenis->sisi();
    $title = $trade ? match ($jenis) { Jenis::Pengiriman => 'Surat jalan', Jenis::FakturJual => 'Faktur', Jenis::TerimaBayar => 'Kuitansi', Jenis::PesananBeli => 'Pesanan pembelian', default => $jenis->nama() } : ($kas ? ($d->masuk() ? 'Bukti kas masuk' : 'Bukti kas keluar') : 'Bukti '.mb_strtolower($jenis->nama()));
@endphp
<x-print :title="$title.' '.$d->number" :notice="$company['company_name'] ? null : 'Nama perusahaan belum diisi.'">
    <x-slot:style>td, th { padding: 6px 8px; border-bottom: 1px solid #e7e5e4; } .total td { font-weight: 600; border-top: 1px solid #111; } .sign { margin-top: 40px; display: grid; grid-template-columns: repeat(3, 1fr); gap: 24px; text-align: center; } .sign span { display: block; margin-top: 64px; border-top: 1px solid #111; }</x-slot:style>
    <div class="row"><div><h2>{{ $company['company_name'] }}</h2><p class="muted" style="white-space: pre-line">{{ $company['company_address'] }}</p><p class="muted">{{ $company['company_phone'] }}</p>@if ($trade && $d->tax_total && $company['company_npwp'])<p class="muted">NPWP: {{ $company['company_npwp'] }}</p>@endif</div>
        <div><h2>{{ $title }}</h2><p>{{ $d->number }}</p><p>{{ tanggal($d->date) }}</p>@if ($d->isVoid())<p style="color: #b91c1c; font-weight: 600">BATAL</p>@endif</div></div>
    <div style="margin: 20px 0">
        @if ($trade)
            <div class="row"><div><p class="muted">{{ $stage === 'kirim' && $side->jual() ? 'Dikirim ke' : $side->kontak() }}</p><p><strong>{{ $d->contact->name }}</strong></p><p style="white-space: pre-line">{{ $d->contact->address }}</p><p>{{ $d->contact->phone }}</p>@if ($d->tax_total && $d->contact->npwp)<p>NPWP: {{ $d->contact->npwp }}</p>@endif</div>
                <div>@if ($stage === 'faktur')<p>Jatuh tempo: {{ tanggal($d->due_date) }}</p>@endif @if ($stage === 'pesanan' && $d->due_date)<p>{{ $jenis === Jenis::Penawaran ? 'Berlaku sampai' : 'Tanggal' }}: {{ tanggal($d->due_date) }}</p>@endif @if ($d->reference)<p>Referensi: {{ $d->reference }}</p>@endif @if (in_array($stage, ['bayar', 'kembali'], true) && $d->cashAccount)<p>Rekening: {{ $d->cashAccount->name }}</p>@endif @if ($stage === 'bayar' && $d->withheld)<p>{{ $d->withholding->name }}: {{ rupiah($d->withheld) }}{{ $d->withholding_ref ? ', bukti '.$d->withholding_ref : '' }}</p>@endif @foreach ($d->asal() as $a)<p>{{ $a::jenis()->nama() }}: {{ $a->number }}</p>@endforeach</div></div>
        @elseif ($kas)<p>{{ $d->masuk() ? 'Diterima dari' : 'Dibayar kepada' }}: {{ $d->party ?: '-' }}</p><p>Rekening: {{ $d->cashAccount->name }}</p>
        @elseif ($jenis === Jenis::Reimburse)<p>Yang menalangi: {{ $d->party }}</p>
        @elseif ($jenis === Jenis::PindahGudang)<p>Dari: {{ $d->fromWarehouse->name }}</p><p>Ke: {{ $d->toWarehouse->name }}</p>
        @elseif ($jenis->berstok())<p>Gudang: {{ $d->warehouse->name }}</p>
        @elseif ($jenis === Jenis::Aset)<p>Aset: {{ $d->name }}</p><p>Diperoleh: {{ tanggal($d->acquired_on) }}</p><p>Akun: {{ $d->assetAccount->label() }}</p>
        @elseif ($jenis === Jenis::Pelepasan)<p>Aset: {{ $d->asset->label() }}</p>
        @elseif ($jenis === Jenis::Transfer)<p>Dari: {{ $d->from->name }}</p><p>Ke: {{ $d->to->name }}</p>@endif
        @if ($d->memo)<p>Keterangan: {{ $d->memo }}</p>@endif
    </div>
    @if ($trade)<x-trade-lines :$jenis :$document plain />@else<x-document-lines :$jenis :$document plain />@endif
    @if ($kas || $jenis === Jenis::Transfer || $jenis === Jenis::Reimburse || in_array($stage, ['faktur', 'bayar', 'kembali'], true))<p style="margin-top: 12px">Terbilang: {{ terbilang($d->nilai()) }}</p>@endif
    @if ($jenis === Jenis::FakturJual && ($banks = \App\Models\Account::cash()->where('is_active', true)->whereNotNull('bank_number')->get())->isNotEmpty())
        <p style="margin-top: 12px">Pembayaran ke: @foreach ($banks as $b){{ $b->bank_name }} {{ $b->bank_number }} a.n. {{ $b->bank_holder }}@if (! $loop->last); @endif @endforeach</p>
    @endif
    <div class="sign"><div>Dibuat<span>{{ $d->creator->name }}</span></div><div>Disetujui<span>&nbsp;</span></div><div>{{ $kas && ! $d->masuk() ? 'Diterima' : 'Diketahui' }}<span>&nbsp;</span></div></div>
</x-print>
