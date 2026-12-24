@props(['search' => true])
@php $q = fn (string $key) => is_string(request()->query($key)) ? request()->query($key) : ''; @endphp
<form method="get" class="mb-4 flex flex-wrap items-end gap-3">
    @if ($search)<div class="w-full sm:w-56"><label class="label" for="q">Cari</label><input id="q" name="q" type="search" class="input" value="{{ $q('q') }}"></div>@endif
    {{ $slot }}
    <div class="grow sm:grow-0"><label class="label" for="from">Dari tanggal</label><input id="from" name="from" type="date" class="input" value="{{ $q('from') }}"></div>
    <div class="grow sm:grow-0"><label class="label" for="to">Sampai tanggal</label><input id="to" name="to" type="date" class="input" value="{{ $q('to') }}"></div>
    <button class="btn">Terapkan</button>
    @if (request()->query())<a href="{{ url()->current() }}" class="link py-2 text-sm">Reset</a>@endif
</form>
