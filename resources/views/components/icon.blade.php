@props(['name'])
@php
    $paths = [
        'dashboard' => '<rect x="3.5" y="3.5" width="7" height="9" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="5" rx="1.5"/><rect x="13.5" y="11.5" width="7" height="9" rx="1.5"/><rect x="3.5" y="15.5" width="7" height="5" rx="1.5"/>',
        'cash' => '<rect x="2.5" y="6" width="19" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/>',
        'transfer' => '<path d="M4 8.5h15m-4-4 4 4-4 4"/><path d="M20 15.5H5m4 4-4-4 4-4"/>',
        'journal' => '<path d="M6 3.5h11a1.5 1.5 0 0 1 1.5 1.5v14a1.5 1.5 0 0 1-1.5 1.5H6A1.5 1.5 0 0 1 4.500 19V5A1.500 1.500 0 0 1 6 3.500Z"/><path d="M8.500 8.500h6M8.500 12h6M8.500 15.500h3.500"/>',
        'accounts' => '<path d="M4 6h3M4 12h3M4 18h3M10.500 6H20M10.500 12H20M10.500 18H20"/>',
        'opening' => '<path d="M5 21V4m0 1h12.500l-2.500 4 2.500 4H5"/>',
        'lock' => '<rect x="5" y="10.500" width="14" height="10" rx="2"/><path d="M8 10.500V8a4 4 0 0 1 8 0v2.500"/>',
        'report' => '<path d="M4 20.500h16M7 17v-5M12 17V6M17 17v-8"/>',
        'company' => '<path d="M5 20.500V5a1.500 1.500 0 0 1 1.500-1.500h7A1.500 1.500 0 0 1 15 5v15.500M15 10h3a1.500 1.500 0 0 1 1.500 1.500v9M3 20.500h18M8.500 8h3M8.500 12h3M8.500 16h3"/>',
        'users' => '<circle cx="9" cy="8" r="3.500"/><path d="M2.500 20a6.500 6.500 0 0 1 13 0M16 4.900a3.500 3.500 0 0 1 0 6.200M18.500 14.500A6.500 6.500 0 0 1 21.500 20"/>',
        'log' => '<circle cx="12" cy="12" r="8.500"/><path d="M12 7v5l3.500 2"/>',
        'box' => '<path d="M12 3.500 20 7.500v9L12 20.500 4 16.500v-9l8-4Z"/><path d="m4.300 7.700 7.700 3.800 7.700-3.800M12 11.500v9"/>',
        'warehouse' => '<path d="M3.500 20.500V9L12 4l8.500 5v11.500M7.500 20.500v-8h9v8M7.500 16.500h9"/>',
        'tag' => '<path d="M4 5.500A1.500 1.500 0 0 1 5.500 4h6l8.500 8.500-7.500 7.500L4 11.500v-6Z"/><path d="M8 8h.01"/>',
        'truck' => '<path d="M2.500 6.500h11v10h-11zM13.500 10h4l3.500 3.500v3h-7.500"/><circle cx="6.500" cy="17.500" r="2"/><circle cx="17" cy="17.500" r="2"/>',
        'adjust' => '<path d="M5 7h9M18 7h1M5 17h1M10 17h9"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>',
        'count' => '<path d="M8 4.500H6A1.500 1.500 0 0 0 4.500 6v13A1.500 1.500 0 0 0 6 20.500h12a1.500 1.500 0 0 0 1.500-1.500V6A1.500 1.500 0 0 0 18 4.500h-2"/><rect x="8" y="3" width="8" height="3.500" rx="1"/><path d="m8.500 13.500 2.500 2.500 4.500-5"/>',
        'invoice' => '<path d="M6 3.500h12v17l-3-2-3 2-3-2-3 2v-17Z"/><path d="M9 8.500h6M9 12h6"/>',
        'back' => '<path d="M9 14.500 4 9.500l5-5"/><path d="M4 9.500h10.500a5 5 0 0 1 0 10H11"/>',
        'search' => '<circle cx="11" cy="11" r="6.500"/><path d="m20 20-4.300-4.300"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'x' => '<path d="m6 6 12 12M18 6 6 18"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'logout' => '<path d="M10 20.500H6A1.500 1.500 0 0 1 4.500 19V5A1.500 1.500 0 0 1 6 3.500h4M15 16.500l4.500-4.500L15 7.500M19 12H9.500"/>',
        'chevron' => '<path d="m9 6 6 6-6 6"/>',
        'file' => '<path d="M14 3.500H7A1.500 1.500 0 0 0 5.500 5v14A1.500 1.500 0 0 0 7 20.500h10a1.500 1.500 0 0 0 1.500-1.500V8L14 3.500Zm0 0V8h4.500"/>',
        'warning' => '<path d="M12 4 2.500 20h19L12 4Zm0 6v4.500M12 17.200v.100"/>',
        'check' => '<circle cx="12" cy="12" r="8.500"/><path d="m8.500 12.200 2.400 2.400 4.600-5"/>',
    ];
@endphp
<svg {{ $attributes->class('shrink-0')->merge(['class' => $attributes->has('class') ? '' : 'size-4.5']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $paths[$name] !!}</svg>
