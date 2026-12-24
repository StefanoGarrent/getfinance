@props(['document'])
@php [$box, $dot] = ['draft' => ['bg-amber-50 text-amber-900', 'bg-amber-500'], 'posted' => ['bg-green-50 text-green-900', 'bg-green-600'], 'void' => ['bg-stone-200/70 text-stone-700', 'bg-stone-500']][$document->status]; @endphp
<span class="badge {{ $box }}"><span class="size-1.5 rounded-full {{ $dot }}"></span>{{ $document->statusName() }}</span>
