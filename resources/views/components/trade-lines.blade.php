@props(['jenis', 'document', 'left' => null, 'plain' => false])
@php
    use App\Support\Kuantitas;
    $d = $document; $stage = $jenis->tahap(); $num = $plain ? 'r' : 'num'; $left ??= collect(); $hpp = ! $plain && auth()->user()->can('lihat-hpp');
    $name = fn ($l) => $l->item?->label() ?? $l->account?->name ?? $l->description;
    $qty = fn ($l) => trim(jumlah($l->qty).' '.$l->unit);
    $cut = fn (?string $x) => $x === null ? '' : (str_ends_with($x, '%') ? str_replace('.', ',', $x) : angka((int) $x));
    $total = [];
    $compact = ! $plain && in_array($stage, ['pesanan', 'faktur'], true); // di ponsel, jumlah dan harga pindah ke bawah nama barang
    $hide = function (int $i) use (&$columns, $compact) { return $compact && $i > 0 && $i < count($columns) - 1 ? 'max-sm:hidden' : ''; };
    $margin = null;
    if (in_array($stage, ['pesanan', 'faktur'], true)) {
        $showLeft = $left->isNotEmpty() && ! $plain && $d->isPosted();
        $columns = ['Barang', '#Jumlah', ...($showLeft ? ['#Sisa'] : []), '#Harga', '#Diskon', '#Nilai'];
        $rows = $d->lines->map(fn ($l) => [[$name($l), collect([$l->item || $l->account ? $l->description : null, $d->tax_total && ! $l->tax_id ? 'Tanpa pajak' : null])->filter()->join('. ') ?: null, $qty($l).' × '.jumlah($l->price).($l->discount ? ', diskon '.$cut($l->discount) : '').($showLeft ? ', sisa '.Kuantitas::teks(max(0, $left[$l->id])) : '')], $qty($l), ...($showLeft ? [Kuantitas::teks(max(0, $left[$l->id]))] : []), jumlah($l->price), $cut($l->discount), angka($l->amount)]);
        $total = ($d->discount_amount || $d->tax_total ? ['Subtotal' => $d->subtotal] : []) + ($d->discount_amount ? ['Diskon'.(str_ends_with((string) $d->discount, '%') ? ' '.$cut($d->discount) : '') => -$d->discount_amount] : []);
        foreach ($d->lines->where('tax', '>', 0)->groupBy('tax_id') as $group) {
            $rate = $group->first()->taxRate;
            $total += $rate->base_num === $rate->base_den ? [] : ["Dasar {$rate->name}" => $rate->dasar((int) $group->sum('net'))];
            $total += [($d->price_includes_tax ? 'Termasuk ' : '').$rate->name => (int) $group->sum('tax')];
        }
        $total += ['Total' => $d->total];
        $margin = $hpp && $stage === 'faktur' && $jenis->sisi()->jual() && $d->isPosted() && ! $d->is_opening ? $d->lines->sum('cost') : null;
    } elseif ($stage === 'kirim') {
        $showLeft = ! $plain && $d->isPosted();
        $columns = ['Barang', '#Jumlah', ...($showLeft ? ['#Belum difakturkan'] : []), ...($hpp && ! $d->isDraft() ? ['#Nilai'] : [])];
        $rows = $d->lines->map(fn ($l) => [[$name($l), $l->description], $qty($l), ...($showLeft ? [Kuantitas::teks(max(0, $left[$l->id] ?? 0))] : []), ...($hpp && ! $d->isDraft() ? [angka($l->value)] : [])]);
    } elseif ($stage === 'retur') {
        $money = (bool) $d->invoice_id;
        $columns = ['Barang', '#Jumlah', ...($money ? ['#Nilai'] : [])];
        $rows = $d->lines->map(fn ($l) => [[$name($l), $l->item ? $l->description : null], $qty($l), ...($money ? [$d->isDraft() ? '' : angka($l->net)] : [])]);
        $total = $money && ! $d->isDraft() ? ($d->tax_total ? ['Pajak' => $d->tax_total] : []) + ['Total' => $d->total] + ($d->credit ? ['Mengurangi faktur' => $d->applied, 'Menjadi saldo kredit' => $d->credit] : []) : [];
    } else {
        $sources = $d->asal()->keyBy(fn ($s) => $s->getTable().'-'.$s->id);
        $cutting = $stage === 'bayar' && $d->lines->sum('discount') > 0;
        $held = $stage === 'bayar' && $d->withheld > 0;
        $columns = [$stage === 'bayar' ? 'Faktur' : 'Asal saldo', ...($cutting ? ['#Potongan'] : []), ...($held ? ['#PPh'] : []), '#Jumlah'];
        $rows = $d->lines->map(fn ($l) => [[$sources[$stage === 'bayar' ? 'invoices-'.$l->invoice_id : ($l->payment_id ? 'payments-'.$l->payment_id : 'trade_returns-'.$l->trade_return_id)]?->number, null], ...($cutting ? [angka($l->discount)] : []), ...($held ? [angka($l->withheld)] : []), angka($l->amount)]);
        $total = $stage === 'bayar' ? ($d->deposit ? ['Uang muka' => $d->deposit] : []) + ($d->deposit_tax ? ['Termasuk pajak uang muka' => $d->deposit_tax] : []) + ['Total' => $d->amount] : ['Total' => $d->total];
    }
    $span = count($columns) - 1;
@endphp
<table @class(['table' => ! $plain])>
    <thead><tr>@foreach ($columns as $c)<th class="{{ $c[0] === '#' ? $num : '' }} {{ $hide($loop->index) }}">{{ ltrim($c, '#') }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach ($rows as $row)<tr>@foreach ($row as $i => $cell)<td class="{{ $i ? $num : '' }} {{ $hide($i) }}">@if ($i === 0){{ $cell[0] }}@if ($cell[1])<span class="block text-xs text-muted" style="display: block; font-size: .85em">{{ $cell[1] }}</span>@endif @if ($compact)<span class="block text-xs text-muted sm:hidden">{{ $cell[2] }}</span>@endif @else{{ $cell }}@endif</td>@endforeach</tr>@endforeach
    @foreach ($total as $label => $amount)<tr @class(['total font-semibold' => $loop->last || $label === 'Total'])>@if ($span > 1)<td colspan="{{ $span - 1 }}" class="{{ $compact ? 'max-sm:hidden' : '' }}"></td>@endif<td class="{{ $num }}">{{ $label }}</td><td class="{{ $num }}">{{ angka($amount) }}</td></tr>@endforeach
    @foreach ($margin === null ? [] : ['HPP' => $margin, 'Laba kotor' => $d->total - $d->tax_total - $margin] as $label => $amount)<tr class="text-muted">@if ($span > 1)<td colspan="{{ $span - 1 }}" class="max-sm:hidden"></td>@endif<td class="num">{{ $label }}</td><td class="num">{{ angka($amount) }}</td></tr>@endforeach
    </tbody>
</table>
