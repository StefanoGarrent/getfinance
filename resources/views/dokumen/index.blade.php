@php
    use App\Models\Jenis;
    $slug = $jenis->slug(); $manage = auth()->user()->can($jenis->akses()[1]); $kas = $jenis === Jenis::Kas; $transfer = $jenis === Jenis::Transfer;
    $q = fn (string $key) => is_string(request()->query($key)) ? request()->query($key) : '';
@endphp
<x-layout :title="$jenis->nama()">
    <x-slot:actions>
        <a href="{{ route('dokumen.csv', [$slug] + request()->query()) }}" class="btn">Unduh CSV</a>
        @if ($manage)
            @if ($kas)
                <a href="{{ route('dokumen.create', [$slug, 'arah' => 'in']) }}" class="btn">Catat penerimaan</a>
                <a href="{{ route('dokumen.create', [$slug, 'arah' => 'out']) }}" class="btn btn-primary">Catat pembayaran</a>
            @else
                <a href="{{ route('dokumen.create', $slug) }}" class="btn btn-primary">Buat {{ mb_strtolower($jenis->nama()) }}</a>
            @endif
        @endif
    </x-slot:actions>
    <x-filters>
        @if ($kas)
            <div class="grow sm:grow-0"><label class="label" for="arah">Jenis</label><select id="arah" name="arah" class="input"><option value="">Semua</option><option value="in" @selected($q('arah') === 'in')>Penerimaan</option><option value="out" @selected($q('arah') === 'out')>Pembayaran</option></select></div>
        @endif
        <div class="grow sm:grow-0"><label class="label" for="status">Status</label><select id="status" name="status" class="input"><option value="">Semua</option>
            @foreach (['draft' => 'Draf', 'posted' => 'Berlaku', 'void' => 'Batal'] as $key => $label)<option value="{{ $key }}" @selected($q('status') === $key)>{{ $label }}</option>@endforeach
        </select></div>
    </x-filters>
    @if ($openingEquity !== null)
        <p class="mb-4 text-sm">Sisa di Ekuitas saldo awal: <span class="font-semibold tabular-nums">{{ rupiah($openingEquity) }}</span>. Sisanya harus nol setelah semua saldo awal, termasuk piutang, utang, dan stok, sudah diisi.</p>
    @endif
    <div class="card table-wrap"><table class="table">
        <thead><tr><th>Tanggal</th><th>Nomor</th>@if ($kas)<th>Rekening</th><th>Pihak</th>@elseif ($transfer)<th>Dari</th><th>Ke</th>@endif<th>Keterangan</th><th>Status</th><th class="num">Jumlah</th></tr></thead>
        <tbody>
        @forelse ($documents as $d)
            <tr>
                <td class="whitespace-nowrap">{{ $d->date->format('d/m/Y') }}</td>
                <td class="whitespace-nowrap"><a class="link" href="{{ route('dokumen.show', [$slug, $d->id]) }}">{{ $d->number ?? 'Draf' }}</a></td>
                @if ($kas)<td>{{ $d->cashAccount->name }}</td><td>{{ $d->party ?: '-' }}</td>@elseif ($transfer)<td>{{ $d->from->name }}</td><td>{{ $d->to->name }}</td>@endif
                <td>{{ $d->memo ?: '-' }}</td><td><x-status :document="$d" /></td>
                <td class="num">{{ $kas ? ($d->masuk() ? '+ ' : '- ') : '' }}{{ rupiah($d->nilai()) }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-stone-500">{{ request()->query() ? 'Tidak ada yang cocok.' : 'Belum ada catatan.' }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="mt-4">{{ $documents->links() }}</div>
</x-layout>
