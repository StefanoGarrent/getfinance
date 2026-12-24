@php
    $manage = auth()->user()->can('kelola-pembukuan');
    $rows = function ($items, $parent = null, $level = 0) use (&$rows) {
        return $items->where('parent_id', $parent)->flatMap(fn ($a) => [[$a, $level], ...$rows($items, $a->id, $level + 1)]);
    };
@endphp
<x-layout title="Daftar akun">
    @if ($manage)
        <x-slot:actions><a href="{{ route('akun.create') }}" class="btn btn-primary">Tambah akun</a></x-slot:actions>
    @endif
    <div class="space-y-5">
        @foreach (\App\Models\Account::GROUPS as $key => [$name])
            @continue(! $groups->has($key))
            <section class="card">
                <h2 class="px-4 pt-3 text-sm font-semibold">{{ $name }}</h2>
                <div class="table-wrap"><table class="table">
                    <tbody>
                    @foreach ($rows($groups[$key]) as [$a, $level])
                        <tr>
                            <td class="w-24 tabular-nums">{{ $a->code }}</td>
                            <td class="{{ $a->is_postable ? '' : 'font-medium' }}" style="padding-left: {{ 1 + $level * 1.25 }}rem">
                                {{ $a->name }}
                                @if ($a->control)<span class="badge ml-1 bg-stone-100 text-stone-600">Diisi otomatis</span>@endif
                                @unless ($a->is_active)<span class="badge ml-1 bg-stone-200 text-stone-700">Nonaktif</span>@endunless
                                @if ($a->bank_number)<span class="block text-xs text-stone-500">{{ $a->bank_name }} {{ $a->bank_number }} {{ $a->bank_holder }}</span>@endif
                            </td>
                            <td class="text-right whitespace-nowrap">
                                @if ($a->is_postable)<a class="link" href="{{ route('laporan', ['buku-besar', 'account_id' => $a->id]) }}">Buku besar</a>@endif
                                @if ($manage)<a class="link ml-3" href="{{ route('akun.edit', $a->id) }}">Edit</a>@endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            </section>
        @endforeach
    </div>
</x-layout>
