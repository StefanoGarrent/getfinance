<?php

namespace App\Support;

use App\Models\Account;

/** Pengumpul baris jurnal: nilai akun yang sama dijumlahkan, debit ditulis dulu. */
final class BarisJurnal
{
    /** @var array{debit: array<int, int>, credit: array<int, int>} */
    private array $isi = ['debit' => [], 'credit' => []];

    public function debit(int|string $akun, int $nilai): self
    {
        if ($nilai < 0) {
            return $this->credit($akun, -$nilai);
        }

        return $this->tambah('debit', $akun, $nilai);
    }

    public function credit(int|string $akun, int $nilai): self
    {
        if ($nilai < 0) {
            return $this->debit($akun, -$nilai);
        }

        return $this->tambah('credit', $akun, $nilai);
    }

    /** @param  int|string  $akun  id akun atau kunci akun sistem */
    private function tambah(string $sisi, int|string $akun, int $nilai): self
    {
        $id = is_string($akun) ? Account::system($akun)->id : $akun;
        if ($nilai !== 0) {
            $this->isi[$sisi][$id] = ($this->isi[$sisi][$id] ?? 0) + $nilai;
        }

        return $this;
    }

    public function semua(?int $project = null): array
    {
        $hasil = [];
        foreach ($this->isi as $sisi => $akun) {
            foreach ($akun as $id => $nilai) {
                $hasil[] = ['account_id' => $id, $sisi => $nilai, 'project_id' => $project];
            }
        }

        return $hasil;
    }
}
