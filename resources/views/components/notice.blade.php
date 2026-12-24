@props(['tone' => 'warning', 'role' => 'status'])
@php [$box, $icon] = ['success' => ['border-green-200 bg-green-50 text-green-900', 'check'], 'warning' => ['border-amber-200 bg-amber-50 text-amber-900', 'warning'], 'error' => ['border-red-200 bg-red-50 text-red-800', 'warning']][$tone]; @endphp
<div role="{{ $role }}" {{ $attributes->class("mb-5 flex gap-2.5 rounded-lg border px-3.5 py-2.5 text-sm $box") }}><x-icon :name="$icon" class="mt-px size-4.5" /><div class="min-w-0">{{ $slot }}</div></div>
