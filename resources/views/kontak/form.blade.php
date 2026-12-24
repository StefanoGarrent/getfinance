@php $other = $side->jual() ? 'is_supplier' : 'is_customer'; $canOther = auth()->user()->can($side->jual() ? 'kelola-pesanan-beli' : 'kelola-pesanan-jual'); $name = mb_strtolower($side->kontak()); @endphp
<x-layout :title="($contact->exists ? 'Edit ' : 'Tambah ').$name" width="max-w-3xl" :back="$contact->exists ? [$contact->name, route('kontak.show', [$slug, $contact->id])] : [$side->kontak(), route('kontak.index', $slug)]">
    @if ($contact->exists && ! $contact->isUsed())
        <x-slot:actions><x-delete :action="route('kontak.destroy', [$slug, $contact->id])" confirm="Hapus {{ $name }} ini?" /></x-slot:actions>
    @endif
    <x-form :action="$contact->exists ? route('kontak.update', [$slug, $contact->id]) : route('kontak.store', $slug)" :method="$contact->exists ? 'PUT' : 'POST'" :back="$contact->exists ? route('kontak.show', [$slug, $contact->id]) : route('kontak.index', $slug)">
        <x-input name="code" label="Kode" :value="$contact->code" required maxlength="30" />
        <x-input name="name" label="Nama" :value="$contact->name" required maxlength="200" />
        <x-input name="person" label="Nama orang yang dihubungi" :value="$contact->person" maxlength="150" />
        <x-input name="phone" label="Telepon" :value="$contact->phone" maxlength="50" />
        <x-input name="email" label="Email" type="email" :value="$contact->email" maxlength="200" />
        <x-input name="npwp" label="NPWP" :value="$contact->npwp" maxlength="50" />
        <x-input name="address" label="Alamat" type="textarea" :value="$contact->address" span maxlength="500" />
        <x-input name="terms" label="Tempo pembayaran (hari)" type="number" min="0" max="365" :value="$contact->terms" required hint="Isi 0 untuk tunai. Dipakai menghitung jatuh tempo faktur." />
        @if ($side->jual() && $levels->isNotEmpty())<x-field name="price_level_id" label="Tingkat harga"><select id="price_level_id" name="price_level_id" class="input"><option value="">Harga jual biasa</option>@foreach ($levels as $l)<option value="{{ $l->id }}" @selected((string) old('price_level_id', $contact->price_level_id) === (string) $l->id)>{{ $l->name }}</option>@endforeach</select></x-field>@endif
        <div class="space-y-2 sm:col-span-2">
            @if ($canOther)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="both" value="1" class="size-4 accent-rose-700" @checked($errors->any() ? old('both') : $contact->$other)>Juga {{ $side->jual() ? 'pemasok' : 'pelanggan' }}</label>@endif
            @if ($contact->exists)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="size-4 accent-rose-700" @checked($errors->any() ? old('is_active') : $contact->is_active)>Aktif dan bisa dipilih</label>@endif
        </div>
    </x-form>
</x-layout>
