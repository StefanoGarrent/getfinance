@props(['action', 'method' => 'POST', 'back', 'submit' => 'Simpan'])
<form method="post" action="{{ $action }}" enctype="multipart/form-data" {{ $attributes->class('card max-w-3xl p-5 sm:p-6') }}>
    @csrf
    @if ($method !== 'POST') @method($method) @endif
    @if ($errors->any())
        <x-notice tone="error" role="alert">Belum tersimpan. Periksa isian yang ditandai.</x-notice>
    @endif
    <div class="grid gap-5 sm:grid-cols-2">{{ $slot }}</div>
    <div class="mt-6 flex gap-2 border-t border-line pt-5">
        <button class="btn btn-primary">{{ $submit }}</button>
        <a href="{{ $back }}" class="btn">Batal</a>
    </div>
</form>
