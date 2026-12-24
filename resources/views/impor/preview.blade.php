@php [$name, , $columns] = $kind; $problems = $result['galat']; $rows = $result['baris']; $wrong = count(array_unique(array_filter(array_column($problems, 'nomor')))); @endphp
<x-layout :title="'Periksa impor '.mb_strtolower($name)" :back="['Impor dari Excel', route('impor.index')]">
    <x-slot:actions>
        <form method="post" action="{{ route('impor.cancel') }}">@csrf @method('DELETE')<button class="btn">Ganti berkas</button></form>
        @if ($problems === [] && $rows !== [])<form method="post" action="{{ route('impor.store') }}">@csrf<button class="btn btn-primary">Simpan {{ count($rows) }} baris</button></form>@endif
    </x-slot:actions>
    <p class="mb-4 text-sm text-muted">{{ $import['nama'] }}</p>
    @if ($problems !== [])
        <x-notice tone="error" role="alert">{{ $wrong ? $wrong.' baris perlu dibetulkan.' : 'Berkas ini belum bisa diimpor.' }} Belum ada yang disimpan. Betulkan di Excel, lalu unggah lagi.</x-notice>
        <section class="card overflow-hidden"><div class="table-wrap"><table class="table">
            <thead><tr><th class="w-24">Baris</th><th>Yang perlu dibetulkan</th></tr></thead>
            <tbody>@foreach (array_slice($problems, 0, 200) as $e)<tr><td class="tabular-nums">{{ $e['nomor'] ?? '-' }}</td><td>{{ $e['pesan'] }}</td></tr>@endforeach</tbody>
        </table></div>
        @if (count($problems) > 200)<p class="border-t border-line px-5 py-3 text-sm text-muted">Dan {{ count($problems) - 200 }} lagi.</p>@endif</section>
    @elseif ($rows === [])
        <x-notice>Tidak ada baris yang diisi.</x-notice>
    @else
        <x-notice tone="success">Semua baris benar: {{ $result['baru'] }} baru{{ $result['ubah'] ? ', '.$result['ubah'].' diperbarui' : '' }}. Tekan Simpan untuk memasukkannya.</x-notice>
        <section class="card overflow-hidden"><div class="table-wrap"><table class="table table-hover">
            <thead><tr><th>Baris</th><th>Status</th>@foreach ($columns as [$label, , $type])<th class="{{ in_array($type, ['uang', 'angka'], true) ? 'num' : '' }}">{{ $label }}</th>@endforeach</tr></thead>
            <tbody>@foreach (array_slice($rows, 0, 100) as $r)<tr><td class="text-muted tabular-nums">{{ $r['nomor'] }}</td><td>{{ $r['status'] }}</td>
                @foreach ($columns as $key => [, , $type])<td class="{{ in_array($type, ['uang', 'angka'], true) ? 'num' : '' }}">{{ $r['isi'][$key] === null ? '' : match ($type) { 'uang', 'angka' => jumlah($r['isi'][$key]), 'tanggal' => \Carbon\Carbon::parse($r['isi'][$key])->format('d/m/Y'), default => $r['isi'][$key] } }}</td>@endforeach</tr>@endforeach</tbody>
        </table></div>
        @if (count($rows) > 100)<p class="border-t border-line px-5 py-3 text-sm text-muted">Menampilkan 100 dari {{ count($rows) }} baris.</p>@endif</section>
    @endif
</x-layout>
