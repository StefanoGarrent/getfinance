@php
    use App\Models\Jenis;
    $slug = $jenis->slug(); $stage = $jenis->tahap(); $party = $side->kontak(); $opening = (bool) old('is_opening', $document->is_opening);
    $title = ($document->exists ? 'Edit ' : 'Buat ').($opening ? 'saldo awal '.($stage === 'faktur' ? ($side->jual() ? 'piutang' : 'utang') : 'uang muka') : mb_strtolower($jenis->nama()));
    $fixed = $document->order_id || $document->quote_id || $document->invoice_id || $document->shipment_id;
    $pick = in_array($stage, ['bayar', 'kembali'], true) && ! $opening;
@endphp
<x-layout :$title width="max-w-6xl" :back="[$jenis->nama(), route('dokumen.index', $slug)]">
    @if ($materials->isNotEmpty() && ! $opening)
        <details class="card mb-4 overflow-hidden" @if (! $errors->any()) open @endif>
            <summary class="cursor-pointer px-5 py-3.5 font-semibold">Ambil dari {{ $stage === 'kirim' ? 'pesanan' : 'pesanan atau '.($side->jual() ? 'pengiriman' : 'penerimaan') }}</summary>
            <ul class="max-h-72 divide-y divide-stone-100 overflow-y-auto border-t border-line text-sm">
                @foreach ($materials as $m)<li><a href="{{ route('dokumen.create', [$slug, $m['kunci'] => $m['dokumen']->id]) }}" class="flex flex-wrap justify-between gap-x-4 px-5 py-2.5 hover:bg-cream"><span><span class="font-medium">{{ $m['dokumen']->contact->name }}</span> <span class="text-muted">{{ $m['dokumen']->number }}</span></span><span class="text-muted">{{ $m['dokumen']->date->format('d/m/Y') }}</span></a></li>@endforeach
            </ul>
        </details>
    @endif
    @if ($pick && ! $document->contact_id)
        <form method="get" class="card flex flex-wrap items-end gap-3 p-5"><div class="w-full sm:w-80"><label class="label" for="kontak">{{ $party }}</label><select id="kontak" name="kontak" class="input" required><option value="">Pilih {{ mb_strtolower($party) }}</option>@foreach ($contacts as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div><button class="btn btn-primary">Lanjut</button></form>
    @else
    <form method="post" action="{{ $document->exists ? route('dokumen.update', [$slug, $document->id]) : route('dokumen.store', $slug) }}" class="card">
        @csrf
        @if ($document->exists) @method('PUT') @endif
        @if ($errors->any())
            <x-notice tone="error" role="alert" class="mx-5 mt-5 mb-0">@foreach (array_unique($errors->all()) as $message)<p>{{ $message }}</p>@endforeach</x-notice>
        @endif
        @foreach (['order_id', 'quote_id', 'invoice_id', 'shipment_id'] as $key) @if ($document->$key)<input type="hidden" name="{{ $key }}" value="{{ $document->$key }}">@endif @endforeach
        @if ($opening)<input type="hidden" name="is_opening" value="1">@endif
        @include('dokumen.form-dagang.'.match (true) { $opening => 'awal', $stage === 'retur' => 'retur', $stage === 'bayar' => 'bayar', in_array($stage, ['saldo', 'kembali'], true) => 'saldo', default => 'barang' })
        <div class="flex flex-wrap gap-2 rounded-b-xl border-t border-line bg-cream px-5 py-4">
            <button class="btn">Simpan draf</button>
            @can($jenis->akses()[2])<button class="btn btn-primary order-first" name="post" value="1">Simpan dan berlakukan</button>@endcan
            <a href="{{ $document->exists ? route('dokumen.show', [$slug, $document->id]) : route('dokumen.index', $slug) }}" class="btn">Batal</a>
        </div>
    </form>
    @endif
</x-layout>
