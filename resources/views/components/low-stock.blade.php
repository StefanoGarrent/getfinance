@props(['low'])
<section class="card overflow-hidden"><h2 class="border-b border-line px-5 py-3.5 font-semibold">Stok menipis</h2>
    <div class="divide-y divide-stone-100">
        @foreach ($low as $i)
            <a href="{{ route('barang.show', $i->id) }}" class="flex justify-between gap-3 px-5 py-3 text-sm hover:bg-cream"><span class="min-w-0"><span class="block truncate font-medium">{{ $i->name }}</span><span class="text-xs text-muted">Minimum {{ jumlah($i->min_stock) }} {{ $i->unit }}</span></span><span class="whitespace-nowrap text-red-700 tabular-nums">{{ jumlah($i->qty) }} {{ $i->unit }}</span></a>
        @endforeach
    </div>
    <a href="{{ route('barang.index', ['stok' => 'menipis']) }}" class="link block border-t border-line px-5 py-3 text-sm">Lihat semua</a>
</section>
