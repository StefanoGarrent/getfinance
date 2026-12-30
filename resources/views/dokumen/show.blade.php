@php
    use App\Models\Jenis;
    $slug = $jenis->slug(); $manage = auth()->user()->can($jenis->akses()[1]); $d = $document;
    $post = auth()->user()->can($jenis->akses()[2]); $hpp = auth()->user()->can('lihat-hpp'); $stock = $jenis->berstok();
    $info = ['Tanggal' => tanggal($d->date)] + match ($jenis) {
        Jenis::Kas => [$d->masuk() ? 'Masuk ke' : 'Dibayar dari' => $d->cashAccount->label(), $d->masuk() ? 'Diterima dari' : 'Dibayar kepada' => $d->party ?: '-'],
        Jenis::Reimburse => ['Yang menalangi' => $d->party],
        Jenis::Transfer => ['Dari' => $d->from->label(), 'Ke' => $d->to->label()] + ($d->fee ? ['Akun biaya' => $d->feeAccount->label()] : []),
        Jenis::Aset => ['Tanggal diperoleh' => tanggal($d->acquired_on), 'Nama' => $d->name, 'Akun' => $d->assetAccount->label(), 'Penyusutan' => $d->life_months ? $d->life_months.' bulan sejak '.$d->starts_on->translatedFormat('F Y') : 'Tidak disusutkan']
            + ($d->location ? ['Lokasi' => $d->location] : []) + [$d->offset_account_id ? 'Dibayar dari' : 'Asal' => $d->offsetAccount?->label() ?? 'Sudah ada di buku'],
        Jenis::Pelepasan => ['Aset' => $d->asset->label(), 'Akun laba rugi' => $d->resultAccount->label()] + ($d->cashAccount ? ['Masuk ke' => $d->cashAccount->label()] : []),
        Jenis::PindahGudang => ['Dari' => $d->fromWarehouse->name, 'Ke' => $d->toWarehouse->name],
        Jenis::Penyesuaian => ['Gudang' => $d->warehouse->name] + ($hpp ? ['Akun lawan' => $d->account->label()] : []),
        Jenis::StokAwal, Jenis::Opname => ['Gudang' => $d->warehouse->name],
        default => [],
    };
    $trade = $jenis->sisi() !== null; $stage = $jenis->tahap(); $user = auth()->user();
    $quantityOnly = $stock || $stage === 'kirim' || ($stage === 'retur' && ! $d->invoice_id);
    if ($trade) {
        $info[$jenis->sisi()->kontak()] = $d->contact->name;
        $info += match ($stage) {
            'faktur' => ['Jatuh tempo' => tanggal($d->due_date)] + ($d->reference ? ['Nomor referensi' => $d->reference] : []) + ($d->warehouse ? ['Gudang' => $d->warehouse->name] : []),
            'kirim' => ['Gudang' => $d->warehouse->name] + ($d->reference ? ['Nomor referensi' => $d->reference] : []),
            'pesanan' => $d->due_date ? [$jenis === Jenis::Penawaran ? 'Berlaku sampai' : 'Perkiraan tanggal' => tanggal($d->due_date)] : [],
            'retur' => $d->warehouse ? ['Gudang' => $d->warehouse->name] : [],
            'bayar', 'kembali' => ($d->cashAccount ? ['Rekening' => $d->cashAccount->name] : ['Asal' => 'Saldo awal']) + ($d->reference ? ['Nomor bukti' => $d->reference] : []) + ($stage === 'bayar' && $d->withheld ? ['PPh dipotong' => $d->withholding->name.' '.rupiah($d->withheld), 'Bukti potong' => $d->withholding_ref ?: 'Belum diisi'] : []),
            default => [],
        };
        $side = $jenis->sisi(); $due = $stage === 'faktur' && $d->isPosted() ? \App\Services\Sisa::satuFaktur($d) : null;
        $state = match (true) { $stage === 'faktur' => $d->keadaan((int) $due), $stage === 'pesanan' => $d->keadaan(), default => null };
        $left = match ($stage) { 'pesanan' => $jenis === Jenis::Penawaran ? collect() : $d->sisaBaris(), 'kirim' => $d->isPosted() ? $d->sisaBaris()->map(fn ($s) => $s[0]) : collect(), default => collect() };
        $open = $d->isPosted() && $left->contains(fn ($n) => $n > 0) && ! $d->closed_at;
        $link = fn (string $to, string $key) => route('dokumen.create', [Jenis::dari($side, $to)->slug(), $key => $d->id]);
        $next = [];
        if ($d->isPosted()) {
            $next = match ($stage) {
                'pesanan' => $jenis === Jenis::Penawaran ? ['Buat pesanan' => ['pesanan', $link('pesanan', 'penawaran')]]
                    : ($open ? [($side->jual() ? 'Kirim barang' : 'Terima barang') => ['kirim', $link('kirim', 'pesanan')]] : []) + ($d->bisaDifakturkan() ? ['Buat faktur' => ['faktur', $link('faktur', 'pesanan')]] : []),
                'kirim' => $open ? ['Retur' => ['retur', $link('retur', 'pengiriman')], 'Buat faktur' => ['faktur', $link('faktur', 'pengiriman')]] : [],
                'faktur' => ($d->is_opening ? [] : ['Retur' => ['retur', $link('retur', 'faktur')]])
                    + ($due > 0 && \App\Services\Sisa::saldo($side, $d->contact_id)->contains(fn ($s) => $s->sisa > 0) ? ['Pakai saldo' => ['saldo', $link('saldo', 'faktur')]] : [])
                    + ($due > 0 ? [($side->jual() ? 'Terima pembayaran' : 'Bayar') => ['bayar', $link('bayar', 'faktur')]] : []),
                default => [],
            };
        }
        $next = array_filter($next, fn ($n) => $user->can(Jenis::dari($side, $n[0])->akses()[1]));
        $related = $d->asal()->concat($d->pemakai())->filter(fn ($r) => $user->can($r::jenis()->akses()[0]));
    }
    $kind = $jenis === Jenis::Penyesuaian ? ($d->masuk() ? 'Penambahan stok' : 'Pengurangan stok') : ($jenis === Jenis::Kas ? ($d->masuk() ? 'Penerimaan' : 'Pembayaran') : $jenis->nama());
@endphp
<x-layout :title="$d->number ?? 'Draf '.mb_strtolower($kind)" width="max-w-5xl" :back="$jenis === Jenis::Kas ? [$kind, route('dokumen.index', [$slug, 'arah' => $d->direction])] : [$jenis->nama(), route('dokumen.index', $slug)]">
    <x-slot:badge><x-status :document="$d" />@if ($trade && $state)<x-state :$state />@elseif ($jenis === Jenis::Reimburse)<x-state :state="$d->keadaan()" />@endif</x-slot:badge>
    <x-slot:actions>
        @if ($manage && ! ($jenis === Jenis::Kas && $d->reimbursement_id))<form method="post" action="{{ route('dokumen.copy', [$slug, $d->id]) }}">@csrf<button class="btn">Salin</button></form>@endif
        @unless ($d->isDraft())<a href="{{ route('dokumen.print', [$slug, $d->id]) }}" target="_blank" class="btn">Cetak</a>@endunless
        @if ($trade && $post && $stage === 'pesanan' && $jenis !== Jenis::Penawaran && $d->isPosted() && ($d->closed_at || $open))
            <form method="post" action="{{ route('dokumen.close', [$slug, $d->id]) }}">@csrf<button class="btn">{{ $d->closed_at ? 'Buka lagi' : 'Tutup pesanan' }}</button></form>
        @endif
        @foreach ($trade ? $next : [] as $label => [, $url])<a href="{{ $url }}" class="btn {{ $loop->last && $label !== 'Retur' ? 'btn-primary' : '' }}">{{ $label }}</a>@endforeach
        @if ($manage && $jenis === Jenis::Aset && $d->isPosted() && ! $d->disposal())<a href="{{ route('dokumen.create', ['pelepasan-aset', 'aset' => $d->id]) }}" class="btn">Jual atau lepas</a>@endif
        @if ($manage && $d->isDraft())
            <a href="{{ route('dokumen.edit', [$slug, $d->id]) }}" class="btn">Edit</a>
            @if ($post)<form method="post" action="{{ route('dokumen.post', [$slug, $d->id]) }}">@csrf<button class="btn btn-primary">Berlakukan</button></form>@endif
        @endif
    </x-slot:actions>

    @if ($errors->any())
        <x-notice tone="error" role="alert">@foreach (array_unique($errors->all()) as $message)<p>{{ $message }}</p>@endforeach</x-notice>
    @endif
    @if ($d->isVoid())
        <x-notice>Dibatalkan oleh {{ $d->voider->name }} pada {{ $d->voided_at->format('d/m/Y H:i') }}. Alasan: {{ $d->void_reason }}. {{ $stock ? 'Mutasi' : 'Jurnal' }} baliknya bertanggal {{ tanggal($d->reversal_date) }}.</x-notice>
    @endif

    @if ($jenis === Jenis::Aset && ($gone = $d->disposal()))<x-notice>Aset ini sudah dilepas pada {{ tanggal($gone->date) }}. <a class="link" href="{{ route('dokumen.show', ['pelepasan-aset', $gone->id]) }}">{{ $gone->number }}</a></x-notice>@endif
    @if ($manage && ! $post && $d->isDraft())<x-notice>Draf ini menunggu diberlakukan oleh keuangan atau admin.</x-notice>@endif

    <div class="grid items-start gap-4 lg:grid-cols-3">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            <section class="card overflow-hidden">
                <div class="flex flex-wrap items-start justify-between gap-x-8 gap-y-4 p-5">
                    <dl class="grid grow gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
                        @foreach ($info as $label => $value)<div><dt class="text-muted">{{ $label }}</dt><dd class="mt-0.5 font-medium break-words">{{ $value }}</dd></div>@endforeach
                    </dl>
                    <div class="w-full border-t border-line pt-4">@if (! $quantityOnly)<p class="text-sm text-muted">{{ $stage === 'faktur' ? 'Total' : 'Jumlah' }}</p><p class="text-2xl font-semibold tracking-tight tabular-nums">{{ rupiah($d->nilai()) }}</p>@elseif ($hpp && ! $d->isDraft() && $jenis !== Jenis::PindahGudang)<p class="text-sm text-muted">Nilai yang bergerak</p><p class="text-2xl font-semibold tracking-tight tabular-nums">{{ rupiah($d->nilai()) }}</p>@else<p class="text-2xl font-semibold tracking-tight">{{ $d->ringkas() }}</p>@endif
                        @if ($trade && $due > 0 && $due !== $d->total)<p class="mt-1 text-sm">Sisa tagihan <span class="font-semibold tabular-nums">{{ rupiah($due) }}</span></p>@endif
                        @if ($d->memo)<p class="mt-1 text-sm">{{ $d->memo }}</p>@endif</div>
                </div>
                <div class="table-wrap border-t border-line">@if ($trade)<x-trade-lines :$jenis :$document :left="$left" />@else<x-document-lines :$jenis :$document />@endif</div>
            </section>

            @foreach ($hpp ? $d->journals : [] as $j)
                <section class="card overflow-hidden">
                    <h2 class="flex flex-wrap justify-between gap-x-4 px-5 py-3 text-sm"><span class="font-semibold">{{ $j->reverses_id ? 'Jurnal balik' : 'Jurnal' }}</span><span class="text-muted">{{ $j->number }}, {{ tanggal($j->date) }}</span></h2>
                    <div class="table-wrap border-t border-line"><table class="table">
                        <thead><tr><th>Akun</th><th class="num">Debit</th><th class="num">Kredit</th></tr></thead>
                        <tbody>@foreach ($j->lines as $l)<tr><td style="padding-left: {{ $l->credit ? 2.5 : 1.25 }}rem">{{ $l->account->label() }}</td><td class="num">{{ $l->debit ? angka($l->debit) : '' }}</td><td class="num">{{ $l->credit ? angka($l->credit) : '' }}</td></tr>@endforeach</tbody>
                    </table></div>
                </section>
            @endforeach
        </div>

        <div class="min-w-0 space-y-4">
            @if ($jenis === Jenis::Reimburse && $d->isPosted())
                <section class="card p-5"><h2 class="card-title">Penggantian uang</h2>
                    @forelse ($d->payments as $p)<p class="mt-2 text-sm">Sudah diganti {{ tanggal($p->date) }} lewat <a class="link" href="{{ route('dokumen.show', ['kas', $p->id]) }}">{{ $p->number }}</a>.</p>
                    @empty
                        <p class="mt-2 text-sm">Uang {{ $d->party }} sebesar <strong class="tabular-nums">{{ rupiah($d->total) }}</strong> belum diganti.</p>
                        @if ($post)<form method="post" action="{{ route('reimburse.bayar', $d->id) }}" class="mt-3 space-y-3">@csrf
                            <x-field name="cash_account_id" label="Dibayar dari" required><select id="cash_account_id" name="cash_account_id" class="input" required>@foreach ($cashAccounts as $a)<option value="{{ $a->id }}" @selected((string) old('cash_account_id') === (string) $a->id)>{{ $a->name }}</option>@endforeach</select></x-field>
                            <x-input name="date" label="Tanggal" type="date" :value="today()->max($d->date)" required />
                            <button class="btn btn-primary w-full">Bayar {{ rupiah($d->total) }}</button></form>@endif
                    @endforelse</section>
            @elseif ($jenis === Jenis::Kas && $d->reimbursement)
                <section class="card p-5"><h2 class="card-title">Untuk reimburse</h2><p class="mt-2 text-sm"><a class="link" href="{{ route('dokumen.show', ['reimburse', $d->reimbursement_id]) }}">{{ $d->reimbursement->number }}</a></p></section>
            @endif
            @if ($trade && $related->isNotEmpty())
                <section class="card p-5"><h2 class="card-title">Dokumen terkait</h2>
                    <ul class="mt-2 space-y-1.5 text-sm">@foreach ($related as $r)<li><a class="link" href="{{ route('dokumen.show', [$r::jenis()->slug(), $r->id]) }}">{{ $r->number }}</a> <span class="text-muted">{{ $r::jenis()->nama() }}</span></li>@endforeach</ul></section>
            @endif
            <section class="card p-5">
                <h2 class="card-title">Lampiran</h2>
                <ul class="mt-2 space-y-1.5 text-sm">
                    @forelse ($d->attachments as $a)
                        <li class="flex items-center justify-between gap-2"><a class="flex min-w-0 items-center gap-2 hover:text-rose-700 hover:underline" target="_blank" href="{{ route('lampiran.show', $a->id) }}"><x-icon name="file" class="size-4 text-muted" /><span class="truncate">{{ $a->name }}</span></a>
                            @if ($manage)<x-delete :action="route('lampiran.destroy', $a->id)" confirm="Hapus lampiran ini?" />@endif</li>
                    @empty<li class="text-muted">Belum ada lampiran.</li>
                    @endforelse
                </ul>
                @if ($manage)
                    <form method="post" action="{{ route('dokumen.attach', [$slug, $d->id]) }}" enctype="multipart/form-data" class="mt-3">@csrf
                        <label class="btn btn-sm has-focus-visible:outline-2 has-focus-visible:outline-rose-700"><x-icon name="plus" class="size-3.5" />Tambah lampiran<input name="file" type="file" required accept=".pdf,image/jpeg,image/png,image/webp" class="sr-only" onchange="this.files.length && this.form.requestSubmit()"></label>
                        <p class="mt-1.5 text-xs text-muted">PDF atau foto, maksimal 10 MB.</p>
                    </form>
                @endif
            </section>
            <section class="card p-5">
                <h2 class="card-title">Riwayat</h2>
                <ol class="mt-3 space-y-3 border-l border-line pl-4 text-sm">
                    @foreach ($history as $h)<li class="relative before:absolute before:top-1.5 before:-left-[1.28rem] before:size-2 before:rounded-full before:bg-stone-400"><span class="block">{{ ucfirst($h->action) }} oleh {{ $h->user_name ?? 'sistem' }}</span><span class="text-xs text-muted tabular-nums">{{ $h->created_at->format('d/m/Y H:i') }}</span></li>@endforeach
                </ol>
            </section>
            @if ($manage && ! $d->isDraft())
                <details class="card p-5">
                    <summary class="card-title cursor-pointer">Ubah keterangan</summary>
                    <form method="post" action="{{ route('dokumen.memo', [$slug, $d->id]) }}" class="mt-3 space-y-3">@csrf @method('PUT')
                        <x-input name="memo" label="Keterangan" :value="$d->memo" maxlength="500" />
                        @if ($stage === 'bayar' && $d->withheld)<x-input name="withholding_ref" label="Nomor bukti potong" :value="$d->withholding_ref" maxlength="100" />@endif
                        <button class="btn">Simpan</button>
                    </form>
                </details>
            @endif
            @if ($post && $d->isPosted())
                <details class="card p-5" @if ($errors->has('reason')) open @endif>
                    <summary class="card-title cursor-pointer text-red-700">Batalkan dokumen</summary>
                    <form method="post" action="{{ route('dokumen.void', [$slug, $d->id]) }}" class="mt-3 space-y-3">@csrf
                        <p class="text-sm text-muted">{{ $jenis->bergerak() ? 'Stok dan jurnalnya dibalik.' : 'Aplikasi membuat jurnal balik.' }} Dokumen asli dan alasannya tetap tersimpan.</p>
                        <x-input name="reason" label="Alasan" required maxlength="500" minlength="3" />
                        <button class="btn btn-danger">Batalkan dokumen</button>
                    </form>
                </details>
            @elseif ($manage && $d->isDraft() && $d->attachments->isEmpty())
                <x-delete :action="route('dokumen.destroy', [$slug, $d->id])" confirm="Hapus draf ini?" label="Hapus draf" />
            @endif
        </div>
    </div>
</x-layout>
