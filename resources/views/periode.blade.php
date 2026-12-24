<x-layout title="Tutup periode" width="max-w-3xl">
    <div class="card max-w-3xl p-5">
        @if ($next)
            <h2 class="font-semibold">Bulan berikutnya: {{ $next->translatedFormat('F Y') }}</h2>
            <p class="mt-1 text-sm text-muted">Setelah ditutup, transaksi bulan itu tidak bisa ditambah. Hanya admin yang bisa membukanya lagi.</p>
            @if ($drafts)<p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">Masih ada {{ $drafts }} draf bertanggal bulan itu. Draf belum masuk laporan.</p>@endif
            @can('kelola-pembukuan')
                <form method="post" action="{{ route('periode.store') }}" class="mt-4" onsubmit="return confirm(@js('Tutup periode '.$next->translatedFormat('F Y').'?'))">@csrf
                    <input type="hidden" name="month" value="{{ $next->format('Y-m') }}">
                    <button class="btn btn-primary">Tutup {{ $next->translatedFormat('F Y') }}</button>
                </form>
            @endcan
        @else
            <p class="text-sm text-muted">Belum ada bulan yang bisa ditutup. Sebuah bulan bisa ditutup setelah berakhir.</p>
        @endif
    </div>
    @if ($periods->isNotEmpty())
        <div class="card table-wrap mt-5 max-w-3xl"><table class="table table-hover">
            <thead><tr><th>Periode</th><th>Ditutup oleh</th><th>Waktu</th><th></th></tr></thead>
            <tbody>
            @foreach ($periods as $p)
                <tr>
                    <td class="font-medium">{{ \Carbon\CarbonImmutable::parse($p->month.'-01')->translatedFormat('F Y') }}</td><td>{{ $p->closer->name }}</td><td>{{ $p->closed_at->format('d/m/Y H:i') }}</td>
                    <td class="text-right">
                        @if ($loop->first && auth()->user()->can('buka-periode'))
                            <form method="post" action="{{ route('periode.destroy') }}" onsubmit="return confirm('Buka lagi periode ini? Laporannya bisa berubah.')">@csrf @method('DELETE')
                                <input type="hidden" name="month" value="{{ $p->month }}"><button class="btn btn-sm">Buka lagi</button></form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    @endif
</x-layout>
