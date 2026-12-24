<p class="px-5 pt-5 text-sm text-muted">@if ($startDate)Yang sudah ada per {{ tanggal($startDate->subDay()) }}, sehari sebelum pembukuan dimulai. Lawannya Ekuitas saldo awal.@else Atur dulu tanggal mulai pembukuan di menu Perusahaan.@endif</p>
<div class="grid gap-x-5 gap-y-4 p-5 sm:grid-cols-2">
    <x-contact-field :$side :$contacts :$document />
    @if ($stage === 'faktur')
        <x-input name="reference" label="Nomor faktur asli" :value="$document->reference" required maxlength="100" />
        <x-input name="due_date" label="Jatuh tempo" type="date" :value="$document->due_date" required />
        <x-money name="amount" label="Sisa yang belum dibayar" :value="$document->total" required />
    @else
        <x-input name="reference" label="Nomor bukti" :value="$document->reference" maxlength="100" />
        <x-money name="amount" label="Uang muka yang belum dipakai" :value="$document->amount" required />
    @endif
    <x-input name="memo" label="Keterangan" :value="$document->memo" span maxlength="500" />
</div>
