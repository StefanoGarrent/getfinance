@php
    use App\Models\Jenis;
    $manage = auth()->user()->can($side->jual() ? 'kelola-pesanan-jual' : 'kelola-pesanan-beli');
    $can = fn (string $stage) => auth()->user()->can(Jenis::dari($side, $stage)->akses()[1]);
    $new = fn (string $stage) => route('dokumen.create', [Jenis::dari($side, $stage)->slug(), 'kontak' => $contact->id]);
    $credit = $balances->sum('sisa');
@endphp
<x-layout :title="$contact->name" width="max-w-5xl" :back="[$side->kontak(), route('kontak.index', $slug)]">
    @unless ($contact->is_active)
        <x-slot:badge><span class="badge bg-stone-200/70 text-stone-700">Nonaktif</span></x-slot:badge>
    @endunless
    <x-slot:actions>
        <a href="{{ route('laporan', [$side->jual() ? 'kartu-piutang' : 'kartu-utang', 'contact_id' => $contact->id, 'from' => today()->startOfYear()->toDateString()]) }}" class="btn">{{ $side->jual() ? 'Kartu piutang' : 'Kartu utang' }}</a>
        @if ($manage)<a href="{{ route('kontak.edit', [$slug, $contact->id]) }}" class="btn">Edit</a>@endif
        @if ($can('bayar') && $contact->is_active)<a href="{{ $new('bayar') }}" class="btn btn-primary">{{ $side->jual() ? 'Terima pembayaran' : 'Bayar' }}</a>@endif
    </x-slot:actions>
    <div class="grid items-start gap-4 lg:grid-cols-3">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            <section class="card overflow-hidden">
                <div class="px-5 py-4"><h2 class="text-sm text-muted">Tagihan belum lunas</h2><p class="mt-1 text-2xl font-semibold tracking-tight tabular-nums">{{ rupiah($invoices->sum('sisa')) }}</p></div>
                @if ($invoices->isNotEmpty())
                    <div class="table-wrap border-t border-line"><table class="table table-hover"><thead><tr><th>Faktur</th><th>Jatuh tempo</th><th class="num">Nilai</th><th class="num">Sisa</th></tr></thead>
                        <tbody>@foreach ($invoices as $f)<tr><td><a class="link" href="{{ route('dokumen.show', [Jenis::dari($side, 'faktur')->slug(), $f->id]) }}">{{ $f->number }}</a>@if ($f->reference)<span class="block text-xs text-muted">{{ $f->reference }}</span>@endif</td><td class="{{ $f->due_date < today()->toDateString() ? 'text-red-700' : '' }}">{{ \Carbon\Carbon::parse($f->due_date)->format('d/m/Y') }}</td><td class="num">{{ angka((int) $f->total) }}</td><td class="num">{{ angka((int) $f->sisa) }}</td></tr>@endforeach</tbody></table></div>
                @endif
            </section>
            @if ($credit)
                <section class="card overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4"><div><h2 class="text-sm text-muted">Uang muka dan saldo kredit</h2><p class="mt-1 text-xl font-semibold tracking-tight tabular-nums">{{ rupiah($credit) }}</p></div>
                        @if ($can('kembali'))<a href="{{ $new('kembali') }}" class="btn">Kembalikan uang</a>@endif</div>
                    <ul class="divide-y divide-stone-100 border-t border-line text-sm">@foreach ($balances as $b)<li class="flex justify-between gap-3 px-5 py-2.5"><a class="link" href="{{ route('dokumen.show', [Jenis::dari($side, $b->jenis === 'payment' ? 'bayar' : 'retur')->slug(), $b->id]) }}">{{ $b->number }}</a><span class="tabular-nums">{{ rupiah($b->sisa) }}</span></li>@endforeach</ul>
                    <p class="border-t border-line px-5 py-2.5 text-xs text-muted">Pakai saldo ini dari halaman faktur yang ingin dilunasi.</p>
                </section>
            @endif
        </div>
        <section class="card p-5"><dl class="space-y-3 text-sm">
            @foreach (['Kode' => $contact->code, 'Nama orang' => $contact->person, 'Telepon' => $contact->phone, 'Email' => $contact->email, 'Alamat' => $contact->address, 'NPWP' => $contact->npwp, 'Tempo pembayaran' => $contact->terms ? $contact->terms.' hari' : 'Tunai', 'Tingkat harga' => $side->jual() ? $contact->priceLevel?->name : null] as $label => $value)
                @if (filled($value))<div><dt class="text-muted">{{ $label }}</dt><dd class="mt-0.5 font-medium break-words whitespace-pre-line">{{ $value }}</dd></div>@endif
            @endforeach
        </dl></section>
    </div>
</x-layout>
