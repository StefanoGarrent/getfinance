@php $header = $errors->any() ? (bool) old('is_header') : ! $account->is_postable; @endphp
<x-layout :title="$account->exists ? 'Edit akun' : 'Tambah akun'" width="max-w-3xl" :back="['Daftar akun', route('akun.index')]">
    @if ($account->exists && ! $locked)
        <x-slot:actions><x-delete :action="route('akun.destroy', $account->id)" confirm="Hapus akun {{ $account->label() }}?" /></x-slot:actions>
    @endif
    <x-form :action="$account->exists ? route('akun.update', $account->id) : route('akun.store')" :method="$account->exists ? 'PUT' : 'POST'" :back="route('akun.index')"
            x-data="{ group: {{ Js::from(old('group', $account->group)) }}, parent: {{ Js::from((string) old('parent_id', $account->parent_id)) }} }">
        <x-input name="code" label="Kode" :value="$account->code" required maxlength="20" />
        <x-input name="name" label="Nama" :value="$account->name" required maxlength="150" />
        <x-field name="group" label="Kelompok" required :hint="$locked ? 'Tidak bisa diganti karena akun ini sudah dipakai.' : 'Menentukan letaknya di laporan.'">
            @if ($locked)
                <input type="hidden" name="group" value="{{ $account->group }}">
                @if ($header)<input type="hidden" name="is_header" value="1">@endif
                <input class="input" value="{{ \App\Models\Account::GROUPS[$account->group][0] }}" readonly>
            @else
                <select id="group" name="group" class="input" x-model="group" @change="parent = ''">
                    @foreach (\App\Models\Account::GROUPS as $key => [$name])<option value="{{ $key }}" @selected(old('group', $account->group) === $key)>{{ $name }}</option>@endforeach
                </select>
            @endif
        </x-field>
        <x-field name="parent_id" label="Akun induk">
            <select id="parent_id" name="parent_id" class="input" x-model="parent">
                <option value="">Tanpa induk</option>
                @foreach ($parents as $p)<option value="{{ $p->id }}" x-show="group === '{{ $p->group }}'" :disabled="group !== '{{ $p->group }}'">{{ $p->label() }}</option>@endforeach
            </select>
        </x-field>
        @unless ($locked)
            <label class="flex items-start gap-2 text-sm sm:col-span-2"><input type="checkbox" name="is_header" value="1" class="mt-0.5 size-4 accent-rose-700" @checked($header)>Akun induk, hanya untuk mengelompokkan dan tidak bisa diisi transaksi</label>
            @error('is_header')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
        @endunless
        <div class="grid gap-5 sm:col-span-2 sm:grid-cols-3" x-show="group === 'kas_bank'">
            <x-input name="bank_name" label="Nama bank" :value="$account->bank_name" maxlength="100" />
            <x-input name="bank_number" label="Nomor rekening" :value="$account->bank_number" maxlength="50" />
            <x-input name="bank_holder" label="Atas nama" :value="$account->bank_holder" maxlength="150" />
        </div>
        @if ($account->exists)
            <div class="sm:col-span-2">
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="size-4 accent-rose-700" @checked($errors->any() ? old('is_active') : $account->is_active)>Akun aktif dan bisa dipilih</label>
                @error('is_active')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
        @endif
    </x-form>
</x-layout>
