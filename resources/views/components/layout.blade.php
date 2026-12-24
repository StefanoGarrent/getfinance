@props(['title', 'width' => 'max-w-6xl', 'back' => null])
@php
    $user = auth()->user();
    $doc = fn (string $slug) => [route('dokumen.index', $slug), request()->routeIs('dokumen.*') && request()->route('jenis') === $slug];
    $page = fn (string $route, string $pattern) => [route($route), request()->routeIs($pattern)];
    $menu = ['' => ['Dashboard' => $page('dashboard', 'dashboard')]];
    if ($user->can('lihat-pembukuan')) {
        $menu['Kas dan bank'] = ['Kas masuk dan keluar' => $doc('kas'), 'Transfer antar rekening' => $doc('transfer')];
        $menu['Buku besar'] = ['Jurnal umum' => $doc('jurnal-umum'), 'Daftar akun' => $page('akun.index', 'akun.*'), 'Saldo awal' => $doc('saldo-awal'), 'Tutup periode' => $page('periode', 'periode')];
    }
    if ($user->can('lihat-stok')) {
        $stock = ['Barang' => $page('barang.index', 'barang.*')];
        foreach ([\App\Models\Jenis::PindahGudang, \App\Models\Jenis::Penyesuaian, \App\Models\Jenis::Opname, \App\Models\Jenis::StokAwal] as $j) {
            $stock += $user->can($j->akses()[0]) ? [$j->nama() => $doc($j->slug())] : [];
        }
        $stock['Gudang'] = $page('gudang.index', 'gudang.*');
        $stock += $user->can('kelola-pembukuan') ? ['Kategori barang' => $page('kategori.index', 'kategori.*')] : [];
        $menu = array_slice($menu, 0, 1) + ['Persediaan' => $stock] + $menu;
        $menu['Laporan'] = ['Laporan' => $page('laporan.index', 'laporan*')];
    }
    if ($user->can('kelola-pengguna')) {
        $menu['Pengaturan'] = ['Perusahaan' => $page('perusahaan', 'perusahaan'), 'Pengguna' => $page('users.index', 'users.*'), 'Log aktivitas' => $page('log', 'log')];
    }
    $icons = ['Dashboard' => 'dashboard', 'Kas masuk dan keluar' => 'cash', 'Transfer antar rekening' => 'transfer', 'Jurnal umum' => 'journal', 'Daftar akun' => 'accounts', 'Saldo awal' => 'opening', 'Tutup periode' => 'lock', 'Laporan' => 'report', 'Barang' => 'box', 'Gudang' => 'warehouse', 'Kategori barang' => 'tag', 'Pindah gudang' => 'truck', 'Penyesuaian stok' => 'adjust', 'Stok opname' => 'count', 'Stok awal' => 'opening', 'Perusahaan' => 'company', 'Pengguna' => 'users', 'Log aktivitas' => 'log'];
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
<div x-show="open" x-cloak class="fixed inset-0 z-30 bg-black/30 lg:hidden" @click="open = false"></div>
<aside id="menu" class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col border-r border-line bg-sand transition-[translate,visibility] duration-150 max-lg:invisible lg:translate-x-0" :class="open && 'max-lg:!visible translate-x-0!'">
    <a href="{{ route('dashboard') }}" class="px-5 pt-5 pb-4"><img src="/logo.svg" alt="Get Finance" class="h-7"></a>
    <nav class="thin-scroll grow overflow-y-auto px-3 pb-4" aria-label="Menu utama">
        @foreach ($menu as $group => $items)
            @php $here = collect($items)->contains(fn ($i) => $i[1]); @endphp
            <div @if ($group) x-data="menuGroup(@js($group), @js($here))" @endif>
            @if ($group)<button type="button" class="mt-4 mb-1 flex w-full cursor-pointer items-center justify-between rounded-lg px-2.5 py-1 text-xs font-medium text-muted hover:text-black" @click="toggle()" :aria-expanded="show">{{ $group }}<x-icon name="chevron" class="size-3.5 transition-transform" ::class="show && 'rotate-90'" /></button>@endif
            <div @if ($group) x-show="show" @endif>
            @foreach ($items as $label => [$url, $active])
                <a href="{{ $url }}" @if ($active) aria-current="page" @endif
                   class="flex items-center gap-2.5 rounded-lg px-2.5 py-2 text-sm lg:py-1.5 {{ $active ? 'bg-white font-medium text-rose-700 shadow-xs' : 'hover:bg-white/50' }}"><x-icon :name="$icons[$label]" class="size-4.5 {{ $active ? '' : 'text-muted' }}" />{{ $label }}</a>
            @endforeach
            </div>
            </div>
        @endforeach
    </nav>
    <div class="flex items-center gap-2.5 border-t border-line px-3 py-3 text-sm">
        <a href="{{ route('profile') }}" class="flex min-w-0 grow items-center gap-2.5 rounded-lg px-2 py-1 hover:bg-white/50">
            <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-rose-700 text-xs font-semibold text-white" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
            <span class="min-w-0"><span class="block truncate font-medium">{{ $user->name }}</span><span class="block truncate text-xs text-muted">{{ $user->roleNames() }}</span></span>
        </a>
        <form method="post" action="{{ route('logout') }}">@csrf<button class="btn-icon hover:bg-white/50" aria-label="Keluar" title="Keluar"><x-icon name="logout" /></button></form>
    </div>
</aside>
<div class="lg:pl-64">
    <header class="sticky top-0 z-20 flex h-14 items-center gap-2 border-b border-line bg-cream px-4 lg:px-8">
        <button type="button" class="btn-icon -ml-2 lg:hidden" @click="open = true" :aria-expanded="open" aria-controls="menu" aria-label="Buka menu"><x-icon name="menu" class="size-5" /></button>
        @can('lihat-stok')
            <form action="{{ route('cari') }}" class="relative min-w-0 grow sm:max-w-md">
                <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted" />
                <input name="q" type="search" class="input pl-9" value="{{ request()->routeIs('cari') && is_string(request('q')) ? request('q') : '' }}" placeholder="Cari dokumen" aria-label="Cari nomor, pihak, atau keterangan">
            </form>
            @can('kelola-barang')
                <div class="relative ml-auto" x-data="{ create: false }" @click.outside="create = false" @keydown.escape="create = false">
                    <button type="button" class="btn" @click="create = !create" :aria-expanded="create"><x-icon name="plus" class="size-4" />Buat baru</button>
                    <div x-show="create" x-cloak class="absolute right-0 z-20 mt-1.5 w-60 rounded-xl border border-line bg-white p-1.5 text-sm shadow-lg">
                        @php
                            $create = $user->can('kelola-pembukuan') ? ['Penerimaan uang' => ['cash', ['kas', 'arah' => 'in']], 'Pembayaran uang' => ['cash', ['kas', 'arah' => 'out']], 'Transfer antar rekening' => ['transfer', ['transfer']], 'Jurnal umum' => ['journal', ['jurnal-umum']]] : [];
                            $create += ['Pindah gudang' => ['truck', ['pindah-gudang']], 'Penambahan stok' => ['adjust', ['penyesuaian-stok', 'arah' => 'in']], 'Pengurangan stok' => ['adjust', ['penyesuaian-stok', 'arah' => 'out']], 'Stok opname' => ['count', ['stok-opname']]];
                        @endphp
                        @foreach ($create as $label => [$icon, $to])
                            <a href="{{ route('dokumen.create', $to) }}" class="flex items-center gap-2.5 rounded-lg px-2.5 py-2 hover:bg-cream"><x-icon :name="$icon" class="size-4.5 text-muted" />{{ $label }}</a>
                        @endforeach
                    </div>
                </div>
            @endcan
        @endcan
    </header>
    <main class="px-4 py-6 lg:px-8">
        <div class="mx-auto max-w-6xl"><div class="{{ $width }}">
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0">
                    @isset($back)<a href="{{ $back[1] }}" class="mb-0.5 inline-block text-sm text-muted hover:text-black hover:underline">{{ $back[0] }}</a>@endisset
                    <div class="flex flex-wrap items-center gap-2.5"><h1 class="text-2xl font-semibold tracking-tight">{{ $title }}</h1>{{ $badge ?? '' }}</div>
                </div>
                @isset($actions)<div class="flex flex-wrap gap-2">{{ $actions }}</div>@endisset
            </div>
            @foreach (['success', 'warning', 'error'] as $tone)
                @if (session($tone))<x-notice :$tone :role="$tone === 'error' ? 'alert' : 'status'">{{ session($tone) }}</x-notice>@endif
            @endforeach
            {{ $slot }}
        </div></div>
    </main>
</div>
</body>
</html>
