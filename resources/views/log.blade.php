@php $show = fn ($v) => is_array($v) ? implode(', ', array_map(fn ($x) => is_scalar($x) ? $x : json_encode($x), $v)) : (is_bool($v) ? ($v ? 'ya' : 'tidak') : ($v ?? 'kosong')); @endphp
<x-layout title="Log aktivitas">
    <x-filters />
    <div class="card table-wrap"><table class="table">
        <thead><tr><th>Waktu</th><th>Pengguna</th><th>Kejadian</th><th>Rincian</th></tr></thead>
        <tbody>
        @forelse ($logs as $log)
            @php $new = $log->changes['baru'] ?? []; $old = $log->changes['lama'] ?? []; @endphp
            <tr>
                <td class="whitespace-nowrap">{{ $log->created_at->format('d/m/Y H:i') }}</td>
                <td>{{ $log->user_name ?? 'Sistem' }}<span class="block text-xs text-stone-500">{{ $log->ip }}</span></td>
                <td>{{ $log->subject_label }} {{ $log->action }}</td>
                <td>
                    @if ($log->changes)
                        <details><summary class="link cursor-pointer">Lihat</summary>
                            <ul class="mt-1 space-y-0.5 text-xs break-words">
                                @foreach ($new + $old as $key => $value)
                                    <li>{{ $key }}: {{ array_key_exists($key, $old) ? $show($old[$key]).(array_key_exists($key, $new) ? ' → ' : '') : '' }}{{ array_key_exists($key, $new) ? $show($new[$key]) : '' }}</li>
                                @endforeach
                                @foreach (Arr::except($log->changes, ['baru', 'lama']) as $key => $value)<li>{{ $key }}: {{ $show($value) }}</li>@endforeach
                            </ul>
                        </details>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="4" class="text-stone-500">Tidak ada catatan.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="mt-4">{{ $logs->links() }}</div>
</x-layout>
