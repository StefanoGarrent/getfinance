@php
    $slug = $jenis->slug(); $stage = $jenis->tahap(); $invoice = $stage === 'faktur'; $order = $stage === 'pesanan' && $jenis !== \App\Models\Jenis::Penawaran;
    $manage = auth()->user()->can($jenis->akses()[1]); $party = $jenis->sisi()->kontak();
    $q = fn (string $key) => is_string(request()->query($key)) ? request()->query($key) : '';
    $state = fn ($d) => $invoice ? $d->keadaan($due[$d->id] ?? 0) : ($states[$d->id] ?? null);
    $direct = ! in_array($stage, ['retur', 'saldo'], true);
@endphp
<x-layout :title="$jenis->nama()">
    <x-slot:actions>
        <a href="{{ route('dokumen.csv', [$slug] + request()->query()) }}" class="btn">Unduh CSV</a>
        @if ($manage && in_array($stage, ['faktur', 'bayar'], true))<a href="{{ route('dokumen.create', [$slug, 'awal' => 1]) }}" class="btn">Saldo awal</a>@endif
        @if ($manage && $direct)<a href="{{ route('dokumen.create', $slug) }}" class="btn btn-primary">Buat baru</a>@endif
    </x-slot:actions>
    @if ($stage === 'retur')<p class="mb-4 text-sm text-muted">Retur dibuat dari halaman faktur, atau dari halaman {{ $jenis->sisi()->jual() ? 'pengiriman' : 'penerimaan' }} jika barangnya belum difakturkan.</p>@endif
    <div class="card overflow-hidden">
    <x-filters>
        @if ($invoice)<div class="grow sm:w-40 sm:grow-0"><select name="bayar" class="input" aria-label="Pembayaran"><option value="">Semua faktur</option><option value="belum" @selected($q('bayar') === 'belum')>Belum lunas</option><option value="lewat" @selected($q('bayar') === 'lewat')>Lewat tempo</option></select></div>@endif
        <div class="grow sm:w-36 sm:grow-0"><select name="status" class="input" aria-label="Status"><option value="">Semua status</option>@foreach (['draft' => 'Draf', 'posted' => 'Berlaku', 'void' => 'Batal'] as $key => $label)<option value="{{ $key }}" @selected($q('status') === $key)>{{ $label }}</option>@endforeach</select></div>
    </x-filters>
    @if ($documents->isEmpty())<p class="px-5 py-10 text-center text-sm text-muted">{{ request()->query() ? 'Tidak ada yang cocok.' : 'Belum ada catatan.' }}</p>
    @else
        <ul class="divide-y divide-stone-100 sm:hidden">
            @foreach ($documents as $d)
                <li><a href="{{ route('dokumen.show', [$slug, $d->id]) }}" class="block px-4 py-3 text-sm active:bg-cream">
                    <span class="flex justify-between gap-3"><span class="min-w-0 truncate font-medium">{{ $d->contact->name }}</span><span class="font-medium whitespace-nowrap tabular-nums {{ $d->isVoid() ? 'text-muted line-through' : '' }}">{{ $d->ringkas() }}</span></span>
                    <span class="mt-1 flex items-center justify-between gap-3 text-xs text-muted"><span>{{ $d->date->format('d/m/Y') }}@if ($d->number), {{ $d->number }}@endif</span>@if ($state($d))<x-state :state="$state($d)" />@else<x-status :document="$d" />@endif</span>
                </a></li>
            @endforeach
        </ul>
        <div class="table-wrap max-sm:hidden"><table class="table table-hover">
            <thead><tr><th>Tanggal</th><th>Nomor</th><th>{{ $party }}</th><th>Keterangan</th><th>Status</th>@if ($invoice)<th>Jatuh tempo</th>@endif<th class="num">{{ $stage === 'kirim' ? 'Isi' : 'Jumlah' }}</th>@if ($invoice)<th class="num">Sisa</th>@endif</tr></thead>
            <tbody>
            @foreach ($documents as $d)
                <tr>
                    <td class="whitespace-nowrap">{{ $d->date->format('d/m/Y') }}</td><td class="whitespace-nowrap"><a class="link" href="{{ route('dokumen.show', [$slug, $d->id]) }}">{{ $d->number ?? 'Draf' }}</a></td>
                    <td>{{ $d->contact->name }}</td><td>{{ $d->memo ?: ($d->reference ?: '-') }}</td>
                    <td class="whitespace-nowrap">@if ($state($d))<x-state :state="$state($d)" />@else<x-status :document="$d" />@endif</td>
                    @if ($invoice)<td class="whitespace-nowrap">{{ $d->due_date->format('d/m/Y') }}</td>@endif
                    <td class="num {{ $d->isVoid() ? 'text-muted line-through' : '' }}">{{ $d->ringkas() }}</td>
                    @if ($invoice)<td class="num">{{ $d->isPosted() ? angka($due[$d->id] ?? 0) : '' }}</td>@endif
                </tr>
            @endforeach
            </tbody>
        </table></div>
    @endif
    </div>
    <div class="mt-4">{{ $documents->links() }}</div>
</x-layout>
