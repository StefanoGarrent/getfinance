@php $used = $tax->exists && $tax->isUsed(); @endphp
<x-layout :title="$tax->exists ? 'Edit tarif' : 'Tambah tarif'" width="max-w-3xl" :back="['Pajak', route('pajak.index')]">
    @if ($tax->exists && ! $used)
        <x-slot:actions><x-delete :action="route('pajak.destroy', $tax->id)" confirm="Hapus tarif ini?" /></x-slot:actions>
    @endif
    <x-form :action="$tax->exists ? route('pajak.update', $tax->id) : route('pajak.store')" :method="$tax->exists ? 'PUT' : 'POST'" :back="route('pajak.index')">
        <x-input name="name" label="Nama" :value="$tax->name" required maxlength="60" span placeholder="PPN 12% (dasar 11/12)" />
        @if ($used)
            <input type="hidden" name="rate" value="{{ $tax->rate }}"><input type="hidden" name="base_num" value="{{ $tax->base_num }}"><input type="hidden" name="base_den" value="{{ $tax->base_den }}">
            <p class="text-sm text-muted sm:col-span-2">Tarif {{ jumlah($tax->rate) }}%, dasar {{ $tax->base_num === $tax->base_den ? 'seluruh nilai' : $tax->base_num.'/'.$tax->base_den }}. Angkanya tidak bisa diubah karena sudah dipakai. Jika aturannya berganti, buat tarif baru lalu nonaktifkan yang ini.</p>
        @else
            <x-decimal name="rate" label="Tarif (%)" :value="$tax->rate" required />
            <div><p class="label">Dasar pengenaan</p>
                <div class="flex items-center gap-2"><input name="base_num" type="number" min="1" max="1000" required class="input w-24 text-right" value="{{ old('base_num', $tax->base_num) }}" aria-label="Pembilang dasar pengenaan"><span class="text-muted">/</span><input name="base_den" type="number" min="1" max="1000" required class="input w-24 text-right" value="{{ old('base_den', $tax->base_den) }}" aria-label="Penyebut dasar pengenaan"></div>
                <p class="mt-1 text-xs text-muted">Isi 1/1 untuk seluruh nilai, atau 11/12 jika hanya sebagian yang dikenai.</p>
                @error('base_den')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror</div>
        @endif
        @if ($tax->exists)
            <div class="sm:col-span-2"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="size-4 accent-rose-700" @checked($errors->any() ? old('is_active') : $tax->is_active)>Tarif aktif dan bisa dipilih</label>
                @error('is_active')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror</div>
        @endif
    </x-form>
</x-layout>
