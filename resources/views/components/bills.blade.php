@props(['bill'])
@php $jual = $bill['side']->jual(); $slug = $jual ? 'faktur-jual' : 'faktur-beli'; @endphp
<section class="card overflow-hidden">
    <div class="border-b border-line px-5 py-4"><h2 class="text-sm text-muted">{{ $jual ? 'Piutang pelanggan' : 'Utang ke pemasok' }}</h2>
        <p class="mt-1 text-xl font-semibold tracking-tight tabular-nums">{{ rupiah($bill['total']) }}</p>
        @if ($bill['late'])<a href="{{ route('dokumen.index', [$slug, 'bayar' => 'lewat']) }}" class="mt-0.5 inline-block text-sm text-red-700 hover:underline">{{ rupiah($bill['late']) }} lewat jatuh tempo</a>@endif</div>
    <div class="divide-y divide-stone-100">
        @forelse ($bill['next'] as $f)
            <a href="{{ route('dokumen.show', [$slug, $f->id]) }}" class="flex justify-between gap-3 px-5 py-2.5 text-sm hover:bg-cream"><span class="min-w-0"><span class="block truncate font-medium">{{ $f->name }}</span><span class="text-xs {{ $f->due_date < today()->toDateString() ? 'text-red-700' : 'text-muted' }}">Tempo {{ \Carbon\Carbon::parse($f->due_date)->format('d/m/Y') }}</span></span><span class="whitespace-nowrap tabular-nums">{{ rupiah((int) $f->sisa) }}</span></a>
        @empty<p class="px-5 py-3 text-sm text-muted">Tidak ada tagihan.</p>@endforelse
    </div>
</section>
