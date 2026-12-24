<x-layout title="Impor dari Excel" width="max-w-4xl">
    <section class="card p-5">
        <form method="post" action="{{ route('impor.upload') }}" enctype="multipart/form-data" class="grid items-start gap-4 sm:grid-cols-[1fr_1fr_auto]">@csrf
            <x-field name="jenis" label="Data yang diimpor" required><select id="jenis" name="jenis" class="input" required><option value="">Pilih data</option>@foreach ($kinds as $key => [$name])<option value="{{ $key }}" @selected(old('jenis') === $key)>{{ $name }}</option>@endforeach</select></x-field>
            <x-field name="berkas" label="Berkas Excel" required hint="Maksimal 2.000 baris dan 5 MB."><input id="berkas" name="berkas" type="file" accept=".xlsx" class="input" required></x-field>
            <button class="btn btn-primary sm:mt-6.5">Periksa berkas</button>
        </form>
        <p class="mt-3 text-sm text-muted">Isinya diperiksa dan ditampilkan dulu. Belum ada yang tersimpan sebelum Anda menyetujuinya.</p>
    </section>
    <h2 class="mt-7 mb-2.5 text-sm font-medium text-muted">Berkas contoh, urut dari yang diisi lebih dulu</h2>
    <div class="card divide-y divide-stone-100">
        @foreach ($kinds as $key => [$name, $about])
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-5 py-3 text-sm"><span class="min-w-0"><span class="block font-medium">{{ $name }}</span><span class="text-muted">{{ $about }}</span></span><a href="{{ route('impor.template', $key) }}" class="btn btn-sm">Unduh contoh</a></div>
        @endforeach
    </div>
    <p class="mt-3 text-sm text-muted">Kode yang sudah ada diperbarui, bukan digandakan. Kolom yang dikosongkan tidak menghapus data lama.</p>
</x-layout>
