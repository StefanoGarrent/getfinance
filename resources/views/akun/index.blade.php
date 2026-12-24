@php
    $manage = auth()->user()->can('kelola-pembukuan');
    $rows = function ($items, $parent = null, $level = 0) use (&$rows) {
        return $items->where('parent_id', $parent)->flatMap(fn ($a) => [[$a, $level], ...$rows($items, $a->id, $level + 1)]);
    };
@endphp
<x-layout title="Daftar akun" width="max-w-4xl">
    @if ($manage)
        <x-slot:actions><a href="{{ route('akun.create') }}" class="btn btn-primary">Tambah akun</a></x-slot:actions>
    @endif
    <div class="card overflow-hidden" x-data="{ q: '', hit(text) { return text.includes(this.q.trim().toLowerCase()) } }">
        <div class="border-b border-line p-3"><input type="search" class="input sm:w-72" placeholder="Cari kode atau nama akun" aria-label="Cari akun" x-model="q"></div>
        <div class="table-wrap"><table class="table table-hover">
            @foreach (\App\Models\Account::GROUPS as $key => [$name])
                @continue(! $groups->has($key))
                <tbody class="border-b border-line last:border-0">
                <tr x-show="!q"><th colspan="3" scope="rowgroup" class="!text-sm !font-semibold !text-black">{{ $name }}</th></tr>
                @foreach ($rows($groups[$key]) as [$a, $level])
                    <tr x-show="hit(@js(mb_strtolower($a->label())))">
                        <td class="w-20 text-muted tabular-nums">{{ $a->code }}</td>
                        <td class="{{ $a->is_postable ? '' : 'font-medium' }}" style="padding-left: {{ 1 + $level * 1.25 }}rem">
                            @if ($a->is_postable)<a class="hover:text-rose-700 hover:underline" href="{{ route('laporan', ['buku-besar', 'account_id' => $a->id]) }}">{{ $a->name }}</a>@else{{ $a->name }}@endif
                            @if ($a->control)<span class="ml-1.5 text-xs text-muted">diisi otomatis</span>@endif
                            @unless ($a->is_active)<span class="badge ml-1.5 bg-stone-200/70 text-stone-700">Nonaktif</span>@endunless
                            @if ($a->bank_number)<span class="block text-xs text-muted">{{ $a->bank_name }} {{ $a->bank_number }} {{ $a->bank_holder }}</span>@endif
                        </td>
                        <td class="w-16 text-right">@if ($manage)<a class="link" href="{{ route('akun.edit', $a->id) }}">Edit</a>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            @endforeach
        </table></div>
    </div>
</x-layout>
