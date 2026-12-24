@php $mine = $user->exists ? $user->roles()->all() : []; @endphp
<x-layout :title="$user->exists ? 'Edit pengguna' : 'Tambah pengguna'" width="max-w-3xl" :back="['Pengguna', route('users.index')]">
    <x-form :action="$user->exists ? route('users.update', $user->id) : route('users.store')" :method="$user->exists ? 'PUT' : 'POST'" :back="route('users.index')">
        <x-input name="name" label="Nama" :value="$user->name" required maxlength="200" />
        <x-input name="username" label="Username" :value="$user->username" required maxlength="50" autocapitalize="none" />
        <x-input name="password" :label="$user->exists ? 'Password baru' : 'Password'" type="password" :required="! $user->exists" minlength="8" autocomplete="new-password" :hint="$user->exists ? 'Kosongkan jika tidak diganti.' : 'Minimal 8 karakter.'" />
        <fieldset class="sm:col-span-2">
            <legend class="label">Peran</legend>
            <div class="grid gap-2 sm:grid-cols-2">
                @foreach (config('akses.peran') as $key => $label)
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="roles[]" value="{{ $key }}" class="size-4 accent-rose-700" @checked(in_array($key, (array) old('roles', $mine), true))>{{ $label }}</label>
                @endforeach
            </div>
            @error('roles')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
        </fieldset>
        @if ($user->exists)
            <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="is_active" value="1" class="size-4 accent-rose-700" @checked($errors->any() ? old('is_active') : $user->is_active)>Akun aktif dan boleh masuk</label>
        @endif
    </x-form>
</x-layout>
