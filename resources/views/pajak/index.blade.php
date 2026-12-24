@php $on = $errors->any() ? (bool) old('ppn_aktif') : $settings['aktif']; $checked = fn (string $key, bool $value) => $errors->any() ? (bool) old($key) : $value; @endphp
<x-layout title="Pajak" width="max-w-4xl">
    <x-slot:actions><a href="{{ route('pajak.create') }}" class="btn">Tambah tarif</a></x-slot:actions>
    <form method="post" action="{{ route('pajak.settings') }}" class="card p-5 sm:p-6" x-data="{ on: @js($on) }">@csrf @method('PUT')
        <label class="flex items-start gap-3"><input type="checkbox" name="ppn_aktif" value="1" class="mt-0.5 size-4 accent-rose-700" x-model="on"><span><span class="block font-semibold">Pakai PPN</span><span class="text-sm text-muted">Jika dimatikan, kolom pajak hilang dari formulir. Dokumen yang sudah berpajak tidak berubah.</span></span></label>
        <div class="mt-5 space-y-4 border-t border-line pt-5" x-show="on" x-cloak>
            <x-field name="ppn_bawaan" label="Tarif bawaan" hint="Otomatis terpilih di baris baru, dan tetap bisa diganti per baris."><select id="ppn_bawaan" name="ppn_bawaan" class="input sm:max-w-sm"><option value="">Tanpa pajak</option>@foreach ($taxes->where('is_active', true) as $t)<option value="{{ $t->id }}" @selected((string) old('ppn_bawaan', $settings['bawaan']) === (string) $t->id)>{{ $t->name }}</option>@endforeach</select></x-field>
            <label class="flex items-start gap-3 text-sm"><input type="checkbox" name="ppn_termasuk" value="1" class="mt-0.5 size-4 accent-rose-700" @checked($checked('ppn_termasuk', $settings['termasuk']))><span>Harga biasanya sudah termasuk PPN<span class="block text-muted">Pilihan awal di dokumen baru, bisa diganti per dokumen.</span></span></label>
            <label class="flex items-start gap-3 text-sm"><input type="checkbox" name="ppn_uang_muka" value="1" class="mt-0.5 size-4 accent-rose-700" @checked($checked('ppn_uang_muka', $settings['uang_muka']))><span>Uang muka bisa kena PPN<span class="block text-muted">Memunculkan pilihan tarif saat mencatat uang muka. PPN-nya dibalik ketika uang muka dipakai di faktur.</span></span></label>
        </div>
        <button class="btn btn-primary mt-6">Simpan</button>
    </form>
    <h2 class="mt-7 mb-2.5 text-sm font-medium text-muted">Tarif PPN</h2>
    <div class="card table-wrap"><table class="table table-hover">
        <thead><tr><th>Nama</th><th class="num">Tarif</th><th class="num">Dasar pengenaan</th><th class="num max-sm:hidden">Pajak dari 1.000.000</th><th></th></tr></thead>
        <tbody>@foreach ($taxes as $t)<tr><td class="font-medium">{{ $t->name }}@if ($settings['bawaan'] === $t->id)<span class="badge ml-1.5 bg-rose-50 text-rose-700">Bawaan</span>@endif @unless ($t->is_active)<span class="badge ml-1.5 bg-stone-200/70 text-stone-700">Nonaktif</span>@endunless</td>
            <td class="num">{{ jumlah($t->rate) }}%</td><td class="num">{{ $t->base_num === $t->base_den ? 'Seluruh nilai' : $t->base_num.'/'.$t->base_den }}</td><td class="num max-sm:hidden">{{ angka($t->dari(1_000_000)) }}</td><td class="text-right"><a href="{{ route('pajak.edit', $t->id) }}" class="link">Edit</a></td></tr>@endforeach</tbody>
    </table></div>
    <div class="mt-7 mb-2.5 flex items-center justify-between gap-3"><h2 class="text-sm font-medium text-muted">PPh dipotong saat pembayaran</h2><a href="{{ route('pph.create') }}" class="btn btn-sm">Tambah PPh</a></div>
    <div class="card table-wrap">
        @if ($withholdings->isEmpty())<p class="px-5 py-6 text-sm text-muted">Belum ada. Tambahkan jika pelanggan memotong PPh dari pembayarannya, atau Anda memotong PPh pemasok. Misalnya PPh 23 jasa 2%.</p>
        @else<table class="table table-hover"><thead><tr><th>Nama</th><th class="num">Tarif</th><th></th></tr></thead>
            <tbody>@foreach ($withholdings as $w)<tr><td class="font-medium">{{ $w->name }}@unless ($w->is_active)<span class="badge ml-1.5 bg-stone-200/70 text-stone-700">Nonaktif</span>@endunless</td><td class="num">{{ jumlah($w->rate) }}%</td><td class="text-right"><a href="{{ route('pph.edit', $w->id) }}" class="link">Edit</a></td></tr>@endforeach</tbody></table>@endif
    </div>
</x-layout>
