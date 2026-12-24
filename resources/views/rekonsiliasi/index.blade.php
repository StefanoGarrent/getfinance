@php $manage = auth()->user()->can('kelola-pembukuan'); $picked = (string) old('account_id', request('rekening')); @endphp
<x-layout title="Rekonsiliasi bank" width="max-w-5xl">
    <p class="mb-4 max-w-2xl text-sm text-muted">Mencocokkan catatan di buku dengan rekening koran, supaya yang terlewat, dobel, atau salah jumlah ketahuan.</p>
    @if ($manage)
        <form method="post" action="{{ route('rekonsiliasi.store') }}" class="card mb-6 grid items-start gap-4 p-5 sm:grid-cols-2 lg:grid-cols-[1.4fr_1fr_1.2fr_auto]">@csrf
            <x-field name="account_id" label="Rekening" required><select id="account_id" name="account_id" class="input" required><option value="">Pilih rekening</option>@foreach ($accounts->where('is_active', true) as $a)<option value="{{ $a->id }}" @selected($picked === (string) $a->id) @disabled(isset($latest[$a->id]) && $latest[$a->id]->isOpen())>{{ $a->label() }}</option>@endforeach</select></x-field>
            <x-input name="date" label="Sampai tanggal" type="date" :value="today()->startOfMonth()->subDay()" required />
            <div><x-money name="ending_balance" label="Saldo akhir rekening koran" required /><label class="mt-1.5 flex items-center gap-2 text-xs text-muted"><input type="checkbox" name="minus" value="1" class="size-3.5 accent-rose-700" @checked(old('minus'))>Saldonya minus</label></div>
            <button class="btn btn-primary lg:mt-[1.625rem]">Mulai</button>
        </form>
    @endif
    <div class="card table-wrap"><table class="table table-hover">
        <thead><tr><th>Rekening</th><th class="num">Saldo di buku</th><th>Terakhir dicocokkan</th><th></th></tr></thead>
        <tbody>@foreach ($accounts as $a) @php $l = $latest[$a->id] ?? null; @endphp
            <tr><td class="font-medium">{{ $a->label() }}</td><td class="num">{{ rupiah($balances[$a->id] ?? 0) }}</td><td>{{ $l ? tanggal($l->date) : 'Belum pernah' }}</td>
                <td class="text-right">@if ($l?->isOpen())<a class="link" href="{{ route('rekonsiliasi.show', $l->id) }}">Lanjutkan</a>@endif</td></tr>@endforeach</tbody>
    </table></div>
    @if ($history->isNotEmpty())
        <h2 class="mt-7 mb-2.5 text-sm font-medium text-muted">Riwayat</h2>
        <div class="card table-wrap"><table class="table table-hover">
            <thead><tr><th>Sampai tanggal</th><th>Rekening</th><th>Status</th><th class="num">Saldo rekening koran</th></tr></thead>
            <tbody>@foreach ($history as $r)<tr><td class="whitespace-nowrap"><a class="link" href="{{ route('rekonsiliasi.show', $r->id) }}">{{ $r->date->format('d/m/Y') }}</a></td><td>{{ $r->account->name }}</td><td><x-state :state="$r->isOpen() ? 'Belum selesai' : 'Selesai'" /></td><td class="num">{{ rupiah($r->ending_balance) }}</td></tr>@endforeach</tbody>
        </table></div>
    @endif
</x-layout>
