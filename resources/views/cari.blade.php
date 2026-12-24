<x-layout title="Hasil pencarian">
    <div class="card overflow-hidden">
    @if ($documents->isNotEmpty())<x-document-cards :$documents />@endif
    <div class="table-wrap {{ $documents->isNotEmpty() ? 'max-sm:hidden' : '' }}"><table class="table table-hover">
        <thead><tr><th>Tanggal</th><th>Nomor</th><th>Jenis</th><th>Keterangan</th><th>Status</th><th class="num">Jumlah atau isi</th></tr></thead>
        <tbody>
        @forelse ($documents as $d)
            <tr><td class="whitespace-nowrap">{{ $d->date->format('d/m/Y') }}</td><td class="whitespace-nowrap"><a class="link" href="{{ route('dokumen.show', [$d::jenis()->slug(), $d->id]) }}">{{ $d->number ?? 'Draf' }}</a></td><td>{{ $d::jenis()->nama() }}</td>
                <td>{{ $d->memo ?: '-' }}</td><td><x-status :document="$d" /></td><td class="num">{{ $d->ringkas() }}</td></tr>
        @empty<tr><td colspan="6" class="text-muted">{{ $query === '' ? 'Ketik nomor, pihak, atau keterangan.' : 'Tidak ada yang cocok.' }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
    </div>
</x-layout>
