<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Item;
use App\Models\Jenis;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\PriceLevel;
use App\Models\SalesQuote;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\ShipmentLine;
use App\Models\Tax;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\Withholding;
use App\Support\Kuantitas;
use App\Support\Nilai;
use App\Support\Ppn;
use App\Support\Sisi;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Isi awal, pilihan, dan pemeriksaan formulir dokumen jual beli. Hak akses tiap jenis diperiksa di controller. */
class FormulirDagang
{
    private const JUMLAH = ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,4})?$/'];

    private const HARGA = ['nullable', 'string', 'regex:/^\d{1,13}(\.\d{1,4})?$/'];

    // ---------------------------------------------------------------- isi awal

    /** Dokumen baru dari dokumen sebelumnya, menurut alamat, misalnya ?pesanan=12. @return array{0: Model, 1: array} */
    public function awal(Jenis $jenis, Request $request): array
    {
        $dokumen = new ($jenis->model())(['date' => today()->toDateString(), 'status' => 'draft']);
        if (in_array($jenis->tahap(), ['pesanan', 'faktur'], true)) {
            $dokumen->price_includes_tax = Ppn::pengaturan()['termasuk'];
        }
        $ambil = function (string $kunci, string $tahap) use ($request, $jenis): ?Model {
            $id = $request->query($kunci);
            if (! is_string($id) || ! ctype_digit($id)) {
                return null;
            }
            $asal = $tahap === 'penawaran' ? SalesQuote::findOrFail($id) : Jenis::dari($jenis->sisi(), $tahap)->model()::findOrFail($id);
            abort_unless($asal->isPosted(), 404);

            return $asal;
        };

        $baris = match ($jenis->tahap()) {
            'pesanan' => $jenis === Jenis::PesananJual && ($asal = $ambil('penawaran', 'penawaran')) ? $this->dariPenawaran($dokumen, $asal) : [],
            'kirim' => ($asal = $ambil('pesanan', 'pesanan')) ? $this->kirimPesanan($dokumen, $asal) : [],
            'faktur' => match (true) {
                (bool) ($asal = $ambil('pesanan', 'pesanan')) => $this->fakturPesanan($dokumen, $asal),
                (bool) ($asal = $ambil('pengiriman', 'kirim')) => $this->fakturKiriman($dokumen, $asal),
                default => [],
            },
            'retur' => ($asal = $ambil('faktur', 'faktur') ?? $ambil('pengiriman', 'kirim')) ? $this->retur($dokumen, $asal) : [],
            default => [],
        };
        if (in_array($jenis->tahap(), ['bayar', 'saldo'], true) && ($asal = $ambil('faktur', 'faktur'))) {
            $dokumen->contact_id = $asal->contact_id;
            if ($jenis->tahap() === 'saldo') {
                $dokumen->invoice_id = $asal->id;
            } else {
                $sisa = max(0, Sisa::satuFaktur($asal));
                $dokumen->amount = $sisa;
                $baris = [['invoice_id' => $asal->id, 'amount' => $sisa]];
            }
        }
        $kontak = $request->query('kontak');
        if (is_string($kontak) && ctype_digit($kontak)) {
            $dokumen->contact_id = Contact::side($jenis->sisi())->findOrFail($kontak)->id;
        }
        if (in_array($jenis->tahap(), ['faktur', 'bayar'], true) && $request->query('awal')) {
            $dokumen->is_opening = true;
        }

        return [$dokumen, $baris];
    }

    private function dariPenawaran(Model $dokumen, Order $asal): array
    {
        $dokumen->forceFill(['quote_id' => $asal->id, 'contact_id' => $asal->contact_id, 'discount' => $asal->discount, 'memo' => $asal->memo, 'price_includes_tax' => $asal->price_includes_tax]);

        return $asal->lines->map(fn ($l) => $l->only('item_id', 'description', 'unit', 'qty', 'price', 'discount', 'tax_id'))->all();
    }

    private function kirimPesanan(Model $dokumen, Order $asal): array
    {
        $dokumen->forceFill(['order_id' => $asal->id, 'contact_id' => $asal->contact_id]);
        $sisa = $asal->sisaBaris();

        return $asal->lines->load('item')->filter(fn ($l) => $l->item->isGoods() && $sisa[$l->id] > 0)
            ->map(fn ($l) => ['order_line_id' => $l->id, 'qty' => Kuantitas::desimal($sisa[$l->id])])->values()->all();
    }

    /** Yang sudah dikirim difakturkan dari pengirimannya. Barang yang belum pernah dikirim langsung dari pesanan. */
    private function fakturPesanan(Model $dokumen, Order $asal): array
    {
        $dokumen->forceFill(['order_id' => $asal->id, 'contact_id' => $asal->contact_id, 'price_includes_tax' => $asal->price_includes_tax]);
        $kelas = Jenis::dari($asal::sisi(), 'kirim')->model();
        $kiriman = $kelas::posted()->where('order_id', $asal->id)->with('lines')->get();
        $baris = $kiriman->flatMap(fn ($k) => $this->barisKiriman($k));
        $sisa = $asal->sisaBaris();
        $langsung = $asal->lines->load('item')->filter(fn ($l) => $sisa[$l->id] > 0 && ($kiriman->isEmpty() || ! $l->item->isGoods()))
            ->map(fn ($l) => ['order_line_id' => $l->id, 'qty' => Kuantitas::desimal($sisa[$l->id]), 'price' => $l->price, 'discount' => $l->discount, 'description' => $l->description, 'tax_id' => $l->tax_id]);
        $semua = $baris->concat($langsung)->values()->all();
        $dokumen->discount = $this->sisaDiskon($asal, $semua);

        return $semua;
    }

    private function fakturKiriman(Model $dokumen, Shipment $asal): array
    {
        $dokumen->forceFill(['order_id' => $asal->order_id, 'contact_id' => $asal->contact_id]);
        $baris = $this->barisKiriman($asal)->all();
        if ($asal->order_id) {
            $dokumen->price_includes_tax = $asal->order->price_includes_tax;
            $dokumen->discount = $this->sisaDiskon($asal->order, $baris);
        }

        return $baris;
    }

    private function barisKiriman(Shipment $kiriman): Collection
    {
        $sisa = $kiriman->sisaBaris();

        return $kiriman->lines->load('item', 'orderLine')->filter(fn ($l) => $sisa[$l->id][0] > 0)->map(fn ($l) => [
            'shipment_line_id' => $l->id, 'qty' => Kuantitas::desimal($sisa[$l->id][0]), 'description' => $l->description,
            'price' => $l->orderLine?->price ?? $l->price ?? ($kiriman::sisi()->jual() ? bcmul(PriceLevel::untuk($kiriman->contact, $l->item), $l->factor, 4) : null),
            'discount' => $l->orderLine?->discount,
            'tax_id' => $l->orderLine ? $l->orderLine->tax_id : Ppn::pengaturan()['bawaan'],
        ])->values();
    }

    /** Diskon persen dipakai apa adanya. Diskon rupiah dibagi sebanding, dan faktur terakhir mengambil sisanya. */
    private function sisaDiskon(Order $pesanan, array $baris): ?string
    {
        if ($pesanan->discount === null || str_ends_with($pesanan->discount, '%')) {
            return $pesanan->discount;
        }
        $terpakai = (int) Jenis::dari($pesanan::sisi(), 'faktur')->model()::posted()->where('order_id', $pesanan->id)->sum('discount_amount');
        $terfaktur = (int) Jenis::dari($pesanan::sisi(), 'faktur')->model()::posted()->where('order_id', $pesanan->id)->sum('subtotal');
        [, $hitung] = Nilai::hitung(array_map(fn ($b) => $b + ['discount' => null], array_filter($baris, fn ($b) => $b['price'] !== null)), null);
        $sisa = max(0, $pesanan->discount_amount - $terpakai);
        $bagian = $terfaktur + $hitung['subtotal'] >= $pesanan->subtotal ? $sisa : min($sisa, Kuantitas::bagian($pesanan->discount_amount, $hitung['subtotal'], max(1, $pesanan->subtotal)));

        return $bagian > 0 ? (string) $bagian : null;
    }

    private function retur(Model $dokumen, Model $asal): array
    {
        $faktur = $asal instanceof Invoice;
        abort_if($faktur && $asal->is_opening, 404);
        $dokumen->forceFill([$faktur ? 'invoice_id' : 'shipment_id' => $asal->id, 'contact_id' => $asal->contact_id,
            'warehouse_id' => $asal->warehouse_id ?? ($faktur ? $asal->shipments()->first()?->warehouse_id : null)]);
        $kunci = $faktur ? 'invoice_line_id' : 'shipment_line_id';
        $sisa = $faktur ? Sisa::barisFaktur($asal->lines) : $asal->sisaBaris();

        return $asal->lines->filter(fn ($l) => $sisa[$l->id][0] > 0)->map(fn ($l) => [$kunci => $l->id, 'qty' => ''])->values()->all();
    }

    /** Dokumen yang bisa dilanjutkan menjadi jenis ini, untuk dipilih sebelum mengisi formulir. */
    public function bahan(Jenis $jenis): Collection
    {
        $sisi = $jenis->sisi();
        if (! in_array($jenis->tahap(), ['kirim', 'faktur'], true)) {
            return collect();
        }
        $pesanan = Jenis::dari($sisi, 'pesanan')->model()::posted()->whereNull('closed_at')->with('contact', 'lines.item')->orderByDesc('id')->limit(200)->get();
        $sisa = Sisa::pesanan($pesanan->flatMap->lines);
        $kiriman = $jenis->tahap() === 'kirim' ? collect()
            : Jenis::dari($sisi, 'kirim')->model()::posted()->with('contact', 'lines')->orderByDesc('id')->limit(200)->get();
        $sisaKirim = Sisa::kiriman($kiriman->flatMap->lines);
        $adaKiriman = DB::table('shipments')->where('status', 'posted')->whereIn('order_id', $pesanan->pluck('id'))->pluck('order_id')->flip();

        return $kiriman->filter(fn ($k) => $k->lines->contains(fn ($l) => $sisaKirim[$l->id][0] > 0))->map(fn ($k) => ['kunci' => 'pengiriman', 'dokumen' => $k])
            ->concat($pesanan->filter(fn ($p) => $p->lines->contains(fn ($l) => $sisa[$l->id] > 0 && match ($jenis->tahap()) {
                'kirim' => $l->item->isGoods(),
                default => ! $l->item->isGoods() || ! isset($adaKiriman[$p->id]),
            }))->map(fn ($p) => ['kunci' => 'pesanan', 'dokumen' => $p]))->take(30)->values();
    }

    // ---------------------------------------------------------------- data untuk formulir

    public function pilihan(Jenis $jenis, Model $dokumen, array $baris, User $oleh): array
    {
        $sisi = $jenis->sisi();
        $kontak = Contact::side($sisi)->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $dokumen->contact_id))->orderBy('name')->get();
        $dasar = ['side' => $sisi, 'contacts' => $kontak, 'contact' => $dokumen->contact_id ? Contact::find($dokumen->contact_id) : null, 'startDate' => Setting::startDate(),
            // Tarif nonaktif tetap ditampilkan jika dokumen asalnya memakainya, supaya pajaknya tidak hilang diam-diam.
            'taxes' => Ppn::aktif() ? Tax::where('is_active', true)->orWhereIn('id', array_filter(array_column(array_filter($baris, 'is_array'), 'tax_id'), 'is_numeric'))->orderBy('id')->get() : collect(),
            'tax' => Ppn::pengaturan()];
        $kas = fn () => Account::cash()->where('is_active', true)->get();

        return $dasar + match ($jenis->tahap()) {
            'bayar' => [
                'cashAccounts' => $kas(),
                'discountAccounts' => Account::selectable()->whereIn('group', Account::groupsOf('pendapatan', 'beban'))->get(),
                'invoices' => $this->fakturTerbuka($sisi, $dokumen, $baris),
                'withholdings' => Withholding::where('is_active', true)->orWhere('id', $dokumen->withholding_id)->orderBy('name')->get(),
            ],
            'saldo', 'kembali' => ['cashAccounts' => $kas(), 'balances' => $this->saldoTersedia($sisi, $dokumen, $baris), 'invoice' => $dokumen->invoice_id ? $dokumen->invoice()->first() : null,
                'due' => $dokumen->invoice_id ? Sisa::faktur([$dokumen->invoice_id])[$dokumen->invoice_id] ?? 0 : null],
            'retur' => ['warehouses' => Warehouse::active()->get(), 'rows' => $this->lengkapi($jenis, $baris), 'source' => $dokumen->asal()->first()],
            default => [
                'warehouses' => Warehouse::active()->get(),
                'accounts' => $jenis->tahap() === 'faktur' ? $this->akunBaris($sisi)->get() : collect(),
                'items' => $this->barang($jenis, $oleh),
                'levels' => $sisi->jual() && $jenis->tahap() !== 'kirim' ? ['contacts' => $kontak->whereNotNull('price_level_id')->pluck('price_level_id', 'id'),
                    'prices' => DB::table('item_prices')->get()->groupBy('price_level_id')->map(fn ($p) => $p->mapWithKeys(fn ($h) => [$h->item_id => (string) (float) $h->price]))] : null,
                'rows' => $this->lengkapi($jenis, $baris),
                'source' => $dokumen->order_id ? $dokumen->order()->first() : ($dokumen->quote_id ? $dokumen->quote()->first() : null),
            ],
        };
    }

    private function barang(Jenis $jenis, User $oleh): Collection
    {
        $jual = $jenis->sisi()->jual();
        $beliTerakhir = $jual ? collect() : DB::table('invoice_lines as l')->join('invoices as d', 'd.id', '=', 'l.invoice_id')->where('d.kind', 'purchase')->where('d.status', 'posted')
            ->whereNotNull('l.item_id')->orderBy('l.id')->selectRaw('l.item_id, l.price / l.factor as harga')->get()->pluck('harga', 'item_id');

        return Item::where('is_active', true)->when($jenis->tahap() === 'kirim', fn ($q) => $q->where('kind', 'goods'))->with('units')->orderBy('name')->get()
            ->map(fn (Item $i) => ['id' => $i->id, 'label' => $i->label(), 'unit' => $i->unit, 'units' => $i->units->pluck('name')->all(), 'factors' => $i->units->pluck('factor', 'name')->map(fn ($f) => (float) $f)->all(),
                'goods' => $i->isGoods(), 'price' => $jenis->tahap() === 'kirim' && ! $oleh->can('lihat-hpp') ? '' : (string) (float) ($jual ? $i->sell_price : ($beliTerakhir[$i->id] ?? 0))]);
    }

    /** Tambahkan nama, satuan, dan sisa dari dokumen asal. Berlaku juga untuk isian yang ditolak dan ditampilkan lagi. */
    private function lengkapi(Jenis $jenis, array $baris): array
    {
        $baris = array_values(array_filter($baris, 'is_array'));
        $id = fn (string $kunci) => array_filter(array_column($baris, $kunci), 'is_numeric');
        $pesanan = OrderLine::with('item')->whereIn('id', $id('order_line_id'))->get()->keyBy('id');
        $kiriman = ShipmentLine::with('item')->whereIn('id', $id('shipment_line_id'))->get()->keyBy('id');
        $faktur = InvoiceLine::with('item', 'account')->whereIn('id', $id('invoice_line_id'))->get()->keyBy('id');
        [$sisaPesanan, $sisaKiriman, $sisaFaktur] = [Sisa::pesanan($pesanan->values()), Sisa::kiriman($kiriman->values()), Sisa::barisFaktur($faktur->values())];

        return array_map(function (array $b) use ($pesanan, $kiriman, $faktur, $sisaPesanan, $sisaKiriman, $sisaFaktur) {
            [$asal, $sisa] = match (true) {
                isset($kiriman[$b['shipment_line_id'] ?? 0]) => [$kiriman[$b['shipment_line_id']], $sisaKiriman[$b['shipment_line_id']][0]],
                isset($pesanan[$b['order_line_id'] ?? 0]) => [$pesanan[$b['order_line_id']], $sisaPesanan[$b['order_line_id']]],
                isset($faktur[$b['invoice_line_id'] ?? 0]) => [$faktur[$b['invoice_line_id']], $sisaFaktur[$b['invoice_line_id']][0]],
                default => [null, null],
            };
            $b['saved'] ??= array_key_exists('tax_id', $b) ? '1' : ''; // tarif bawaan hanya untuk baris baru
            $b = array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $b);

            return $asal === null ? $b : ['item_id' => $asal->item_id, 'unit' => $asal->unit, 'locked' => true, 'max' => Kuantitas::desimal(max(0, $sisa)),
                'label' => $asal->item?->label() ?? $asal->description ?? $asal->account?->label(), 'goods' => (bool) $asal->item?->isGoods()] + $b;
        }, $baris);
    }

    /** Faktur kontak ini yang belum lunas, ditambah yang sudah tertulis di draf. */
    private function fakturTerbuka(Sisi $sisi, Model $dokumen, array $baris): Collection
    {
        if (! $dokumen->contact_id) {
            return collect();
        }
        $isi = collect($baris)->filter(fn ($b) => is_array($b))->keyBy('invoice_id');

        $dipotong = Sisa::aktif(DB::table('payment_lines as l')->join('payments as d', 'd.id', '=', 'l.payment_id'), 'd')->where('d.contact_id', $dokumen->contact_id)->groupBy('l.invoice_id')->selectRaw('l.invoice_id, SUM(l.withheld) as n')->pluck('n', 'invoice_id');

        return Sisa::tagihan($sisi)->addSelect('i.tax_total')->where('i.contact_id', $dokumen->contact_id)->orderBy('i.due_date')->orderBy('i.id')->get()
            ->filter(fn ($f) => $f->sisa > 0 || isset($isi[$f->id]))->map(function ($f) use ($isi, $dipotong) {
                $f->sisa = (int) $f->sisa;
                $f->isi = $isi[$f->id]['amount'] ?? '';
                $f->potongan = $isi[$f->id]['discount'] ?? '';
                $f->pph = $isi[$f->id]['withheld'] ?? '';
                $f->dasar = (int) $f->total - (int) $f->tax_total;
                $f->dipotong = (int) ($dipotong[$f->id] ?? 0);

                return $f;
            })->sortBy(fn ($f) => isset($isi[$f->id]) ? 0 : 1)->values(); // yang dipilih diisi lebih dulu
    }

    private function saldoTersedia(Sisi $sisi, Model $dokumen, array $baris): Collection
    {
        if (! $dokumen->contact_id) {
            return collect();
        }
        $isi = collect($baris)->filter(fn ($b) => is_array($b))->keyBy(fn ($b) => ($b['payment_id'] ?? null) ? 'payment-'.$b['payment_id'] : 'trade_return-'.($b['trade_return_id'] ?? ''));

        return Sisa::saldo($sisi, $dokumen->contact_id)->filter(fn ($s) => $s->sisa > 0 || isset($isi["{$s->jenis}-{$s->id}"]))
            ->each(fn ($s) => $s->isi = $isi["{$s->jenis}-{$s->id}"]['amount'] ?? '')->values();
    }

    private function akunBaris(Sisi $sisi): Builder
    {
        return Account::selectable()->whereIn('group', $sisi->jual() ? ['pendapatan', 'pendapatan_lain'] : ['hpp', 'beban', 'beban_lain', 'aset_lancar', 'aset_tetap', 'aset_lain']);
    }

    // ---------------------------------------------------------------- isian

    /** @return array{0: array, 1: array} kepala dan baris, siap disimpan */
    public function isian(Jenis $jenis, Request $request, User $oleh): array
    {
        return match ($jenis->tahap()) {
            'pesanan', 'kirim', 'faktur' => $request->boolean('is_opening') && $jenis->tahap() === 'faktur' ? $this->isianFakturAwal($jenis, $request) : $this->isianBarang($jenis, $request, $oleh),
            'retur' => $this->isianRetur($jenis, $request),
            'bayar' => $this->isianBayar($jenis, $request),
            'saldo', 'kembali' => $this->isianSaldo($jenis, $request),
        };
    }

    private function tanggal(): array
    {
        return ['required', 'date_format:Y-m-d', 'after:1999-12-31', 'before:'.today()->addYear()->toDateString()];
    }

    private function kontak(Sisi $sisi): array
    {
        return ['contact_id' => ['required', 'integer', Rule::exists('contacts', 'id')->where($sisi->kolomKontak(), true)->where('is_active', true)]];
    }

    private function gudang(bool $wajib): array
    {
        return ['warehouse_id' => [$wajib ? 'required' : 'nullable', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true)]];
    }

    private function isianBarang(Jenis $jenis, Request $request, User $oleh): array
    {
        $tahap = $jenis->tahap();
        $berharga = $tahap !== 'kirim';
        $lines = $request->input('lines');
        if (is_array($lines)) {
            // Baris dari dokumen asal yang jumlahnya dikosongkan berarti tidak ikut kali ini.
            $lines = array_values(array_filter($lines, fn ($l) => is_array($l) && (filled($l['qty'] ?? null) && (float) (is_string($l['qty']) ? $l['qty'] : 0) > 0
                || (blank($l['order_line_id'] ?? null) && blank($l['shipment_line_id'] ?? null) && (filled($l['item_id'] ?? null) || filled($l['account_id'] ?? null))))));
        }
        $request->merge(['lines' => $lines]);

        $data = $request->validate([
            'date' => $this->tanggal(), 'memo' => 'nullable|string|max:500', 'lines' => 'required|array|max:500',
            'lines.*.order_line_id' => 'nullable|integer|distinct', 'lines.*.shipment_line_id' => 'nullable|integer|distinct',
            'lines.*.item_id' => 'nullable|integer', 'lines.*.account_id' => 'nullable|integer', 'lines.*.description' => 'nullable|string|max:300', 'lines.*.unit' => 'nullable|string|max:20',
            'lines.*.qty' => ['required', ...array_slice(self::JUMLAH, 1)], 'lines.*.price' => self::HARGA, 'lines.*.discount' => 'nullable|string|max:20', 'discount' => 'nullable|string|max:20',
            'lines.*.tax_id' => ['nullable', 'integer', Rule::exists('taxes', 'id')], 'price_includes_tax' => 'nullable|boolean',
        ] + $this->kontak($jenis->sisi()) + match ($tahap) {
            'pesanan' => ['due_date' => 'nullable|date_format:Y-m-d', 'quote_id' => 'nullable|integer'],
            'kirim' => ['order_id' => 'nullable|integer', 'reference' => 'nullable|string|max:100'] + $this->gudang(true),
            default => ['order_id' => 'nullable|integer', 'reference' => 'nullable|string|max:100', 'due_date' => 'nullable|date_format:Y-m-d|after_or_equal:date'] + $this->gudang(false),
        }, ['lines.required' => 'Isi minimal satu barang.', 'lines.*.qty.required' => 'Isi jumlahnya.', 'due_date.after_or_equal' => 'Jatuh tempo tidak boleh sebelum tanggal faktur.']);

        $kepala = collect($data)->only('date', 'memo', 'contact_id', 'due_date', 'reference', 'warehouse_id')->all();
        $kepala += $this->asalKepala($jenis, $data);
        if ($tahap === 'kirim' && ! $jenis->sisi()->jual() && empty($kepala['order_id']) && ! $oleh->can('lihat-hpp')) {
            throw ValidationException::withMessages(['lines' => 'Penerimaan tanpa pesanan perlu harga, jadi hanya bisa dibuat keuangan atau admin. Pilih pesanannya.']);
        }

        $baris = $this->barisBarang($jenis, $data['lines'], $kepala, $berharga);
        if (! $berharga) {
            return [$kepala, $baris];
        }
        $diskon = $this->diskon($data['discount'] ?? null, 'discount');
        $termasuk = Ppn::aktif() && $request->boolean('price_includes_tax');
        [$baris, $jumlah] = Nilai::hitung($baris, $diskon, $termasuk, Tax::whereIn('id', array_filter(array_column($baris, 'tax_id')))->get());
        if ($jumlah['total'] > config('akses.uang_maksimal')) {
            throw ValidationException::withMessages(['lines' => 'Totalnya terlalu besar. Periksa kembali angkanya.']);
        }
        if ($tahap === 'faktur') {
            $kepala['is_opening'] = false;
            $kepala['due_date'] ??= CarbonImmutable::parse($data['date'])->addDays(Contact::findOrFail($data['contact_id'])->terms)->toDateString();
        }

        return [$kepala + $jumlah + ['discount' => $diskon, 'price_includes_tax' => $termasuk], $baris];
    }

    /** Asal di kepala dokumen harus ada, berlaku, dan milik kontak yang sama. */
    private function asalKepala(Jenis $jenis, array $data): array
    {
        [$kunci, $kelas] = $jenis->tahap() === 'pesanan' ? ['quote_id', SalesQuote::class] : ['order_id', Jenis::dari($jenis->sisi(), 'pesanan')->model()];
        if (empty($data[$kunci])) {
            return [$kunci => null];
        }
        $asal = $kelas::posted()->find($data[$kunci]);
        if (! $asal || $asal->contact_id !== (int) $data['contact_id']) {
            throw ValidationException::withMessages(['contact_id' => 'Dokumen asalnya milik kontak lain atau sudah batal.']);
        }

        return [$kunci => $asal->id];
    }

    private function barisBarang(Jenis $jenis, array $lines, array $kepala, bool $berharga): array
    {
        $gagal = fn (int $i, string $kolom, string $pesan) => throw ValidationException::withMessages(["lines.$i.$kolom" => $pesan]);
        $sisi = $jenis->sisi();
        $barang = Item::with('units')->whereIn('id', array_filter(array_column($lines, 'item_id')))->get()->keyBy('id');
        $pesanan = OrderLine::with('item')->whereIn('id', array_filter(array_column($lines, 'order_line_id')))->get()->keyBy('id');
        $kiriman = ShipmentLine::with('item')->whereIn('id', array_filter(array_column($lines, 'shipment_line_id')))
            ->whereIn('shipment_id', Jenis::dari($sisi, 'kirim')->model()::posted()->where('contact_id', $kepala['contact_id'])->select('id'))->get()->keyBy('id');

        $ppn = Ppn::aktif();
        $hasil = [];
        foreach ($lines as $i => $l) {
            $asal = null;
            $isi = ['description' => $l['description'] ?? null];
            if ($jenis->tahap() !== 'pesanan' && ! empty($l['order_line_id'])) {
                $asal = $pesanan[$l['order_line_id']] ?? null;
                if (! $asal || $asal->order_id !== ($kepala['order_id'] ?? null)) {
                    $gagal($i, 'qty', 'Baris ini bukan dari pesanan yang dipilih.');
                }
                $isi['order_line_id'] = $asal->id;
            } elseif ($jenis->tahap() === 'faktur' && ! empty($l['shipment_line_id'])) {
                $asal = $kiriman[$l['shipment_line_id']] ?? $gagal($i, 'qty', 'Baris ini bukan dari pengiriman kontak ini.');
                $isi['shipment_line_id'] = $asal->id;
            }

            if ($asal) {
                $isi += ['item_id' => $asal->item_id, 'unit' => $asal->unit, 'factor' => $asal->factor];
            } elseif ($jenis->tahap() === 'faktur' && ! empty($l['account_id'])) {
                if (! $this->akunBaris($sisi)->whereKey($l['account_id'])->exists()) {
                    $gagal($i, 'account_id', 'Akun ini tidak bisa dipakai di sini.');
                }
                if (blank($isi['description'])) {
                    $gagal($i, 'description', 'Isi keterangan untuk baris tanpa barang.');
                }
                $isi += ['account_id' => (int) $l['account_id'], 'unit' => $l['unit'] ?? null, 'factor' => '1'];
            } else {
                $b = $barang[$l['item_id'] ?? 0] ?? $gagal($i, 'item_id', 'Pilih barangnya.');
                if (! $b->is_active || ($jenis->tahap() === 'kirim' && ! $b->isGoods())) {
                    $gagal($i, 'item_id', $b->is_active ? "{$b->name} adalah jasa, jadi tidak dikirim." : "{$b->name} sudah nonaktif.");
                }
                $satuan = filled($l['unit'] ?? null) ? $l['unit'] : $b->unit;
                $faktor = $satuan === $b->unit ? '1' : ($b->units->firstWhere('name', $satuan)?->factor ?? $gagal($i, 'unit', "{$b->name} tidak punya satuan {$satuan}."));
                $isi += ['item_id' => $b->id, 'unit' => $satuan, 'factor' => $faktor];
                if (! $berharga && ! $sisi->jual()) {
                    $isi['price'] = $l['price'] ?? $gagal($i, 'price', 'Isi perkiraan harganya.');
                }
            }

            $isi['qty'] = $l['qty'];
            $isi['base_qty'] = Kuantitas::dasar($l['qty'], $isi['factor']);
            if (Kuantitas::int($isi['base_qty']) <= 0) {
                $gagal($i, 'qty', 'Jumlah harus lebih dari nol.');
            }
            if ($berharga) {
                $isi['price'] = $l['price'] ?? $gagal($i, 'price', 'Isi harganya.');
                $isi['discount'] = $this->diskon($l['discount'] ?? null, "lines.$i.discount");
                $isi['tax_id'] = $ppn ? ($l['tax_id'] ?? null) : null;
            }
            if (isset($isi['price']) && bccomp(Kuantitas::harga($l['qty'], $isi['price']), (string) config('akses.uang_maksimal')) > 0) {
                $gagal($i, 'price', 'Nilainya terlalu besar. Periksa kembali harganya.');
            }
            $hasil[] = $isi;
        }

        return $hasil;
    }

    private function diskon(?string $teks, string $isian): ?string
    {
        if (blank($teks)) {
            return null;
        }

        return Nilai::bacaDiskon($teks) ?? throw ValidationException::withMessages([$isian => 'Tulis diskon sebagai persen, misalnya 10%, atau rupiah, misalnya 5.000.']);
    }

    /** Piutang atau utang yang sudah ada sebelum pembukuan dimulai. */
    private function isianFakturAwal(Jenis $jenis, Request $request): array
    {
        $data = $request->validate($this->kontak($jenis->sisi()) + ['reference' => 'required|string|max:100', 'due_date' => 'required|date_format:Y-m-d', 'memo' => 'nullable|string|max:500',
            'amount' => 'required|integer|min:1|max:'.config('akses.uang_maksimal')], ['reference.required' => 'Isi nomor faktur aslinya.']);
        $nilai = (int) $data['amount'];

        return [['contact_id' => $data['contact_id'], 'date' => $this->sebelumMulai(), 'due_date' => $data['due_date'], 'reference' => $data['reference'], 'memo' => $data['memo'] ?? 'Saldo awal', 'is_opening' => true,
            'order_id' => null, 'warehouse_id' => null, 'discount' => null, 'subtotal' => $nilai, 'discount_amount' => 0, 'tax_total' => 0, 'price_includes_tax' => false, 'total' => $nilai],
            [['account_id' => Account::system('opening_equity')->id, 'description' => 'Saldo awal faktur '.$data['reference'], 'qty' => '1', 'base_qty' => '1', 'price' => (string) $nilai, 'amount' => $nilai, 'net' => $nilai]]];
    }

    private function sebelumMulai(): string
    {
        return (Setting::startDate() ?? throw ValidationException::withMessages(['lines' => 'Atur dulu tanggal mulai pembukuan di Perusahaan.']))->subDay()->toDateString();
    }

    private function isianRetur(Jenis $jenis, Request $request): array
    {
        $lines = $request->input('lines');
        $request->merge(['lines' => is_array($lines) ? array_values(array_filter($lines, fn ($l) => is_array($l) && filled($l['qty'] ?? null) && (float) (is_string($l['qty']) ? $l['qty'] : 0) > 0)) : null]);
        $data = $request->validate(['date' => $this->tanggal(), 'memo' => 'nullable|string|max:500', 'invoice_id' => 'nullable|integer', 'shipment_id' => 'nullable|required_without:invoice_id|integer', 'lines' => 'required|array|max:500',
            'lines.*.invoice_line_id' => 'nullable|integer|distinct', 'lines.*.shipment_line_id' => 'nullable|integer|distinct', 'lines.*.qty' => ['required', ...array_slice(self::JUMLAH, 1)]] + $this->gudang(false),
            ['lines.required' => 'Isi jumlah yang diretur, minimal satu baris.', 'shipment_id.required_without' => 'Mulai retur dari halaman faktur atau pengirimannya.']);

        [$kunci, $tahap] = ! empty($data['invoice_id']) ? ['invoice', 'faktur'] : ['shipment', 'kirim'];
        $asal = Jenis::dari($jenis->sisi(), $tahap)->model()::posted()->with('lines')->find($data[$kunci.'_id']) ?? throw ValidationException::withMessages(['lines' => 'Dokumen asalnya sudah batal.']);
        $baris = [];
        foreach ($data['lines'] as $i => $l) {
            $b = $asal->lines->firstWhere('id', (int) ($l[$kunci.'_line_id'] ?? 0)) ?? throw ValidationException::withMessages(["lines.$i.qty" => 'Baris ini bukan dari dokumen asalnya.']);
            $baris[] = [$kunci.'_line_id' => $b->id, 'item_id' => $b->item_id, 'description' => $b->description, 'unit' => $b->unit, 'factor' => $b->factor, 'qty' => $l['qty'], 'base_qty' => Kuantitas::dasar($l['qty'], $b->factor)];
        }

        return [['date' => $data['date'], 'memo' => $data['memo'] ?? null, 'warehouse_id' => $data['warehouse_id'] ?? null, 'contact_id' => $asal->contact_id,
            'invoice_id' => $kunci === 'invoice' ? $asal->id : null, 'shipment_id' => $kunci === 'shipment' ? $asal->id : null], $baris];
    }

    private function isianBayar(Jenis $jenis, Request $request): array
    {
        $awal = $request->boolean('is_opening');
        $uang = 'integer|max:'.config('akses.uang_maksimal').'|min:';
        $lines = $request->input('lines');
        $request->merge(['lines' => is_array($lines) && ! $awal ? array_values(array_filter($lines, fn ($l) => is_array($l) && ((int) ($l['amount'] ?? 0) > 0 || (int) ($l['discount'] ?? 0) > 0 || (int) ($l['withheld'] ?? 0) > 0))) : []]);
        $data = $request->validate($this->kontak($jenis->sisi()) + ['memo' => 'nullable|string|max:500', 'reference' => 'nullable|string|max:100', 'amount' => "required|{$uang}0",
            'discount_account_id' => 'nullable|integer', 'deposit_tax_id' => ['nullable', 'integer', Rule::exists('taxes', 'id')->where('is_active', true)], 'lines' => 'array|max:500', 'lines.*.invoice_id' => 'required|integer|distinct', 'lines.*.amount' => "nullable|{$uang}0", 'lines.*.discount' => "nullable|{$uang}0", 'lines.*.withheld' => "nullable|{$uang}0",
            'withholding_id' => ['nullable', 'integer', Rule::exists('withholdings', 'id')], 'withholding_ref' => 'nullable|string|max:100']
            + ($awal ? [] : ['date' => $this->tanggal(), 'cash_account_id' => 'required|integer']));

        $baris = array_map(fn ($l) => ['invoice_id' => (int) $l['invoice_id'], 'amount' => (int) ($l['amount'] ?? 0), 'discount' => (int) ($l['discount'] ?? 0), 'withheld' => empty($data['withholding_id']) ? 0 : (int) ($l['withheld'] ?? 0)], $data['lines']);
        $dibagi = array_sum(array_column($baris, 'amount'));
        $potongan = array_sum(array_column($baris, 'discount'));
        $pph = array_sum(array_column($baris, 'withheld'));
        $pesan = match (true) {
            (int) $data['amount'] === 0 && $potongan === 0 && $pph === 0 => ['amount', 'Isi jumlah uangnya.'],
            $dibagi > (int) $data['amount'] => ['amount', 'Jumlah yang dibagikan ke faktur melebihi uangnya.'],
            ! $awal && ! Account::cash()->where('is_active', true)->whereKey($data['cash_account_id'])->exists() => ['cash_account_id', 'Pilih rekening kas atau bank yang aktif.'],
            $potongan > 0 && ! Account::selectable()->whereIn('group', Account::groupsOf('pendapatan', 'beban'))->whereKey($data['discount_account_id'] ?? 0)->exists() => ['discount_account_id', 'Pilih akun untuk potongan.'],
            Jenis::dari($jenis->sisi(), 'faktur')->model()::posted()->where('contact_id', $data['contact_id'])->whereIn('id', array_column($baris, 'invoice_id'))->count() !== count($baris) => ['lines', 'Ada faktur yang bukan milik kontak ini.'],
            default => null,
        };
        if ($pesan) {
            throw ValidationException::withMessages([$pesan[0] => $pesan[1]]);
        }

        return [['contact_id' => $data['contact_id'], 'date' => $awal ? $this->sebelumMulai() : $data['date'], 'memo' => $data['memo'] ?? ($awal ? 'Saldo awal uang muka' : null), 'reference' => $data['reference'] ?? null, 'is_opening' => $awal,
            'cash_account_id' => $awal ? null : $data['cash_account_id'], 'amount' => (int) $data['amount'], 'deposit' => (int) $data['amount'] - $dibagi, 'discount_account_id' => $potongan > 0 ? $data['discount_account_id'] : null,
            'withholding_id' => $pph > 0 ? $data['withholding_id'] : null, 'withheld' => $pph, 'withholding_ref' => $pph > 0 ? ($data['withholding_ref'] ?? null) : null,
            'deposit_tax_id' => ! $awal && (int) $data['amount'] > $dibagi && Ppn::aktif() && Ppn::pengaturan()['uang_muka'] ? ($data['deposit_tax_id'] ?? null) : null], $baris];
    }

    private function isianSaldo(Jenis $jenis, Request $request): array
    {
        $lines = $request->input('lines');
        $request->merge(['lines' => is_array($lines) ? array_values(array_filter($lines, fn ($l) => is_array($l) && (int) ($l['amount'] ?? 0) > 0)) : null]);
        $saldo = $jenis->tahap() === 'saldo';
        $data = $request->validate(['date' => $this->tanggal(), 'memo' => 'nullable|string|max:500', 'lines' => 'required|array|max:200', 'lines.*.payment_id' => 'nullable|integer|distinct',
            'lines.*.trade_return_id' => 'nullable|integer|distinct', 'lines.*.amount' => 'required|integer|min:1|max:'.config('akses.uang_maksimal')]
            + ($saldo ? ['invoice_id' => 'required|integer'] : ['cash_account_id' => 'required|integer'] + $this->kontak($jenis->sisi())), ['lines.required' => 'Isi jumlah saldo yang dipakai.']);

        $kepala = ['date' => $data['date'], 'memo' => $data['memo'] ?? null];
        if ($saldo) {
            $faktur = Jenis::dari($jenis->sisi(), 'faktur')->model()::posted()->find($data['invoice_id']) ?? throw ValidationException::withMessages(['lines' => 'Fakturnya sudah batal.']);
            $kepala += ['invoice_id' => $faktur->id, 'contact_id' => $faktur->contact_id];
        } else {
            if (! Account::cash()->where('is_active', true)->whereKey($data['cash_account_id'])->exists()) {
                throw ValidationException::withMessages(['cash_account_id' => 'Pilih rekening kas atau bank yang aktif.']);
            }
            $kepala += ['cash_account_id' => $data['cash_account_id'], 'contact_id' => (int) $data['contact_id']];
        }

        $tersedia = Sisa::saldo($jenis->sisi(), $kepala['contact_id'])->keyBy(fn ($s) => "{$s->jenis}-{$s->id}");
        $baris = [];
        foreach ($data['lines'] as $l) {
            $kunci = ! empty($l['payment_id']) ? 'payment' : 'trade_return';
            if (! isset($tersedia["$kunci-".($l[$kunci.'_id'] ?? '')])) {
                throw ValidationException::withMessages(['lines' => 'Ada saldo yang bukan milik kontak ini.']);
            }
            $baris[] = [$kunci.'_id' => (int) $l[$kunci.'_id'], 'amount' => (int) $l['amount']];
        }

        return [$kepala + ['total' => array_sum(array_column($baris, 'amount'))], $baris];
    }
}
