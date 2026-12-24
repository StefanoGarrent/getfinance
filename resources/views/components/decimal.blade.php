@props(['name', 'label', 'value' => null, 'hint' => null, 'required' => false, 'prefix' => null])
<x-field :$name :$label :$hint :$required {{ $attributes }}>
    <div class="relative" x-data="decimal(@js((string) old($name, (float) $value ? $value : '')))">
        @if ($prefix)<span class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm text-muted">{{ $prefix }}</span>@endif
        <input id="{{ $name }}" type="text" inputmode="decimal" autocomplete="off" class="input text-right tabular-nums" x-ref="view" @input="type($event)" @required($required)>
        <input type="hidden" name="{{ $name }}" :value="raw">
    </div>
</x-field>
