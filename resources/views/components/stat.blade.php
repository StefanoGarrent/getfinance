@props(['label', 'value', 'note' => null, 'tone' => null])
<div class="card px-4 py-3.5">
    <p class="text-sm text-stone-500">{{ $label }}</p>
    <p class="mt-1 text-base font-semibold break-words tabular-nums sm:text-xl {{ ['bad' => 'text-red-700', 'good' => 'text-green-700'][$tone] ?? '' }}">{{ $value }}</p>
    @if ($note)<p class="mt-0.5 text-xs text-stone-500">{{ $note }}</p>@endif
</div>
