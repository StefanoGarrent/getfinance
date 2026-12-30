<x-layout :title="$category->exists ? 'Edit keperluan' : 'Tambah keperluan'" width="max-w-3xl" :back="['Keperluan kas', route('keperluan.index')]">
    @if ($category->exists && ! $category->isUsed())
        <x-slot:actions><x-delete :action="route('keperluan.destroy', $category->id)" confirm="Hapus keperluan ini?" /></x-slot:actions>
    @endif
    <x-form :action="$category->exists ? route('keperluan.update', $category->id) : route('keperluan.store')" :method="$category->exists ? 'PUT' : 'POST'" :back="route('keperluan.index')">
        @unless ($category->exists)<input type="hidden" name="direction" value="{{ old('direction', $category->direction) }}">@endunless
        <x-input name="name" :label="$category->direction === 'in' ? 'Uang masuk dari' : 'Uang keluar untuk'" :value="$category->name" required maxlength="100" placeholder="Bensin, parkir, dan tol" />
        <x-field name="account_id" label="Akun pembukuan" required hint="Mengganti akun hanya berlaku untuk catatan berikutnya."><x-account-select id="account_id" name="account_id" :accounts="$accounts" :value="old('account_id', $category->account_id)" required /></x-field>
        @if ($category->exists)<div class="sm:col-span-2"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="size-4 accent-rose-700" @checked($errors->any() ? old('is_active') : $category->is_active)>Aktif dan bisa dipilih</label></div>@endif
    </x-form>
</x-layout>
