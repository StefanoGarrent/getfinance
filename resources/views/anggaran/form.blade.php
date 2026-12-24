@php $values = collect(range(1, 12))->map(fn ($m) => (string) old("amounts.$m", $amounts[sprintf('%d-%02d', $year, $m)] ?? '')); $names = collect(range(1, 12))->map(fn ($m) => \Carbon\Carbon::create($year, $m, 1)->translatedFormat('F')); @endphp
<x-layout :title="$account->name" width="max-w-3xl" :back="['Anggaran '.$year, route('anggaran.index', ['tahun' => $year])]">
    <form method="post" action="{{ route('anggaran.update', [$year, $account->id]) }}" class="card p-5 sm:p-6" x-data="budget(@js($values))">@csrf @method('PUT')
        @if ($errors->any())<x-notice tone="error" role="alert">Belum tersimpan. Periksa angkanya.</x-notice>@endif
        <div class="mb-5 flex flex-wrap items-end gap-3 border-b border-line pb-5"><div class="w-full sm:w-56"><label class="label" for="year">Setahun</label><input id="year" class="input text-right tabular-nums" inputmode="numeric" autocomplete="off" x-ref="year" @input="yearly = type($event)"></div><button type="button" class="btn" @click="spread()">Bagi rata ke 12 bulan</button></div>
        <div class="table-wrap -mx-5 sm:-mx-6"><table class="table"><thead><tr><th>Bulan</th><th class="num">Realisasi {{ $year - 1 }}</th><th class="num">Anggaran {{ $year }}</th></tr></thead>
            <tbody>@foreach ($names as $i => $name)<tr><td class="!align-middle"><label for="m{{ $i }}">{{ $name }}</label></td><td class="num !align-middle text-muted">{{ angka($previous[$i]) }}</td>
                <td class="num w-52"><input id="m{{ $i }}" class="input text-right" inputmode="numeric" autocomplete="off" x-effect="if (document.activeElement !== $el) $el.value = grouped(months[{{ $i }}])" @input="months[{{ $i }}] = type($event)"><input type="hidden" name="amounts[{{ $i + 1 }}]" :value="months[{{ $i }}]"></td></tr>@endforeach</tbody>
            <tfoot><tr class="font-semibold"><td>Total</td><td class="num">{{ angka((int) array_sum($previous)) }}</td><td class="num" x-text="grouped(total()) || '-'"></td></tr></tfoot></table></div>
        <div class="mt-6 flex gap-2"><button class="btn btn-primary">Simpan</button><a href="{{ route('anggaran.index', ['tahun' => $year]) }}" class="btn">Batal</a></div>
    </form>
</x-layout>
