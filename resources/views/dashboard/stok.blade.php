<x-layout title="Dashboard">
    <div class="grid items-start gap-4 lg:grid-cols-2">
        @foreach ($bills as $bill)<x-bills :$bill />@endforeach
        @if ($low->isNotEmpty())<x-low-stock :$low />
        @else<section class="card p-5"><h2 class="font-semibold">Stok menipis</h2><p class="mt-1 text-sm text-muted">Tidak ada barang di bawah stok minimum.</p></section>@endif
        @if (auth()->user()->canAny(['kelola-barang', 'kelola-pesanan-jual', 'kelola-pesanan-beli']))
            <section class="card overflow-hidden"><h2 class="border-b border-line px-5 py-3.5 font-semibold">Draf yang belum berlaku</h2>
                <div class="divide-y divide-stone-100">
                    @forelse ($drafts as $d)
                        <a href="{{ route('dokumen.show', [$d::jenis()->slug(), $d->id]) }}" class="flex justify-between gap-3 px-5 py-3 text-sm hover:bg-cream"><span class="min-w-0"><span class="block truncate font-medium">{{ $d->memo ?: $d::jenis()->nama() }}</span><span class="text-xs text-muted">{{ $d->date->format('d/m/Y') }}</span></span><span class="whitespace-nowrap">{{ $d->ringkas() }}</span></a>
                    @empty<p class="px-5 py-4 text-sm text-muted">Tidak ada draf.</p>@endforelse
                </div>
            </section>
        @endif
    </div>
</x-layout>
