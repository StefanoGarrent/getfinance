<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Asset;
use App\Models\AssetDisposal;
use App\Models\CashCategory;
use App\Models\CashEntry;
use App\Models\Item;
use App\Models\Jenis;
use App\Models\Reimbursement;
use App\Models\Setting;
use App\Models\StockAdjustment;
use App\Models\StockAdjustmentLine;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Kuantitas;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Memeriksa isian formulir tiap jenis dokumen dan menyimpannya sebagai draf. */
class FormulirDokumen
{
    private const PESAN_KAS = ['lines.required' => 'Isi minimal satu keperluan dan jumlahnya.', 'lines.*.account_id.required' => 'Pilih uangnya untuk apa.', 'lines.*.amount.required' => 'Isi jumlahnya.'];

    public function __construct(private FormulirDagang $dagang) {}

    public function simpan(Jenis $jenis, Request $request, User $oleh, ?int $id = null): Model
    {
        [$kepala, $baris] = match (true) {
            $jenis->sisi() !== null => $this->dagang->isian($jenis, $request, $oleh),
            $jenis->berstok() => $this->isianStok($jenis, $request, $oleh, $id),
            default => $this->isian($jenis, $request),
        };

        return DB::transaction(function () use ($jenis, $kepala, $baris, $oleh, $id) {
            $kelas = $jenis->model();
            $dokumen = $id ? $kelas::lockForUpdate()->findOrFail($id) : new $kelas(['created_by' => $oleh->id, 'status' => 'draft']);
            if (! $dokumen->isDraft()) {
                throw ValidationException::withMessages(['dokumen' => 'Hanya draf yang bisa diedit. Batalkan lalu salin dokumen ini.']);
            }
            $dokumen->fill($kepala)->save();
            if ($baris !== null) {
                $dokumen->lines()->delete();
                $dokumen->lines()->createMany($baris);
            }

            return $dokumen;
        });
    }

    /** Data pilihan untuk formulir. */
    public function pilihan(Jenis $jenis, ?Model $dokumen = null): array
    {
        return match ($jenis) {
            Jenis::Jurnal => ['accounts' => Account::selectable()->get()],
            Jenis::Kas, Jenis::Reimburse => ['accounts' => Account::selectable()->where('group', '!=', 'kas_bank')->get(), 'cashAccounts' => Account::cash()->where('is_active', true)->get(), 'payable' => Account::system('reimburse'),
                'categories' => CashCategory::where('direction', $jenis === Jenis::Kas && $dokumen?->masuk() ? 'in' : 'out')->where('is_active', true)->orderBy('id')->get(),
                'parties' => CashEntry::whereNotNull('party')->latest('id')->limit(300)->pluck('party')->concat(Reimbursement::latest('id')->limit(300)->pluck('party'))->unique()->take(80)->values()],
            Jenis::Transfer => ['cashAccounts' => Account::cash()->where('is_active', true)->get(), 'feeAccounts' => Account::selectable()->whereIn('group', ['beban', 'beban_lain'])->get()],
            Jenis::SaldoAwal => ['accounts' => $this->akunSaldoAwal(), 'startDate' => Setting::startDate()],
            Jenis::Aset => ['accounts' => Account::selectable()->get(), 'offsets' => $this->akunPerolehan()->get()],
            Jenis::Penyusutan => ['month' => $bulan = $dokumen?->exists ? $dokumen->date : AsetTetap::berikutnya(), 'plan' => $bulan ? AsetTetap::hitung($bulan) : collect()],
            Jenis::Pelepasan => ['cashAccounts' => Account::cash()->where('is_active', true)->get(), 'accounts' => $this->akunHasilAset()->get(), 'assets' => Asset::posted()->whereNotIn('id', AssetDisposal::posted()->select('asset_id'))->orderBy('name')->get()],
            default => [
                'warehouses' => Warehouse::active()->get(),
                'items' => Item::stocked()->with('units')->get()->map(fn (Item $i) => ['id' => $i->id, 'label' => $i->label(), 'unit' => $i->unit, 'units' => $i->units->pluck('name')->all()]),
                'levels' => DB::table('stock_levels')->where('qty', '>', 0)->get()->groupBy('warehouse_id')->map(fn ($r) => $r->mapWithKeys(fn ($l) => [$l->item_id => Kuantitas::teks(Kuantitas::int($l->qty))])),
                'accounts' => $jenis === Jenis::Penyesuaian ? $this->akunPenyesuaian()->get() : collect(),
                'startDate' => Setting::startDate(),
            ],
        };
    }

    /** @return array{0: array, 1: ?array} */
    private function isian(Jenis $jenis, Request $request): array
    {
        $uang = 'integer|max:'.config('akses.uang_maksimal').'|min:';
        $umum = ['memo' => 'nullable|string|max:500'];
        $tanggal = ['date' => 'required|date_format:Y-m-d|after:1999-12-31|before:'.today()->addYear()->toDateString()];
        $this->pilihanKeperluan($request);
        $this->bersihkanBaris($request);
        $akun = fn (Builder $q, mixed $id, string $isian, string $pesan) => $id && $q->whereKey($id)->exists() ? (int) $id : throw ValidationException::withMessages([$isian => $pesan]);

        switch ($jenis) {
            case Jenis::Jurnal:
                $data = $request->validate($umum + $tanggal + [
                    'lines' => 'required|array|max:200', 'lines.*.account_id' => 'required|integer',
                    'lines.*.debit' => "nullable|{$uang}0", 'lines.*.credit' => "nullable|{$uang}0", 'lines.*.memo' => 'nullable|string|max:300',
                ]);
                $this->akunSah($data['lines'], Account::selectable()->pluck('id'));

                return [['date' => $data['date'], 'memo' => $data['memo'] ?? null], $this->satuSisi($data['lines'])];

            case Jenis::Kas:
                $data = $request->validate($umum + $tanggal + [
                    'direction' => 'required|in:in,out', 'cash_account_id' => 'required|integer', 'party' => 'nullable|string|max:200',
                    'lines' => 'required|array|max:200', 'lines.*.account_id' => 'required|integer',
                    'lines.*.amount' => "required|{$uang}1", 'lines.*.memo' => 'nullable|string|max:300', 'lines.*.cash_category_id' => 'nullable|integer',
                ], self::PESAN_KAS);
                $this->rekeningSah($data, 'cash_account_id');
                $this->akunSah($data['lines'], Account::selectable()->where('group', '!=', 'kas_bank')->pluck('id'));
                $total = array_sum(array_map('intval', array_column($data['lines'], 'amount')));
                $this->tidakBerlebihan($total);

                return [collect($data)->only('date', 'memo', 'direction', 'cash_account_id', 'party')->all() + ['total' => $total],
                    $this->barisKas($data['lines'])];

            case Jenis::Reimburse:
                $data = $request->validate($umum + $tanggal + ['party' => 'required|string|max:200', 'lines' => 'required|array|max:200', 'lines.*.account_id' => 'required|integer', 'lines.*.amount' => "required|{$uang}1",
                    'lines.*.memo' => 'nullable|string|max:300', 'lines.*.cash_category_id' => 'nullable|integer'], self::PESAN_KAS + ['party.required' => 'Isi siapa yang menalangi.']);
                $this->akunSah($data['lines'], Account::selectable()->where('group', '!=', 'kas_bank')->pluck('id'));
                $total = array_sum(array_map('intval', array_column($data['lines'], 'amount')));
                $this->tidakBerlebihan($total);

                return [collect($data)->only('date', 'memo', 'party')->all() + ['total' => $total], $this->barisKas($data['lines'])];

            case Jenis::Transfer:
                $data = $request->validate($umum + $tanggal + [
                    'from_id' => 'required|integer', 'to_id' => 'required|integer|different:from_id', 'amount' => "required|{$uang}1",
                    'fee' => "nullable|{$uang}0", 'fee_account_id' => 'nullable|integer',
                ], ['to_id.different' => 'Rekening tujuan harus berbeda dari rekening asal.']);
                $this->rekeningSah($data, 'from_id');
                $this->rekeningSah($data, 'to_id');
                $data['fee'] = (int) ($data['fee'] ?? 0);
                if ($data['fee'] > 0 && ! Account::selectable()->whereIn('group', ['beban', 'beban_lain'])->whereKey($data['fee_account_id'] ?? 0)->exists()) {
                    throw ValidationException::withMessages(['fee_account_id' => 'Pilih akun untuk biaya transfer.']);
                }
                $data['fee_account_id'] = $data['fee'] > 0 ? $data['fee_account_id'] : null;

                return [$data, null];

            case Jenis::Aset:
                $lama = $request->input('mode') === 'lama';
                $data = $request->validate($umum + ['mode' => 'required|in:baru,lama', 'name' => 'required|string|max:200', 'location' => 'nullable|string|max:150', 'acquired_on' => 'required|date_format:Y-m-d|after:1949-12-31|before_or_equal:today',
                    'cost' => "required|{$uang}1", 'salvage' => "nullable|{$uang}0", 'opening_accumulated' => "nullable|{$uang}0", 'life_months' => 'required|integer|min:0|max:1200', 'starts_on' => 'nullable|date_format:Y-m',
                    'asset_account_id' => 'required|integer', 'offset_account_id' => 'nullable|integer', 'expense_account_id' => 'nullable|integer', 'accumulated_account_id' => 'nullable|integer'],
                    ['life_months.required' => 'Isi umurnya. Tulis 0 jika tidak disusutkan.', 'acquired_on.before_or_equal' => 'Tanggal diperoleh tidak boleh sesudah hari ini.']);
                $tetap = fn () => Account::selectable()->where('group', 'aset_tetap');
                $susut = (int) $data['life_months'] > 0;
                $awal = $lama ? (int) ($data['opening_accumulated'] ?? 0) : 0;
                $sisa = $susut ? (int) ($data['salvage'] ?? 0) : 0;
                if ($sisa + $awal > (int) $data['cost']) {
                    throw ValidationException::withMessages([$awal ? 'opening_accumulated' : 'salvage' => 'Nilai sisa dan akumulasi tidak boleh melebihi harga perolehan.']);
                }
                $mulai = $susut ? ($data['starts_on'] ?? substr($data['acquired_on'], 0, 7)).'-01' : null;
                if ($mulai && $mulai < substr($data['acquired_on'], 0, 7).'-01') {
                    throw ValidationException::withMessages(['starts_on' => 'Tidak boleh sebelum bulan aset diperoleh.']);
                }
                $aset = $akun($tetap(), $data['asset_account_id'], 'asset_account_id', 'Pilih akun aset tetap.');
                $akumulasi = $susut || $awal ? $akun($tetap()->whereKeyNot($aset), $data['accumulated_account_id'] ?? null, 'accumulated_account_id', 'Pilih akun akumulasi, berbeda dari akun asetnya.') : null;

                return [collect($data)->only('memo', 'name', 'location', 'acquired_on')->all() + [
                    // Aset lama didaftarkan hari ini, supaya bisa dicatat walau bulan perolehannya sudah ditutup.
                    'date' => $lama ? today()->toDateString() : $data['acquired_on'], 'cost' => (int) $data['cost'], 'salvage' => $sisa, 'opening_accumulated' => $awal, 'life_months' => (int) $data['life_months'], 'starts_on' => $mulai,
                    'asset_account_id' => $aset, 'accumulated_account_id' => $akumulasi,
                    'expense_account_id' => $susut ? $akun(Account::selectable()->whereIn('group', ['beban', 'hpp', 'beban_lain']), $data['expense_account_id'] ?? null, 'expense_account_id', 'Pilih akun beban penyusutan.') : null,
                    'offset_account_id' => $lama ? null : $akun($this->akunPerolehan(), $data['offset_account_id'] ?? null, 'offset_account_id', 'Pilih rekening atau akun yang membayarnya.'),
                ], null];

            case Jenis::Penyusutan:
                $data = $request->validate($umum + ['month' => 'required|date_format:Y-m']);
                $bulan = CarbonImmutable::createFromFormat('!Y-m', $data['month'])->endOfMonth()->startOfDay();
                if ($bulan->gt(today())) {
                    throw ValidationException::withMessages(['month' => 'Penyusutan dicatat setelah bulannya berakhir.']);
                }
                $hitung = AsetTetap::hitung($bulan);

                return [['date' => $bulan->toDateString(), 'memo' => $data['memo'] ?? null, 'total' => (int) $hitung->sum('jumlah')], $hitung->map(fn ($h) => ['asset_id' => $h->aset->id, 'amount' => $h->jumlah])->all()];

            case Jenis::Pelepasan:
                $data = $request->validate($umum + $tanggal + ['asset_id' => ['required', 'integer', Rule::exists('assets', 'id')->where('status', 'posted')], 'proceeds' => "nullable|{$uang}0", 'cash_account_id' => 'nullable|integer', 'result_account_id' => 'required|integer']);
                $jual = (int) ($data['proceeds'] ?? 0);

                return [collect($data)->only('date', 'memo', 'asset_id')->all() + ['proceeds' => $jual, 'cash_account_id' => $jual ? $akun(Account::cash()->where('is_active', true), $data['cash_account_id'] ?? null, 'cash_account_id', 'Pilih rekening yang menerima uangnya.') : null,
                    'result_account_id' => $akun($this->akunHasilAset(), $data['result_account_id'], 'result_account_id', 'Akun ini tidak bisa dipakai di sini.')], null];

            case Jenis::SaldoAwal:
                $mulai = Setting::startDate() ?? throw ValidationException::withMessages(['lines' => 'Atur dulu tanggal mulai pembukuan di Perusahaan.']);
                $data = $request->validate($umum + [
                    'lines' => 'required|array|max:1000', 'lines.*.account_id' => 'required|integer|distinct',
                    'lines.*.debit' => "nullable|{$uang}0", 'lines.*.credit' => "nullable|{$uang}0",
                ], ['lines.required' => 'Isi minimal satu saldo.']);
                $this->akunSah($data['lines'], $this->akunSaldoAwal()->pluck('id'));

                return [['date' => $mulai->subDay()->toDateString(), 'memo' => $data['memo'] ?? 'Saldo awal'],
                    array_map(fn ($l) => collect($l)->except('memo')->all(), $this->satuSisi($data['lines']))];
        }
    }

    /** @return array{0: array, 1: array} */
    private function isianStok(Jenis $jenis, Request $request, User $oleh, ?int $id): array
    {
        $mulai = Setting::startDate() ?? throw ValidationException::withMessages(['lines' => 'Atur dulu tanggal mulai pembukuan di Perusahaan.']);
        $baris = $request->input('lines');
        if (is_array($baris)) {
            // Di opname, barang yang belum dihitung dibiarkan kosong dan tidak ikut disimpan.
            $request->merge(['lines' => array_values(array_filter($baris, fn ($l) => is_array($l) && (filled($l['qty'] ?? null) || ($jenis !== Jenis::Opname && filled($l['item_id'] ?? null)))))]);
        }

        $gudang = fn (string $aturan = '') => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true), ...array_filter([$aturan])];
        $berharga = $jenis === Jenis::StokAwal || ($jenis === Jenis::Penyesuaian && $request->input('direction') === 'in');
        $data = $request->validate([
            'memo' => 'nullable|string|max:500',
            'lines' => 'required|array|max:1000',
            'lines.*.item_id' => ['required', 'integer', ...($jenis === Jenis::PindahGudang || $jenis === Jenis::Penyesuaian ? [] : ['distinct'])],
            'lines.*.unit' => 'nullable|string|max:20',
            'lines.*.qty' => ['required', 'string', 'regex:/^\d{1,9}(\.\d{1,4})?$/'],
            'lines.*.unit_cost' => [$jenis === Jenis::StokAwal ? 'required' : 'nullable', 'string', 'regex:/^\d{1,13}(\.\d{1,4})?$/'],
        ] + ($jenis === Jenis::StokAwal ? [] : ['date' => 'required|date_format:Y-m-d|after:1999-12-31|before:'.today()->addYear()->toDateString()])
          + ($jenis === Jenis::PindahGudang ? ['from_warehouse_id' => $gudang(), 'to_warehouse_id' => $gudang('different:from_warehouse_id')] : ['warehouse_id' => $gudang()])
          + ($jenis === Jenis::Penyesuaian ? ['direction' => 'required|in:in,out', 'account_id' => 'nullable|integer'] : []),
            ['lines.required' => 'Isi minimal satu barang.', 'lines.*.item_id.required' => 'Pilih barangnya.', 'lines.*.item_id.distinct' => 'Barang yang sama ditulis dua kali.',
                'lines.*.qty.required' => 'Isi jumlahnya.', 'lines.*.unit_cost.required' => 'Isi harga satuannya.', 'to_warehouse_id.different' => 'Gudang tujuan harus berbeda dari gudang asal.']);

        $barang = Item::stocked()->with('units')->whereIn('id', array_column($data['lines'], 'item_id'))->get()->keyBy('id');
        $lihatHpp = $oleh->can('lihat-hpp');
        $hargaLama = ! $lihatHpp && $id ? StockAdjustmentLine::where('stock_adjustment_id', $id)->pluck('unit_cost', 'item_id') : collect();
        $hasil = [];
        foreach ($data['lines'] as $i => $l) {
            $b = $barang[$l['item_id']] ?? throw ValidationException::withMessages(["lines.$i.item_id" => 'Barang ini tidak bisa dipakai di sini.']);
            $satuan = $jenis === Jenis::Opname || blank($l['unit'] ?? null) ? $b->unit : $l['unit'];
            $faktor = $satuan === $b->unit ? '1' : $b->units->firstWhere('name', $satuan)?->factor;
            if ($faktor === null) {
                throw ValidationException::withMessages(["lines.$i.unit" => "{$b->name} tidak punya satuan {$satuan}."]);
            }
            $dasar = Kuantitas::dasar($l['qty'], $faktor);
            if ($jenis !== Jenis::Opname && Kuantitas::int($dasar) <= 0) {
                throw ValidationException::withMessages(["lines.$i.qty" => 'Jumlah harus lebih dari nol.']);
            }
            if (Kuantitas::int($dasar) > 999_999_999 * Kuantitas::SATU) {
                throw ValidationException::withMessages(["lines.$i.qty" => 'Jumlahnya terlalu besar. Periksa kembali.']);
            }
            // Peran yang tidak melihat HPP tidak bisa mengisi harga; harga yang sudah diisi keuangan dipertahankan.
            $harga = ! $berharga ? null : ($lihatHpp ? ($l['unit_cost'] ?? null) : ($hargaLama[$b->id] ?? null));
            if ($harga !== null && bccomp(Kuantitas::harga($l['qty'], $harga), (string) config('akses.uang_maksimal')) > 0) {
                throw ValidationException::withMessages(["lines.$i.unit_cost" => 'Nilainya terlalu besar. Periksa kembali harganya.']);
            }
            $hasil[] = ['item_id' => $b->id, 'unit' => $satuan, 'factor' => $faktor, 'qty' => $l['qty'], 'base_qty' => $dasar, 'unit_cost' => $harga];
        }

        $kepala = collect($data)->except('lines', 'account_id')->all();
        if ($jenis === Jenis::StokAwal) {
            $kepala['date'] = $mulai->subDay()->toDateString();
        }
        if ($jenis === Jenis::Penyesuaian) {
            $akun = $lihatHpp && ($data['account_id'] ?? null) ? $data['account_id'] : ($id ? StockAdjustment::whereKey($id)->value('account_id') : null);
            $kepala['account_id'] = $akun ?? Account::system('stock_adjustment')->id;
            if (! $this->akunPenyesuaian()->whereKey($kepala['account_id'])->exists()) {
                throw ValidationException::withMessages(['account_id' => 'Akun ini tidak bisa dipakai di sini.']);
            }
        }

        return [$kepala, $hasil];
    }

    /** Pembayaran aset baru: kas, bank, atau utang. */
    private function akunPerolehan(): Builder
    {
        return Account::selectable()->whereIn('group', ['kas_bank', 'aset_lancar', 'utang_lancar', 'utang_panjang', 'ekuitas']);
    }

    private function akunHasilAset(): Builder
    {
        return Account::selectable()->whereIn('group', ['pendapatan_lain', 'beban_lain', 'pendapatan', 'beban']);
    }

    private function akunPenyesuaian(): Builder
    {
        return Account::selectable()->whereIn('group', Account::groupsOf('pendapatan', 'beban', 'ekuitas'));
    }

    private function akunSaldoAwal(): Collection
    {
        $mulaiJanuari = Setting::startDate()?->format('m-d') === '01-01';

        return Account::selectable()->where(fn ($q) => $q->whereNull('system_key')->orWhere('system_key', '!=', 'opening_equity'))
            ->when($mulaiJanuari, fn ($q) => $q->whereIn('group', Account::groupsOf('aset', 'kewajiban', 'ekuitas')))->get();
    }

    /** Pilihan "untuk apa": "k5" keperluan nomor 5, "a39" langsung akun nomor 39. */
    private function pilihanKeperluan(Request $request): void
    {
        $baris = $request->input('lines');
        if (! is_array($baris)) {
            return;
        }
        $akun = CashCategory::pluck('account_id', 'id');
        $request->merge(['lines' => array_map(function ($l) use ($akun) {
            if (! is_array($l) || ! array_key_exists('pilih', $l)) {
                return is_array($l) ? array_diff_key($l, ['cash_category_id' => 0]) : $l;
            }
            preg_match('/^([ka])(\d{1,18})$/', is_string($l['pilih']) ? $l['pilih'] : '', $m);
            $k = ($m[1] ?? '') === 'k' && isset($akun[$m[2]]) ? (int) $m[2] : null;

            return ['cash_category_id' => $k, 'account_id' => $k ? $akun[$k] : (($m[1] ?? '') === 'a' ? $m[2] : null)] + $l;
        }, $baris)]);
    }

    private function barisKas(array $baris): array
    {
        return array_map(fn ($l) => ['account_id' => (int) $l['account_id'], 'cash_category_id' => $l['cash_category_id'] ?? null, 'amount' => (int) $l['amount'], 'memo' => $l['memo'] ?? null], $baris);
    }

    /** Buang baris yang tidak diisi, supaya baris kosong di akhir formulir tidak dianggap salah. */
    private function bersihkanBaris(Request $request): void
    {
        $isi = fn (array $l, string $kolom) => ! in_array($l[$kolom] ?? null, [null, '', '0', 0], true);
        $baris = $request->input('lines');
        if (is_array($baris)) {
            $request->merge(['lines' => array_values(array_filter($baris, fn ($l) => is_array($l)
                && ($isi($l, 'debit') || $isi($l, 'credit') || $isi($l, 'amount') || (filled($l['account_id'] ?? null) && ! array_key_exists('tetap', $l)))))]);
        }
    }

    private function satuSisi(array $baris): array
    {
        $hasil = [];
        $total = 0;
        foreach ($baris as $i => $l) {
            $d = (int) ($l['debit'] ?? 0);
            $k = (int) ($l['credit'] ?? 0);
            if (($d > 0) === ($k > 0)) {
                throw ValidationException::withMessages(["lines.$i.debit" => 'Isi salah satu: debit atau kredit.']);
            }
            $total += $d + $k;
            $hasil[] = ['account_id' => (int) $l['account_id'], 'debit' => $d, 'credit' => $k, 'memo' => $l['memo'] ?? null];
        }
        $this->tidakBerlebihan($total);

        return $hasil;
    }

    private function tidakBerlebihan(int $total): void
    {
        if ($total > config('akses.uang_maksimal')) {
            throw ValidationException::withMessages(['lines' => 'Totalnya terlalu besar. Periksa kembali angkanya.']);
        }
    }

    private function akunSah(array $baris, Collection $boleh): void
    {
        foreach ($baris as $i => $l) {
            if (! $boleh->contains((int) $l['account_id'])) {
                throw ValidationException::withMessages(["lines.$i.account_id" => 'Akun ini tidak bisa dipakai di sini.']);
            }
        }
    }

    private function rekeningSah(array $data, string $kunci): void
    {
        if (! Account::cash()->where('is_active', true)->whereKey($data[$kunci])->exists()) {
            throw ValidationException::withMessages([$kunci => 'Pilih rekening kas atau bank yang aktif.']);
        }
    }
}
