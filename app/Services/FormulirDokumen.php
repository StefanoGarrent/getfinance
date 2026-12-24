<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Jenis;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Memeriksa isian formulir tiap jenis dokumen dan menyimpannya sebagai draf. */
class FormulirDokumen
{
    public function simpan(Jenis $jenis, Request $request, User $oleh, ?int $id = null): Model
    {
        [$kepala, $baris] = $this->isian($jenis, $request);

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
    public function pilihan(Jenis $jenis): array
    {
        return match ($jenis) {
            Jenis::Jurnal => ['accounts' => Account::selectable()->get()],
            Jenis::Kas => ['accounts' => Account::selectable()->where('group', '!=', 'kas_bank')->get(), 'cashAccounts' => Account::cash()->where('is_active', true)->get()],
            Jenis::Transfer => ['cashAccounts' => Account::cash()->where('is_active', true)->get(), 'feeAccounts' => Account::selectable()->whereIn('group', ['beban', 'beban_lain'])->get()],
            Jenis::SaldoAwal => ['accounts' => $this->akunSaldoAwal(), 'startDate' => Setting::startDate()],
        };
    }

    /** @return array{0: array, 1: ?array} */
    private function isian(Jenis $jenis, Request $request): array
    {
        $uang = 'integer|max:'.config('akses.uang_maksimal').'|min:';
        $umum = ['memo' => 'nullable|string|max:500'];
        $tanggal = ['date' => 'required|date_format:Y-m-d|after:1999-12-31|before:'.today()->addYear()->toDateString()];
        $this->bersihkanBaris($request);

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
                    'lines.*.amount' => "required|{$uang}1", 'lines.*.memo' => 'nullable|string|max:300',
                ]);
                $this->rekeningSah($data, 'cash_account_id');
                $this->akunSah($data['lines'], Account::selectable()->where('group', '!=', 'kas_bank')->pluck('id'));
                $total = array_sum(array_map('intval', array_column($data['lines'], 'amount')));
                $this->tidakBerlebihan($total);

                return [collect($data)->only('date', 'memo', 'direction', 'cash_account_id', 'party')->all() + ['total' => $total],
                    array_map(fn ($l) => ['account_id' => (int) $l['account_id'], 'amount' => (int) $l['amount'], 'memo' => $l['memo'] ?? null], $data['lines'])];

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

    private function akunSaldoAwal(): Collection
    {
        $mulaiJanuari = Setting::startDate()?->format('m-d') === '01-01';

        return Account::selectable()->where(fn ($q) => $q->whereNull('system_key')->orWhere('system_key', '!=', 'opening_equity'))
            ->when($mulaiJanuari, fn ($q) => $q->whereIn('group', Account::groupsOf('aset', 'kewajiban', 'ekuitas')))->get();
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
