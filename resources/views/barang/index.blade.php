@php $hpp = auth()->user()->can('lihat-hpp'); $q = fn (string $key) => is_string(request()->query($key)) ? request()->query($key) : ''; @endphp
<x-layout title="Barang">
    <x-slot:actions>
        <a href="{{ route('barang.csv', request()->query()) }}" class="btn">Unduh CSV</a>
        @can('kelola-barang')<a href="{{ route('barang.create') }}" class="btn btn-primary">Tambah barang</a>@endcan
    </x-slot:actions>
    <div class="card overflow-hidden">
        <form method="get" class="flex flex-wrap items-center gap-2.5 border-b border-line p-3">
            <input name="q" type="search" class="input sm:w-60" placeholder="Cari kode atau nama" aria-label="Cari barang" value="{{ $q('q') }}">
            <select name="category_id" class="input min-w-0 flex-1 sm:w-44 sm:flex-none" aria-label="Kategori"><option value="">Semua kategori</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected($q('category_id') === (string) $c->id)>{{ $c->name }}</option>@endforeach</select>
            <select name="stok" class="input min-w-0 flex-1 sm:w-36 sm:flex-none" aria-label="Stok"><option value="">Semua stok</option><option value="menipis" @selected($q('stok') === 'menipis')>Menipis</option></select>
            <select name="status" class="input min-w-0 flex-1 sm:w-36 sm:flex-none" aria-label="Status"><option value="">Aktif</option><option value="semua" @selected($q('status') === 'semua')>Semua</option></select>
            <button class="btn">Terapkan</button>
            @if (request()->query())<a href="{{ url()->current() }}" class="link text-sm">Reset</a>@endif
        </form>
        @if ($items->isEmpty())
            <p class="px-5 py-10 text-center text-sm text-muted">{{ request()->query() ? 'Tidak ada yang cocok.' : 'Belum ada barang.' }}</p>
        @else
        <ul class="divide-y divide-stone-100 sm:hidden">
            @foreach ($items as $i)<li><a href="{{ route('barang.show', $i->id) }}" class="flex justify-between gap-3 px-4 py-3 text-sm active:bg-cream"><span class="min-w-0"><span class="block truncate font-medium">{{ $i->name }}</span><span class="text-xs text-muted">{{ $i->code }}, {{ $i->category->name }}</span></span><span class="whitespace-nowrap tabular-nums {{ $i->isLow() ? 'text-red-700' : '' }}">{{ $i->isGoods() ? jumlah($i->qty).' '.$i->unit : 'Jasa' }}</span></a></li>@endforeach
        </ul>
        <div class="table-wrap max-sm:hidden"><table class="table table-hover">
            <thead><tr><th>Kode</th><th>Nama</th><th>Kategori</th><th class="num">Harga jual</th><th class="num">Stok</th>@if ($hpp)<th class="num">HPP rata-rata</th><th class="num">Nilai stok</th>@endif</tr></thead>
            <tbody>
            @foreach ($items as $i)
                <tr>
                    <td class="whitespace-nowrap text-muted">{{ $i->code }}</td>
                    <td><a class="link" href="{{ route('barang.show', $i->id) }}">{{ $i->name }}</a>@unless ($i->is_active)<span class="badge ml-1.5 bg-stone-200/70 text-stone-700">Nonaktif</span>@endunless</td>
                    <td>{{ $i->category->name }}</td><td class="num">{{ (float) $i->sell_price ? jumlah($i->sell_price) : '-' }}</td>
                    <td class="num {{ $i->isLow() ? 'text-red-700' : '' }}">{{ $i->isGoods() ? jumlah($i->qty).' '.$i->unit : 'Jasa' }}</td>
                    @if ($hpp)<td class="num">{{ $i->averageCost() === null ? '-' : jumlah($i->averageCost()) }}</td><td class="num">{{ angka($i->value) }}</td>@endif
                </tr>
            @endforeach
            </tbody>
        </table></div>
        @endif
    </div>
    <div class="mt-4">{{ $items->links() }}</div>
</x-layout>
