<x-layout title="Tingkat harga" width="max-w-4xl">
    <x-slot:actions><a href="{{ route('harga.create') }}" class="btn btn-primary">Tambah tingkat harga</a></x-slot:actions>
    <p class="mb-4 max-w-2xl text-sm text-muted">Harga khusus untuk kelompok pelanggan, misalnya grosir. Pasang tingkatnya di data pelanggan, lalu harganya terisi sendiri saat membuat pesanan atau faktur.</p>
    <div class="card table-wrap"><table class="table table-hover">
        <thead><tr><th>Nama</th><th class="num">Harga khusus</th><th class="num">Dipakai</th><th></th></tr></thead>
        <tbody>@forelse ($levels as $l)<tr><td class="font-medium">{{ $l->name }}</td><td class="num">{{ $prices[$l->id] ?? 0 }} barang</td><td class="num">{{ $customers[$l->id] ?? 0 }} pelanggan</td><td class="text-right"><a class="link" href="{{ route('harga.edit', $l->id) }}">Edit</a></td></tr>
        @empty<tr><td colspan="4" class="!py-10 text-center text-muted">Belum ada tingkat harga. Semua pelanggan memakai harga jual biasa.</td></tr>@endforelse</tbody>
    </table></div>
</x-layout>
