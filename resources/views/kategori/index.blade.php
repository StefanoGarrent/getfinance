<x-layout title="Kategori barang">
    <x-slot:actions><a href="{{ route('kategori.create') }}" class="btn btn-primary">Tambah kategori</a></x-slot:actions>
    <div class="card table-wrap"><table class="table table-hover">
        <thead><tr><th>Nama</th><th>Akun persediaan</th><th>Akun HPP</th><th>Akun penjualan</th><th class="num">Isi</th><th></th></tr></thead>
        <tbody>
        @foreach ($categories as $c)
            <tr><td class="font-medium">{{ $c->name }}</td><td>{{ $c->inventoryAccount->label() }}</td><td>{{ $c->cogsAccount->label() }}</td><td>{{ $c->salesAccount->label() }}</td><td class="num">{{ $c->items_count }} barang</td><td class="text-right"><a href="{{ route('kategori.edit', $c->id) }}" class="link">Edit</a></td></tr>
        @endforeach
        </tbody>
    </table></div>
</x-layout>
