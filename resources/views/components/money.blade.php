@props(['name', 'label', 'value' => null, 'hint' => null, 'required' => false])
<x-field :$name :$label :$hint :$required {{ $attributes }}>
    <div class="relative" x-data="money(@js((string) old($name, $value ?: '')))">
        <span class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm text-stone-500">Rp</span>
        <input id="{{ $name }}" type="text" inputmode="numeric" autocomplete="off" class="input pl-9 text-right tabular-nums" x-ref="view" @input="type($event)" @required($required)>
        <input type="hidden" name="{{ $name }}" :value="raw">
    </div>
</x-field>
