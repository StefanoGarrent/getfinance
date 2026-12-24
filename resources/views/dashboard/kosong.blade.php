<x-layout title="Dashboard">
    <div class="card p-5"><p>Selamat datang, {{ auth()->user()->name }}.</p><p class="mt-1 text-sm text-stone-600">Menu untuk peran {{ auth()->user()->roleNames() ?: 'Anda' }} belum tersedia.</p></div>
</x-layout>
