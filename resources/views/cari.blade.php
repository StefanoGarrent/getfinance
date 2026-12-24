<x-layout title="Hasil pencarian">
    <div class="card table-wrap"><table class="table">
        <thead><tr><th>Tanggal</th><th>Nomor</th><th>Jenis</th><th>Keterangan</th><th>Status</th><th class="num">Jumlah</th></tr></thead>
        <tbody>
        @forelse ($documents as $d)
            <tr><td class="whitespace-nowrap">{{ $d->date->format('d/m/Y') }}</td><td class="whitespace-nowrap"><a class="link" href="{{ route('dokumen.show', [$d::jenis()->slug(), $d->id]) }}">{{ $d->number ?? 'Draf' }}</a></td><td>{{ $d::jenis()->nama() }}</td>
                <td>{{ $d->memo ?: '-' }}</td><td><x-status :document="$d" /></td><td class="num">{{ rupiah($d->nilai()) }}</td></tr>
        @empty<tr><td colspan="6" class="text-stone-500">{{ $query === '' ? 'Ketik nomor, pihak, atau keterangan.' : 'Tidak ada yang cocok.' }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
</x-layout>
