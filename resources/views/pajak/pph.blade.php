@php $used = $pph->exists && $pph->isUsed(); @endphp
<x-layout :title="$pph->exists ? 'Edit PPh' : 'Tambah PPh'" width="max-w-3xl" :back="['Pajak', route('pajak.index')]">
    @if ($pph->exists && ! $used)<x-slot:actions><x-delete :action="route('pph.destroy', $pph->id)" confirm="Hapus jenis PPh ini?" /></x-slot:actions>
    @endif
    <x-form :action="$pph->exists ? route('pph.update', $pph->id) : route('pph.store')" :method="$pph->exists ? 'PUT' : 'POST'" :back="route('pajak.index')">
        <x-input name="name" label="Nama" :value="$pph->name" required maxlength="60" placeholder="PPh 23 jasa 2%" />
        @if ($used)<div><p class="label">Tarif</p><p class="py-1.5 text-sm">{{ jumlah($pph->rate) }}% <span class="text-muted">(sudah dipakai, tidak bisa diubah)</span></p><input type="hidden" name="rate" value="{{ $pph->rate }}"></div>
        @else<x-decimal name="rate" label="Tarif (%)" :value="$pph->rate" required />@endif
        <x-field name="prepaid_account_id" label="Akun saat pelanggan memotong" required hint="Menjadi pajak yang sudah kita bayar."><x-account-select id="prepaid_account_id" name="prepaid_account_id" :accounts="$prepaid" :value="old('prepaid_account_id', $pph->prepaid_account_id)" required /></x-field>
        <x-field name="payable_account_id" label="Akun saat kita memotong pemasok" required hint="Menjadi utang yang harus kita setor."><x-account-select id="payable_account_id" name="payable_account_id" :accounts="$payable" :value="old('payable_account_id', $pph->payable_account_id)" required /></x-field>
        @if ($pph->exists)<div class="sm:col-span-2"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="size-4 accent-rose-700" @checked($errors->any() ? old('is_active') : $pph->is_active)>Aktif dan bisa dipilih</label></div>@endif
    </x-form>
</x-layout>
