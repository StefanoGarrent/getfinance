@php $query = request()->query(); @endphp
<x-layout :title="$report['judul']">
    <x-slot:actions>
        <a href="{{ route('laporan.csv', [$name] + $query) }}" class="btn">Unduh CSV</a>
        <a href="{{ route('laporan.cetak', [$name] + $query) }}" target="_blank" class="btn">Cetak</a>
    </x-slot:actions>
    <form method="get" class="mb-4 flex flex-wrap items-end gap-3">
        @if ($accounts)<div class="w-full sm:w-72"><label class="label" for="account_id">Akun</label><x-account-select id="account_id" name="account_id" :accounts="$accounts" :value="$account->id" /></div>@endif
        @if ($name !== 'neraca')<div class="grow sm:grow-0"><label class="label" for="from">Dari tanggal</label><input id="from" name="from" type="date" class="input" value="{{ $from->toDateString() }}"></div>@endif
        <div class="grow sm:grow-0"><label class="label" for="to">{{ $name === 'neraca' ? 'Per tanggal' : 'Sampai tanggal' }}</label><input id="to" name="to" type="date" class="input" value="{{ $to->toDateString() }}"></div>
        <button class="btn">Terapkan</button>
    </form>
    @if (($report['seimbang'] ?? true) === false)<p role="alert" class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">Laporan ini tidak seimbang. Hubungi pengelola aplikasi.</p>@endif
    <div class="card">
        <p class="border-b border-stone-200 px-4 py-3 text-sm text-stone-600">{{ $report['periode'] }}, dalam rupiah</p>
        <div class="table-wrap"><x-report :$report /></div>
    </div>
</x-layout>
