<x-layout title="Gudang" width="max-w-4xl">
    @can('kelola-barang')
        <x-slot:actions><a href="{{ route('gudang.create') }}" class="btn btn-primary">Tambah gudang</a></x-slot:actions>
    @endcan
    <div class="card table-wrap"><table class="table table-hover">
        <thead><tr><th>Kode</th><th>Nama</th><th>Alamat</th><th class="num">Isi</th><th></th></tr></thead>
        <tbody>
        @foreach ($warehouses as $w)
            <tr><td class="text-muted">{{ $w->code }}</td><td class="font-medium">{{ $w->name }}@unless ($w->is_active)<span class="badge ml-1.5 bg-stone-200/70 text-stone-700">Nonaktif</span>@endunless</td><td>{{ $w->address ?: '-' }}</td><td class="num">{{ $counts[$w->id] ?? 0 }} barang</td>
                <td class="text-right">@can('kelola-barang')<a href="{{ route('gudang.edit', $w->id) }}" class="link">Edit</a>@endcan</td></tr>
        @endforeach
        </tbody>
    </table></div>
</x-layout>
