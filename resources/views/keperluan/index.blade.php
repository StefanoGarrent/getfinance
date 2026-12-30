<x-layout title="Keperluan kas" width="max-w-4xl">
    <p class="mb-5 max-w-2xl text-sm text-muted">Pilihan "Untuk apa" saat mencatat pembayaran, penerimaan, dan reimburse. Setiap keperluan sudah tahu akun pembukuannya, jadi yang mencatat tidak perlu memikirkan debit dan kredit.</p>
    @foreach (['out' => 'Uang keluar', 'in' => 'Uang masuk'] as $way => $label)
        <div class="mb-2.5 flex items-center justify-between gap-3 {{ $loop->first ? '' : 'mt-7' }}"><h2 class="text-sm font-medium text-muted">{{ $label }}</h2><a href="{{ route('keperluan.create', ['arah' => $way]) }}" class="btn btn-sm">Tambah</a></div>
        <div class="card table-wrap"><table class="table table-hover"><thead><tr><th>Keperluan</th><th>Masuk ke akun</th><th></th></tr></thead>
            <tbody>@forelse ($categories[$way] ?? [] as $c)<tr><td class="font-medium">{{ $c->name }}@unless ($c->is_active)<span class="badge ml-1.5 bg-stone-200/70 text-stone-700">Nonaktif</span>@endunless</td><td>{{ $c->account->label() }}</td><td class="text-right"><a class="link" href="{{ route('keperluan.edit', $c->id) }}">Edit</a></td></tr>
            @empty<tr><td colspan="3" class="text-muted">Belum ada.</td></tr>@endforelse</tbody></table></div>
    @endforeach
</x-layout>
