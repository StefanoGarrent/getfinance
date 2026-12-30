@php
    use App\Models\Jenis;
    $slug = $jenis->slug(); $manage = auth()->user()->can($jenis->akses()[1]); $kas = $jenis === Jenis::Kas; $transfer = $jenis === Jenis::Transfer; $adjust = $jenis === Jenis::Penyesuaian; $move = $jenis === Jenis::PindahGudang; $stock = $jenis->berstok();
    $q = fn (string $key) => is_string(request()->query($key)) ? request()->query($key) : '';
@endphp
@php $way = $kas && in_array($q('arah'), ['in', 'out'], true) ? $q('arah') : null; @endphp
<x-layout :title="$way ? ($way === 'in' ? 'Penerimaan' : 'Pembayaran') : $jenis->nama()">
    <x-slot:actions>
        <x-download route="dokumen.csv" :params="[$slug] + request()->query()" />
        @if ($manage)
            @if ($kas)
                @if ($way !== 'out')<a href="{{ route('dokumen.create', [$slug, 'arah' => 'in']) }}" class="btn {{ $way ? 'btn-primary' : '' }}">Catat penerimaan</a>@endif
                @if ($way !== 'in')<a href="{{ route('dokumen.create', [$slug, 'arah' => 'out']) }}" class="btn btn-primary">Catat pembayaran</a>@endif
            @elseif ($adjust)
                <a href="{{ route('dokumen.create', [$slug, 'arah' => 'in']) }}" class="btn">Tambah stok</a>
                <a href="{{ route('dokumen.create', [$slug, 'arah' => 'out']) }}" class="btn btn-primary">Kurangi stok</a>
            @else
                <a href="{{ route('dokumen.create', $slug) }}" class="btn btn-primary">Buat {{ mb_strtolower($jenis->nama()) }}</a>
            @endif
        @endif
    </x-slot:actions>
    @if ($openingEquity !== null)
        <p class="mb-4 text-sm">Sisa di Ekuitas saldo awal: <span class="font-semibold tabular-nums">{{ rupiah($openingEquity) }}</span>. Sisanya harus nol setelah semua saldo awal, termasuk piutang, utang, dan stok, sudah diisi.</p>
    @endif
    @if ($jenis === Jenis::Penyusutan && $manage)
        @php $auto = (bool) \App\Models\Setting::find('susut_otomatis')?->value; @endphp
        <form method="post" action="{{ route('susut.otomatis') }}" class="card mb-4 flex flex-wrap items-center justify-between gap-3 px-5 py-3.5 text-sm">@csrf<input type="hidden" name="nyala" value="{{ $auto ? 0 : 1 }}">
            <span>{{ $auto ? 'Penyusutan dicatat otomatis setelah bulan berakhir.' : 'Penyusutan dicatat satu per satu setiap bulan.' }}</span><button class="btn btn-sm">{{ $auto ? 'Matikan otomatis' : 'Jadikan otomatis' }}</button></form>
    @elseif ($jenis === Jenis::Aset)<p class="mb-4 text-sm text-muted">Nilai buku semua aset ada di <a class="link" href="{{ route('laporan', 'daftar-aset') }}">Daftar aset tetap</a>.</p>@endif
    @if ($way)<p class="mb-4 text-sm text-muted">Untuk uang yang tidak lewat faktur. {{ $way === 'in' ? 'Uang dari pelanggan atas faktur dicatat di' : 'Tagihan pemasok dibayar di' }} <a class="link" href="{{ route('dokumen.index', $way === 'in' ? 'terima-pembayaran' : 'pembayaran') }}">{{ $way === 'in' ? 'Penerimaan pembayaran' : 'Pembayaran ke pemasok' }}</a>.</p>
    @elseif ($jenis === Jenis::Reimburse)<p class="mb-4 text-sm text-muted">Pengeluaran kantor yang ditalangi dulu oleh seseorang, lalu uangnya diganti.</p>@endif
    <div class="card overflow-hidden">
    <x-filters>
        @if ($way)<input type="hidden" name="arah" value="{{ $way }}">@elseif ($kas || $adjust)
            <div class="grow sm:w-36 sm:grow-0"><select name="arah" class="input" aria-label="Jenis"><option value="">Semua jenis</option><option value="in" @selected($q('arah') === 'in')>{{ $kas ? 'Penerimaan' : 'Penambahan' }}</option><option value="out" @selected($q('arah') === 'out')>{{ $kas ? 'Pembayaran' : 'Pengurangan' }}</option></select></div>
        @endif
        <div class="grow sm:w-36 sm:grow-0"><select name="status" class="input" aria-label="Status"><option value="">Semua status</option>
            @foreach (['draft' => 'Draf', 'posted' => 'Berlaku', 'void' => 'Batal'] as $key => $label)<option value="{{ $key }}" @selected($q('status') === $key)>{{ $label }}</option>@endforeach
        </select></div>
        @if ($jenis === Jenis::Reimburse)<div class="grow sm:w-40 sm:grow-0"><select name="bayar" class="input" aria-label="Keadaan"><option value="">Semua</option><option value="belum" @selected($q('bayar') === 'belum')>Belum diganti</option></select></div>@endif
    </x-filters>
    @if ($documents->isNotEmpty())<x-document-cards :$documents />@endif
    <div class="table-wrap {{ $documents->isNotEmpty() ? 'max-sm:hidden' : '' }}"><table class="table table-hover">
        <thead><tr><th>Tanggal</th><th>Nomor</th>@if ($kas)<th>Rekening</th><th>Pihak</th>@elseif ($jenis === Jenis::Reimburse)<th>Yang menalangi</th>@elseif ($transfer || $move)<th>Dari</th><th>Ke</th>@elseif ($stock)<th>Gudang</th>@elseif ($jenis === Jenis::Aset || $jenis === Jenis::Pelepasan)<th>Aset</th>@endif<th>Keterangan</th><th>Status</th><th class="num">{{ $stock ? 'Isi' : 'Jumlah' }}</th></tr></thead>
        <tbody>
        @forelse ($documents as $d)
            <tr>
                <td class="whitespace-nowrap">{{ $d->date->format('d/m/Y') }}</td>
                <td class="whitespace-nowrap"><a class="link" href="{{ route('dokumen.show', [$slug, $d->id]) }}">{{ $d->number ?? 'Draf' }}</a></td>
                @if ($kas)<td>{{ $d->cashAccount->name }}</td><td>{{ $d->party ?: '-' }}</td>@elseif ($jenis === Jenis::Reimburse)<td>{{ $d->party }}</td>@elseif ($transfer)<td>{{ $d->from->name }}</td><td>{{ $d->to->name }}</td>@elseif ($move)<td>{{ $d->fromWarehouse->name }}</td><td>{{ $d->toWarehouse->name }}</td>@elseif ($stock)<td>{{ $d->warehouse->name }}</td>@elseif ($jenis === Jenis::Aset)<td>{{ $d->name }}</td>@elseif ($jenis === Jenis::Pelepasan)<td>{{ $d->asset->name }}</td>@endif
                <td>{{ $d->memo ?: '-' }}</td><td>@if ($jenis === Jenis::Reimburse && $d->isPosted())<x-state :state="$d->keadaan()" />@else<x-status :document="$d" />@endif</td>
                <td class="num {{ $kas && $d->masuk() ? 'text-green-800' : '' }} {{ $d->isVoid() ? 'text-muted line-through' : '' }}">{{ $kas || $adjust ? ($d->masuk() ? '+' : '−') : '' }} {{ $d->ringkas() }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="!py-10 text-center text-muted">{{ request()->query() ? 'Tidak ada yang cocok.' : 'Belum ada catatan.' }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
    </div>
    <div class="mt-4">{{ $documents->links() }}</div>
</x-layout>
