@php
    use App\Models\Jenis;
    $slug = $jenis->slug(); $manage = auth()->user()->can($jenis->akses()[1]); $d = $document;
    $info = ['Tanggal' => tanggal($d->date)] + match ($jenis) {
        Jenis::Kas => [$d->masuk() ? 'Masuk ke' : 'Dibayar dari' => $d->cashAccount->label(), $d->masuk() ? 'Diterima dari' : 'Dibayar kepada' => $d->party ?: '-'],
        Jenis::Transfer => ['Dari' => $d->from->label(), 'Ke' => $d->to->label()] + ($d->fee ? ['Akun biaya' => $d->feeAccount->label()] : []),
        default => [],
    } + ['Keterangan' => $d->memo ?: '-', 'Dibuat oleh' => $d->creator->name] + ($d->poster ? ['Diberlakukan' => $d->poster->name.', '.$d->posted_at->format('d/m/Y H:i')] : []);
@endphp
<x-layout :title="$d->number ?? 'Draf '.mb_strtolower($jenis->nama())">
    <x-slot:actions>
        @if ($manage && $d->isDraft())
            <a href="{{ route('dokumen.edit', [$slug, $d->id]) }}" class="btn">Edit</a>
            <form method="post" action="{{ route('dokumen.post', [$slug, $d->id]) }}">@csrf<button class="btn btn-primary">Berlakukan</button></form>
        @endif
        @unless ($d->isDraft())<a href="{{ route('dokumen.print', [$slug, $d->id]) }}" target="_blank" class="btn">Cetak</a>@endunless
        @if ($manage)<form method="post" action="{{ route('dokumen.copy', [$slug, $d->id]) }}">@csrf<button class="btn">Salin</button></form>@endif
    </x-slot:actions>

    @if ($errors->any())
        <div role="alert" class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">@foreach (array_unique($errors->all()) as $message)<p>{{ $message }}</p>@endforeach</div>
    @endif
    @if ($d->isVoid())
        <p class="mb-5 rounded-lg border border-stone-300 bg-stone-100 px-4 py-3 text-sm">Dibatalkan oleh {{ $d->voider->name }} pada {{ $d->voided_at->format('d/m/Y H:i') }}. Alasan: {{ $d->void_reason }}. Jurnal baliknya bertanggal {{ tanggal($d->reversal_date) }}.</p>
    @endif

    <div class="card">
        <dl class="grid gap-x-6 gap-y-3 p-4 text-sm sm:grid-cols-3">
            @foreach ($info as $label => $value)<div><dt class="text-stone-500">{{ $label }}</dt><dd class="mt-0.5 break-words">{{ $value }}</dd></div>@endforeach
            <div><dt class="text-stone-500">Status</dt><dd class="mt-0.5"><x-status :document="$d" /></dd></div>
        </dl>
        <div class="table-wrap border-t border-stone-200"><x-document-lines :$jenis :$document /></div>
    </div>

    @if ($d->journals->isNotEmpty())
        <section class="card mt-5">
            <h2 class="px-4 pt-3 font-semibold">Jurnal</h2>
            @foreach ($d->journals as $j)
                <p class="px-4 pt-3 text-sm text-stone-600">{{ $j->number }}, {{ tanggal($j->date) }}</p>
                <div class="table-wrap"><table class="table">
                    <thead><tr><th>Akun</th><th class="num">Debit</th><th class="num">Kredit</th></tr></thead>
                    <tbody>@foreach ($j->lines as $l)<tr><td style="padding-left: {{ $l->credit ? 2.25 : 1 }}rem">{{ $l->account->label() }}</td><td class="num">{{ $l->debit ? angka($l->debit) : '' }}</td><td class="num">{{ $l->credit ? angka($l->credit) : '' }}</td></tr>@endforeach</tbody>
                </table></div>
            @endforeach
        </section>
    @endif

    <section class="card mt-5 p-4">
        <h2 class="font-semibold">Lampiran</h2>
        <ul class="mt-2 space-y-2 text-sm">
            @forelse ($d->attachments as $a)
                <li class="flex items-center justify-between gap-3"><a class="link min-w-0 truncate" target="_blank" href="{{ route('lampiran.show', $a->id) }}">{{ $a->name }}</a>
                    @if ($manage)<x-delete :action="route('lampiran.destroy', $a->id)" confirm="Hapus lampiran ini?" />@endif</li>
            @empty<li class="text-stone-500">Belum ada lampiran.</li>
            @endforelse
        </ul>
        @if ($manage)
            <form method="post" action="{{ route('dokumen.attach', [$slug, $d->id]) }}" enctype="multipart/form-data" class="mt-4 flex flex-wrap items-end gap-2">@csrf
                <div><label class="label" for="file">Tambah lampiran</label><input id="file" name="file" type="file" required accept=".pdf,image/jpeg,image/png,image/webp" class="input"><p class="mt-1 text-xs text-stone-500">PDF atau foto, maksimal 10 MB.</p></div>
                <button class="btn sm:mb-5">Unggah</button>
            </form>
        @endif
    </section>

    <section class="card mt-5 p-4">
        <h2 class="font-semibold">Riwayat</h2>
        <ul class="mt-2 space-y-1 text-sm">
            @foreach ($history as $h)<li><span class="text-stone-500 tabular-nums">{{ $h->created_at->format('d/m/Y H:i') }}</span> {{ $h->user_name ?? 'Sistem' }}: {{ $h->action }}</li>@endforeach
        </ul>
    </section>

    @if ($manage && ! $d->isDraft())
        <details class="card mt-5 p-4">
            <summary class="cursor-pointer font-semibold">Ubah keterangan</summary>
            <form method="post" action="{{ route('dokumen.memo', [$slug, $d->id]) }}" class="mt-3 flex max-w-xl flex-wrap items-end gap-2">@csrf @method('PUT')
                <x-input name="memo" label="Keterangan" :value="$d->memo" maxlength="500" />
                <button class="btn">Simpan</button>
            </form>
        </details>
    @endif
    @if ($manage && $d->isPosted())
        <details class="card mt-5 p-4" @if ($errors->has('reason')) open @endif>
            <summary class="cursor-pointer font-semibold text-red-700">Batalkan dokumen ini</summary>
            <form method="post" action="{{ route('dokumen.void', [$slug, $d->id]) }}" class="mt-3 max-w-xl space-y-3">@csrf
                <p class="text-sm text-stone-600">Aplikasi membuat jurnal balik. Dokumen asli dan alasannya tetap tersimpan.</p>
                <x-input name="reason" label="Alasan" required maxlength="500" minlength="3" />
                <button class="btn btn-danger">Batalkan dokumen</button>
            </form>
        </details>
    @elseif ($manage && $d->isDraft() && $d->attachments->isEmpty())
        <div class="mt-5"><x-delete :action="route('dokumen.destroy', [$slug, $d->id])" confirm="Hapus draf ini?" /></div>
    @endif
</x-layout>
