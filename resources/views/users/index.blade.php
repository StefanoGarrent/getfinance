<x-layout title="Pengguna">
    <x-slot:actions><a href="{{ route('users.create') }}" class="btn btn-primary">Tambah pengguna</a></x-slot:actions>
    <div class="card table-wrap"><table class="table table-hover">
        <thead><tr><th>Nama</th><th>Username</th><th>Peran</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @foreach ($users as $u)
            <tr>
                <td class="font-medium">{{ $u->name }}</td><td>{{ $u->username }}</td><td>{{ $u->roleNames() }}</td>
                <td><span class="badge {{ $u->is_active ? 'bg-green-50 text-green-800' : 'bg-stone-200 text-stone-700' }}">{{ $u->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                <td class="text-right"><a href="{{ route('users.edit', $u->id) }}" class="link">Edit</a></td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
</x-layout>
