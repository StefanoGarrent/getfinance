@props(['warehouses', 'document', 'required' => false, 'label' => 'Gudang', 'hint' => null])
@php $chosen = old('warehouse_id', $document->warehouse_id ?? ($warehouses->count() === 1 ? $warehouses->first()->id : null)); @endphp
<x-field name="warehouse_id" :$label :$required :$hint {{ $attributes->only(['x-show', 'x-cloak']) }}>
    <select id="warehouse_id" name="warehouse_id" class="input" @required($required)><option value="">Pilih gudang</option>@foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected((string) $chosen === (string) $w->id)>{{ $w->name }}</option>@endforeach</select>
</x-field>
