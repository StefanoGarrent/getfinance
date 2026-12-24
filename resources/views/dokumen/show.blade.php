@php
    use App\Models\Jenis;
    $slug = $jenis->slug(); $manage = auth()->user()->can($jenis->akses()[1]); $d = $document;
    $post = auth()->user()->can($jenis->akses()[2]); $hpp = auth()->user()->can('lihat-hpp'); $stock = $jenis->berstok();
    $info = ['Tanggal' => tanggal($d->date)] + match ($jenis) {
        Jenis::Kas => [$d->masuk() ? 'Masuk ke' : 'Dibayar dari' => $d->cashAccount->label(), $d->masuk() ? 'Diterima dari' : 'Dibayar kepada' => $d->party ?: '-'],
        Jenis::Transfer => ['Dari' => $d->from->label(), 'Ke' => $d->to->label()] + ($d->fee ? ['Akun biaya' => $d->feeAccount->label()] : []),
        Jenis::PindahGudang => ['Dari' => $d->fromWarehouse->name, 'Ke' => $d->toWarehouse->name],
        Jenis::Penyesuaian => ['Gudang' => $d->warehouse->name] + ($hpp ? ['Akun lawan' => $d->account->label()] : []),
        Jenis::StokAwal, Jenis::Opname => ['Gudang' => $d->warehouse->name],
        default => [],
    };
    $kind = $jenis === Jenis::Penyesuaian ? ($d->masuk() ? 'Penambahan stok' : 'Pengurangan stok') : ($jenis === Jenis::Kas ? ($d->masuk() ? 'Penerimaan' : 'Pembayaran') : $jenis->nama());
@endphp
<x-layout :title="$d->number ?? 'Draf '.mb_strtolower($kind)" width="max-w-5xl" :back="[$jenis->nama(), route('dokumen.index', $slug)]">
    <x-slot:badge><x-status :document="$d" /></x-slot:badge>
    <x-slot:actions>
        @if ($manage)<form method="post" action="{{ route('dokumen.copy', [$slug, $d->id]) }}">@csrf<button class="btn">Salin</button></form>@endif
        @unless ($d->isDraft())<a href="{{ route('dokumen.print', [$slug, $d->id]) }}" target="_blank" class="btn">Cetak</a>@endunless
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

    @if ($manage && ! $post && $d->isDraft())<x-notice>Draf ini menunggu diberlakukan oleh keuangan atau admin.</x-notice>@endif

    <div class="grid items-start gap-4 lg:grid-cols-3">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            <section class="card overflow-hidden">
                <div class="flex flex-wrap items-start justify-between gap-x-8 gap-y-4 p-5">
                    <dl class="grid grow gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
                        @foreach ($info as $label => $value)<div><dt class="text-muted">{{ $label }}</dt><dd class="mt-0.5 font-medium break-words">{{ $value }}</dd></div>@endforeach
                    </dl>
                    <div class="w-full border-t border-line pt-4">@if (! $stock)<p class="text-sm text-muted">Jumlah</p><p class="text-2xl font-semibold tracking-tight tabular-nums">{{ rupiah($d->nilai()) }}</p>@elseif ($hpp && ! $d->isDraft() && $jenis !== Jenis::PindahGudang)<p class="text-sm text-muted">Nilai yang bergerak</p><p class="text-2xl font-semibold tracking-tight tabular-nums">{{ rupiah($d->nilai()) }}</p>@else<p class="text-2xl font-semibold tracking-tight">{{ $d->ringkas() }}</p>@endif
                        @if ($d->memo)<p class="mt-1 text-sm">{{ $d->memo }}</p>@endif</div>
                </div>
                <div class="table-wrap border-t border-line"><x-document-lines :$jenis :$document /></div>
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
                        <button class="btn">Simpan</button>
                    </form>
                </details>
            @endif
            @if ($post && $d->isPosted())
                <details class="card p-5" @if ($errors->has('reason')) open @endif>
                    <summary class="card-title cursor-pointer text-red-700">Batalkan dokumen</summary>
                    <form method="post" action="{{ route('dokumen.void', [$slug, $d->id]) }}" class="mt-3 space-y-3">@csrf
                        <p class="text-sm text-muted">{{ $stock ? 'Stoknya dikembalikan dengan mutasi balik.' : 'Aplikasi membuat jurnal balik.' }} Dokumen asli dan alasannya tetap tersimpan.</p>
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
