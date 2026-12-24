@props(['documents'])
{{-- Daftar dokumen di ponsel: jumlah dan status langsung terlihat tanpa menggeser tabel. --}}
<ul class="divide-y divide-stone-100 sm:hidden">
    @foreach ($documents as $d)
        @php $cash = $d instanceof \App\Models\CashEntry || $d instanceof \App\Models\StockAdjustment; @endphp
        <li><a href="{{ route('dokumen.show', [$d::jenis()->slug(), $d->id]) }}" class="block px-4 py-3 text-sm active:bg-cream">
            <span class="flex justify-between gap-3"><span class="min-w-0 truncate font-medium">{{ ($d instanceof \App\Models\Asset ? $d->name : null) ?: $d->memo ?: ($d->party ?? null) ?: $d::jenis()->nama() }}</span>
                <span class="font-medium whitespace-nowrap tabular-nums {{ $cash && $d->masuk() ? 'text-green-800' : '' }} {{ $d->isVoid() ? 'text-muted line-through' : '' }}">{{ $cash ? ($d->masuk() ? '+' : '−') : '' }} {{ $d->ringkas() }}</span></span>
            <span class="mt-1 flex items-center justify-between gap-3 text-xs text-muted"><span>{{ $d->date->format('d/m/Y') }}@if ($d->number), {{ $d->number }}@endif</span><x-status :document="$d" /></span>
        </a></li>
    @endforeach
</ul>
