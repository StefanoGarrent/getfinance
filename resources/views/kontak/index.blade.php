@php $manage = auth()->user()->can($side->jual() ? 'kelola-pesanan-jual' : 'kelola-pesanan-beli'); $q = fn (string $key) => is_string(request()->query($key)) ? request()->query($key) : ''; @endphp
<x-layout :title="$side->kontak()">
    <x-slot:actions>
        <a href="{{ route('kontak.csv', [$slug] + request()->query()) }}" class="btn">Unduh CSV</a>
        @if ($manage)<a href="{{ route('kontak.create', $slug) }}" class="btn btn-primary">Tambah {{ mb_strtolower($side->kontak()) }}</a>@endif
    </x-slot:actions>
    <div class="card overflow-hidden">
        <form method="get" class="flex flex-wrap items-center gap-2.5 border-b border-line p-3">
            <input name="q" type="search" class="input sm:w-64" placeholder="Cari nama, kode, atau telepon" aria-label="Cari" value="{{ $q('q') }}">
            <select name="status" class="input min-w-0 flex-1 sm:w-32 sm:flex-none" aria-label="Status"><option value="">Aktif</option><option value="semua" @selected($q('status') === 'semua')>Semua</option></select>
            <button class="btn">Terapkan</button>
        </form>
        @if ($contacts->isEmpty())<p class="px-5 py-10 text-center text-sm text-muted">{{ request()->query() ? 'Tidak ada yang cocok.' : 'Belum ada '.mb_strtolower($side->kontak()).'.' }}</p>
        @else
            <ul class="divide-y divide-stone-100 sm:hidden">@foreach ($contacts as $c)<li><a href="{{ route('kontak.show', [$slug, $c->id]) }}" class="flex justify-between gap-3 px-4 py-3 text-sm active:bg-cream"><span class="min-w-0"><span class="block truncate font-medium">{{ $c->name }}</span><span class="text-xs text-muted">{{ $c->phone ?: $c->code }}</span></span><span class="whitespace-nowrap tabular-nums">{{ angka($due[$c->id] ?? 0) }}</span></a></li>@endforeach</ul>
            <div class="table-wrap max-sm:hidden"><table class="table table-hover">
                <thead><tr><th>Kode</th><th>Nama</th><th>Telepon</th><th class="num">Tempo</th><th class="num">Sisa tagihan</th></tr></thead>
                <tbody>@foreach ($contacts as $c)<tr><td class="text-muted">{{ $c->code }}</td><td><a class="link" href="{{ route('kontak.show', [$slug, $c->id]) }}">{{ $c->name }}</a>@unless ($c->is_active)<span class="badge ml-1.5 bg-stone-200/70 text-stone-700">Nonaktif</span>@endunless</td><td>{{ $c->phone ?: '-' }}</td><td class="num">{{ $c->terms ? $c->terms.' hari' : 'Tunai' }}</td><td class="num">{{ angka($due[$c->id] ?? 0) }}</td></tr>@endforeach</tbody>
            </table></div>
        @endif
    </div>
    <div class="mt-4">{{ $contacts->links() }}</div>
</x-layout>
