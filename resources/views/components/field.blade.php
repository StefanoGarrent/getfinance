@props(['name', 'label', 'hint' => null, 'required' => false])
<div {{ $attributes }}>
    <label class="label" for="{{ $name }}">{{ $label }}@unless ($required)<span class="font-normal text-stone-500"> (opsional)</span>@endunless</label>
    {{ $slot }}
    @if ($hint)<p class="mt-1 text-xs text-stone-500">{{ $hint }}</p>@endif
    @error($name)<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
</div>
