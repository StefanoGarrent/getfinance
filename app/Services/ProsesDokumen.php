<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Memberlakukan, membatalkan, dan menyalin dokumen apa pun. */
class ProsesDokumen
{
    public function __construct(private Pembukuan $buku, private Persediaan $stok) {}

    public function berlakukan(Model $dokumen, User $oleh): void
    {
        DB::transaction(function () use ($dokumen, $oleh) {
            $this->buku->kunci();
            $dokumen->newQuery()->whereKey($dokumen->id)->lockForUpdate()->first(); // tunggu draf yang sedang disimpan
            $dokumen->refresh();
            if (! $dokumen->isDraft()) {
                $this->tolak('Dokumen ini sudah '.($dokumen->isVoid() ? 'batal' : 'berlaku').'.');
            }

            $this->buku->periksaTanggal($dokumen->date, $dokumen->adalahSaldoAwal());
            $dokumen->periksa();
            $nomor = $dokumen->number ?? $this->buku->nomor($dokumen->awalan(), $dokumen->date);
            if ($dokumen::jenis()->berstok()) {
                $baris = $dokumen->gerakkan($this->stok->mulai($nomor, $dokumen->date));
                $this->stok->periksa();
                if ($baris !== []) { // pindah gudang dan barang tanpa nilai tidak punya jurnal
                    $this->buku->catat($dokumen->date, $nomor, $dokumen->memo, $baris, $dokumen::jenis()->value, $dokumen->id, $oleh->id, ['inventory']);
                }
            } else {
                $this->buku->catat($dokumen->date, $nomor, $dokumen->memo, $dokumen->barisJurnal(), $dokumen::jenis()->value, $dokumen->id, $oleh->id);
            }

            $dokumen->withoutEvents(fn () => $dokumen->forceFill([
                'number' => $nomor, 'status' => 'posted', 'posted_by' => $oleh->id, 'posted_at' => now(),
            ])->save());
            ActivityLog::tulis('diberlakukan', $dokumen);
        }, attempts: 3);
    }

    public function batalkan(Model $dokumen, string $alasan, User $oleh): void
    {
        DB::transaction(function () use ($dokumen, $alasan, $oleh) {
            $this->buku->kunci();
            $dokumen->newQuery()->whereKey($dokumen->id)->lockForUpdate()->first(); // tunggu draf yang sedang disimpan
            $dokumen->refresh();
            if (! $dokumen->isPosted()) {
                $this->tolak($dokumen->isVoid() ? 'Dokumen ini sudah batal.' : 'Dokumen ini masih draf. Hapus saja.');
            }
            if ($sebab = $dokumen->penghalangBatal()) {
                $this->tolak($sebab);
            }

            $tanggal = $this->buku->tertutup($dokumen->date) ? today()->toImmutable() : $dokumen->date;
            $tambahan = [];
            if ($dokumen::jenis()->berstok()) {
                $tambahan = $this->stok->mulai($dokumen->number.'-BATAL', $tanggal)->balik($dokumen);
                $this->stok->periksa();
            }
            $jurnal = $dokumen->journals()->whereNull('reverses_id')->first();
            if ($jurnal) {
                $this->buku->balik($jurnal, $tanggal, $oleh->id, $tambahan);
            } elseif ($tambahan !== []) {
                $this->buku->catat($tanggal, $dokumen->number.'-BATAL', 'Pembatalan '.$dokumen->number, $tambahan, $dokumen::jenis()->value, $dokumen->id, $oleh->id, ['inventory']);
            }

            $dokumen->withoutEvents(fn () => $dokumen->forceFill([
                'status' => 'void', 'voided_by' => $oleh->id, 'voided_at' => now(), 'reversal_date' => $tanggal, 'void_reason' => $alasan,
            ])->save());
            ActivityLog::tulis('dibatalkan', $dokumen, ['alasan' => $alasan]);
        }, attempts: 3);
    }

    public function salin(Model $dokumen, User $oleh): Model
    {
        return DB::transaction(function () use ($dokumen, $oleh) {
            $baru = $dokumen->replicate(['number', 'status', 'posted_by', 'posted_at', 'voided_by', 'voided_at', 'reversal_date', 'void_reason', 'source_app', 'source_ref']);
            $baru->forceFill(['status' => 'draft', 'created_by' => $oleh->id, 'copied_from_id' => $dokumen->id])->save();
            if (method_exists($dokumen, 'lines')) {
                $baru->lines()->createMany($dokumen->lines()->get()->map(fn ($l) => $l->replicate([$baru->getForeignKey(), 'value', 'system_qty'])->getAttributes())->all());
            }

            return $baru;
        });
    }

    private function tolak(string $pesan): never
    {
        throw ValidationException::withMessages(['dokumen' => $pesan]);
    }
}
