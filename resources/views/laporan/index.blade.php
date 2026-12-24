<x-layout title="Laporan keuangan">
    <div class="card divide-y divide-stone-100">
        @foreach ($reports as $slug => [$name, $about])
            <a href="{{ route('laporan', $slug) }}" class="block px-4 py-3.5 hover:bg-stone-50"><span class="font-medium text-rose-700">{{ $name }}</span><span class="mt-0.5 block text-sm text-stone-600">{{ $about }}</span></a>
        @endforeach
    </div>
</x-layout>
