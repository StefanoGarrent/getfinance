@props(['search' => true])
@php $q = fn (string $key) => is_string(request()->query($key)) ? request()->query($key) : ''; @endphp
<form method="get" class="flex flex-wrap items-end gap-2.5 border-b border-line p-3">
    @if ($search)<div class="w-full sm:w-52"><label class="sr-only" for="q">Cari</label><input id="q" name="q" type="search" class="input" placeholder="Cari di daftar ini" value="{{ $q('q') }}"></div>@endif
    {{ $slot }}
    <div class="flex w-full items-center gap-2 sm:w-auto">
        <input name="from" type="date" class="input min-w-0 max-sm:px-2 sm:w-36" aria-label="Dari tanggal" value="{{ $q('from') }}">
        <span class="text-sm text-muted">s.d.</span>
        <input name="to" type="date" class="input min-w-0 max-sm:px-2 sm:w-36" aria-label="Sampai tanggal" value="{{ $q('to') }}">
    </div>
    <button class="btn">Terapkan</button>
    @if (request()->query())<a href="{{ url()->current() }}" class="link self-center text-sm">Reset</a>@endif
</form>
