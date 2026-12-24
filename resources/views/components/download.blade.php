@props(['route', 'params' => []])
<div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
    <button type="button" class="btn" @click="open = !open" :aria-expanded="open">Unduh<x-icon name="chevron" class="size-3.5 rotate-90 text-muted" /></button>
    <div x-show="open" x-cloak class="absolute left-0 z-20 mt-1.5 w-40 rounded-xl border border-line bg-white p-1.5 text-sm shadow-lg sm:right-0 sm:left-auto">
        <a href="{{ route($route, ['format' => 'xlsx'] + $params) }}" class="block rounded-lg px-2.5 py-2 hover:bg-cream" @click="open = false">Excel (.xlsx)</a>
        <a href="{{ route($route, \Illuminate\Support\Arr::except($params, 'format')) }}" class="block rounded-lg px-2.5 py-2 hover:bg-cream" @click="open = false">CSV</a>
    </div>
</div>
