<x-layout title="Perusahaan" width="max-w-3xl">
    <x-form :action="route('perusahaan')" method="PUT" :back="route('dashboard')">
        <x-input name="company_name" label="Nama perusahaan" :value="$company['company_name']" required maxlength="200" />
        <x-input name="company_npwp" label="NPWP" :value="$company['company_npwp']" maxlength="50" />
        <x-input name="company_address" label="Alamat" :value="$company['company_address']" type="textarea" span maxlength="500" />
        <x-input name="company_phone" label="Telepon" :value="$company['company_phone']" maxlength="50" />
        <x-input name="company_email" label="Email" :value="$company['company_email']" type="email" maxlength="200" />
        <x-input name="start_date" label="Tanggal mulai pembukuan" :value="$startDate" type="date" required :readonly="$locked"
                 :hint="$locked ? 'Tidak bisa diganti karena sudah ada jurnal.' : 'Harus tanggal 1. Transaksi sebelum tanggal ini tidak bisa dicatat.'" />
    </x-form>
    @if (! $official && $locked)
        <details class="card mt-5 p-5" @if ($errors->has('confirm')) open @endif>
            <summary class="cursor-pointer font-semibold">Mulai pembukuan resmi</summary>
            <form method="post" action="{{ route('perusahaan.resmi') }}" class="mt-3 max-w-xl space-y-3">@csrf
                <p class="text-sm text-muted">Semua transaksi percobaan, lampiran, dan stok dikosongkan. Pengguna, akun, pelanggan, pemasok, barang, dan gudang tetap ada. Backup dibuat dulu. Ini hanya bisa dilakukan sekali.</p>
                <x-input name="confirm" label="Ketik MULAI RESMI" required autocomplete="off" />
                <button class="btn btn-danger">Kosongkan dan mulai resmi</button>
            </form>
        </details>
    @endif
</x-layout>
