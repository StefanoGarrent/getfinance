@php $hpp = auth()->user()->can('lihat-hpp'); $goods = $item->isGoods(); @endphp
<x-layout :title="$item->name" width="max-w-4xl" :back="['Barang', route('barang.index')]">
    @unless ($item->is_active)
        <x-slot:badge><span class="badge bg-stone-200/70 text-stone-700">Nonaktif</span></x-slot:badge>
    @endunless
    <x-slot:actions>
        @if ($goods)<a href="{{ route('laporan', ['kartu-stok', 'item_id' => $item->id]) }}" class="btn">Kartu stok</a>@endif
        @can('kelola-barang')<a href="{{ route('barang.edit', $item->id) }}" class="btn">Edit</a>@endcan
    </x-slot:actions>
    <div class="grid items-start gap-4 lg:grid-cols-5">
        <section class="card p-5 lg:col-span-3">
            @if ($goods)
                <p class="text-sm text-muted">Stok</p>
                <p class="mt-1 text-3xl font-semibold tracking-tight tabular-nums {{ $item->isLow() ? 'text-red-700' : '' }}">{{ jumlah($item->qty) }} {{ $item->unit }}</p>
                @if ($item->isLow())<p class="mt-1 text-sm text-red-700">Sudah mencapai stok minimum, {{ jumlah($item->min_stock) }} {{ $item->unit }}.</p>@endif
            @endif
            <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-3 {{ $goods ? 'mt-4 border-t border-line pt-4' : '' }}">
                @foreach (['Kode' => $item->code, 'Kategori' => $item->category->name, 'Harga jual' => (float) $item->sell_price ? 'Rp '.jumlah($item->sell_price) : '-']
                    + ($goods ? ['Stok minimum' => (float) $item->min_stock ? jumlah($item->min_stock).' '.$item->unit : '-'] : ['Jenis' => 'Jasa'])
                    + ($goods && $hpp ? ['HPP rata-rata' => $item->averageCost() === null ? '-' : 'Rp '.jumlah($item->averageCost()), 'Nilai stok' => rupiah($item->value)] : [])
                    + ($item->units->isNotEmpty() ? ['Satuan lain' => $item->units->map(fn ($u) => '1 '.$u->name.' = '.jumlah($u->factor).' '.$item->unit)->join(', ')] : []) as $label => $value)
                    <div><dt class="text-muted">{{ $label }}</dt><dd class="mt-0.5 font-medium break-words">{{ $value }}</dd></div>
                @endforeach
            </dl>
        </section>
        @if ($goods)
            <section class="card overflow-hidden lg:col-span-2"><h2 class="border-b border-line px-5 py-3.5 font-semibold">Stok per gudang</h2>
                <ul class="divide-y divide-stone-100 text-sm">
                    @forelse ($levels as $l)<li><a class="flex justify-between gap-3 px-5 py-2.5 hover:bg-cream" href="{{ route('laporan', ['kartu-stok', 'item_id' => $item->id, 'warehouse_id' => $l->id]) }}"><span>{{ $l->name }}</span><span class="tabular-nums">{{ jumlah($l->qty) }} {{ $item->unit }}</span></a></li>
                    @empty<li class="px-5 py-4 text-muted">Belum ada stok.</li>@endforelse
                </ul>
            </section>
        @endif
    </div>
</x-layout>
