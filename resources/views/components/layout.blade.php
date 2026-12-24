@props(['title'])
@php
    $user = auth()->user();
    $doc = fn (string $slug) => [route('dokumen.index', $slug), request()->routeIs('dokumen.*') && request()->route('jenis') === $slug];
    $page = fn (string $route, string $pattern) => [route($route), request()->routeIs($pattern)];
    $menu = ['' => ['Dashboard' => $page('dashboard', 'dashboard')]];
    if ($user->can('lihat-pembukuan')) {
        $menu['Kas dan bank'] = ['Penerimaan dan pembayaran' => $doc('kas'), 'Transfer antar rekening' => $doc('transfer')];
        $menu['Buku besar'] = ['Jurnal umum' => $doc('jurnal-umum'), 'Daftar akun' => $page('akun.index', 'akun.*'), 'Saldo awal' => $doc('saldo-awal'), 'Tutup periode' => $page('periode', 'periode')];
        $menu['Laporan'] = ['Laporan keuangan' => $page('laporan.index', 'laporan*')];
    }
    if ($user->can('kelola-pengguna')) {
        $menu['Pengaturan'] = ['Perusahaan' => $page('perusahaan', 'perusahaan'), 'Pengguna' => $page('users.index', 'users.*'), 'Log aktivitas' => $page('log', 'log')];
    }
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · Get Finance</title>
    <link rel="icon" href="/ikon.svg" type="image/svg+xml">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-cream text-black" x-data="{ open: false }" @keydown.escape.window="open = false">
<header class="sticky top-0 z-20 flex h-14 items-center justify-between border-b border-stone-200 bg-cream px-4 lg:hidden">
    <a href="{{ route('dashboard') }}"><img src="/logo.svg" alt="Get Finance" class="h-7"></a>
    <button type="button" class="btn btn-sm" @click="open = !open" :aria-expanded="open" aria-controls="menu">Menu</button>
</header>
<div class="lg:flex">
    <aside id="menu" class="hidden border-b border-stone-200 bg-cream lg:sticky lg:top-0 lg:flex lg:h-screen lg:w-60 lg:shrink-0 lg:flex-col lg:border-r lg:border-b-0" :class="open && '!block'">
        <a href="{{ route('dashboard') }}" class="hidden px-5 pt-5 pb-3 lg:block"><img src="/logo.svg" alt="Get Finance" class="h-8"></a>
        <nav class="grow overflow-y-auto px-3 py-2" aria-label="Menu utama">
            @foreach ($menu as $group => $items)
                @if ($group)<p class="mt-4 mb-1 px-3 text-xs font-medium text-stone-500">{{ $group }}</p>@endif
                @foreach ($items as $label => [$url, $active])
                    <a href="{{ $url }}" @if ($active) aria-current="page" @endif
                       class="block rounded-lg px-3 py-2 text-sm lg:py-1.5 {{ $active ? 'bg-rose-50 font-medium text-rose-700' : 'hover:bg-stone-200/50' }}">{{ $label }}</a>
                @endforeach
            @endforeach
        </nav>
        <div class="flex items-center justify-between gap-2 border-t border-stone-200 px-6 py-3 text-sm">
            <a href="{{ route('profile') }}" class="min-w-0 hover:underline">
                <span class="block truncate font-medium">{{ $user->name }}</span>
                <span class="block truncate text-xs text-stone-500">{{ $user->roleNames() }}</span>
            </a>
            <form method="post" action="{{ route('logout') }}">@csrf<button class="link cursor-pointer text-sm">Keluar</button></form>
        </div>
    </aside>
    <main class="min-w-0 grow px-4 py-6 lg:px-8">
        <div class="mx-auto max-w-6xl">
            @can('lihat-pembukuan')
                <div class="mb-5 flex items-center gap-2" x-data="{ create: false }">
                    <form action="{{ route('cari') }}" class="min-w-0 grow sm:max-w-sm"><input name="q" type="search" class="input" value="{{ request()->routeIs('cari') && is_string(request('q')) ? request('q') : '' }}" placeholder="Cari nomor, pihak, atau keterangan" aria-label="Cari dokumen"></form>
                    @can('kelola-pembukuan')
                        <div class="relative ml-auto" @click.outside="create = false" @keydown.escape="create = false">
                            <button type="button" class="btn" @click="create = !create" :aria-expanded="create">Buat baru</button>
                            <div x-show="create" x-cloak class="absolute right-0 z-20 mt-1 w-56 rounded-lg border border-stone-200 bg-white py-1 text-sm shadow-lg">
                                @foreach (['Penerimaan uang' => ['kas', 'arah' => 'in'], 'Pembayaran uang' => ['kas', 'arah' => 'out'], 'Transfer antar rekening' => ['transfer'], 'Jurnal umum' => ['jurnal-umum']] as $label => $to)
                                    <a href="{{ route('dokumen.create', $to) }}" class="block px-4 py-2 hover:bg-stone-50">{{ $label }}</a>
                                @endforeach
                            </div>
                        </div>
                    @endcan
                </div>
            @endcan
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-xl font-semibold">{{ $title }}</h1>
                @isset($actions)<div class="flex flex-wrap gap-2">{{ $actions }}</div>@endisset
            </div>
            @if (session('success'))
                <p role="status" class="mb-5 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</p>
            @endif
            @if (session('warning'))
                <p role="status" class="mb-5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ session('warning') }}</p>
            @endif
            @if (session('error'))
                <p role="alert" class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</p>
            @endif
            {{ $slot }}
        </div>
    </main>
</div>
</body>
</html>
