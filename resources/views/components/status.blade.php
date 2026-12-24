@props(['document'])
<span class="badge {{ ['draft' => 'bg-amber-50 text-amber-800', 'posted' => 'bg-green-50 text-green-800', 'void' => 'bg-stone-200 text-stone-700'][$document->status] }}">{{ $document->statusName() }}</span>
