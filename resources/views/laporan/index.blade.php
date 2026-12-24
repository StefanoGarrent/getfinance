<x-layout title="Laporan" width="max-w-4xl">
    @foreach ($groups as $group => $reports)
        <h2 class="mb-2.5 text-sm font-medium text-muted {{ $loop->first ? '' : 'mt-7' }}">{{ $group }}</h2>
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach ($reports as $slug => [$name, $about])
                <a href="{{ route('laporan', $slug) }}" class="card group flex items-start justify-between gap-3 p-4 hover:border-stone-400"><span><span class="font-semibold group-hover:text-rose-700">{{ $name }}</span><span class="mt-1 block text-sm text-muted">{{ $about }}</span></span><x-icon name="chevron" class="mt-1 size-4 text-muted" /></a>
            @endforeach
        </div>
    @endforeach
</x-layout>
