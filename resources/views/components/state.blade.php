@props(['state'])
@if ($state)<span class="badge {{ ['Lunas' => 'bg-green-50 text-green-900', 'Selesai' => 'bg-green-50 text-green-900', 'Sudah diganti' => 'bg-green-50 text-green-900', 'Belum diganti' => 'bg-amber-50 text-amber-900', 'Jatuh tempo' => 'bg-red-50 text-red-800', 'Sebagian' => 'bg-amber-50 text-amber-900'][$state] ?? 'bg-stone-200/70 text-stone-700' }}">{{ $state }}</span>@endif
