<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use ZipArchive;

/** Berkas Excel. Teks selalu ditulis sebagai teks, sehingga isian yang diawali "=" tidak pernah menjadi rumus. */
class Xlsx
{
    private const UANG = '#,##0;(#,##0);"-"';

    /**
     * Daftar biasa: satu baris judul lalu isinya.
     *
     * @param  list<string>  $header
     * @param  iterable<array<int, string|int|float|null>>  $rows
     */
    public function download(string $name, array $header, iterable $rows): StreamedResponse
    {
        return $this->unduh($name, function (Writer $w) use ($name, $header, $rows) {
            // Lebar kolom harus ditentukan sebelum baris pertama ditulis, jadi 200 baris awal dibaca dulu.
            $awal = [];
            $semua = (fn () => yield from $rows)();
            while (count($awal) < 200 && $semua->valid()) {
                $awal[] = $semua->current();
                $semua->next();
            }
            $this->siapkan($w, $name, 1, $this->lebar([$header, ...$awal]));
            $w->addRow($this->baris($header, $this->gayaJudul()));
            foreach ($awal as $row) {
                $w->addRow($this->baris($row));
            }
            for (; $semua->valid(); $semua->next()) {
                $w->addRow($this->baris($semua->current()));
            }
        });
    }

    /** Laporan dengan kop perusahaan, dalam bentuk App\Services\Laporan. */
    public function laporan(string $name, array $laporan, string $perusahaan): StreamedResponse
    {
        return $this->unduh($name, function (Writer $w) use ($laporan, $perusahaan) {
            $kolom = $laporan['kolom'];
            $judul = array_map(fn ($k) => ltrim($k, '#~'), $kolom);
            $this->siapkan($w, $laporan['judul'], 5, $this->lebar([$judul, ...array_map(fn ($b) => $b['jenis'] === 'judul' ? [] : $b['sel'], $laporan['baris'])]));
            $tebal = new Style(fontBold: true);
            $w->addRow($this->baris([$perusahaan], $tebal));
            $w->addRow($this->baris([$laporan['judul']], new Style(fontBold: true, fontSize: 14)));
            $w->addRow($this->baris([$laporan['periode']]));
            $w->addRow($this->baris([null]));
            $w->addRow($this->baris($judul, $this->gayaJudul()));
            foreach ($laporan['baris'] as $b) {
                $sel = $b['sel'];
                $sel[0] = is_string($sel[0] ?? null) ? str_repeat('    ', $b['tingkat']).$sel[0] : $sel[0] ?? null;
                foreach ($sel as $i => $isi) {
                    $sel[$i] = $isi !== null && ($kolom[$i][0] ?? '') === '~' ? (float) $isi : $isi;
                }
                $w->addRow($this->baris($sel, $b['jenis'] === 'baris' ? null : $tebal));
            }
        });
    }

    /** Isi lembar pertama. @return iterable<int, array<int, mixed>> nomor baris => sel */
    public function baca(string $berkas): iterable
    {
        $this->periksa($berkas);
        $reader = new Reader;
        try {
            $reader->open($berkas);
            foreach ($reader->getSheetIterator() as $lembar) {
                foreach ($lembar->getRowIterator() as $nomor => $row) {
                    yield $nomor => array_map(fn ($c) => $c instanceof FormulaCell ? $c->getComputedValue() : $c->getValue(), $row->cells);
                }
                break;
            }
        } catch (Throwable) {
            throw ValidationException::withMessages(['berkas' => 'Berkas tidak bisa dibaca. Simpan ulang sebagai Excel Workbook (.xlsx), lalu coba lagi.']);
        } finally {
            $reader->close();
        }
    }

    /** Tolak berkas yang bukan Excel atau yang isinya membengkak jauh dari ukurannya. */
    private function periksa(string $berkas): void
    {
        $zip = new ZipArchive;
        if ($zip->open($berkas, ZipArchive::RDONLY) !== true) {
            throw ValidationException::withMessages(['berkas' => 'Berkas ini bukan Excel (.xlsx). Jika berkasnya .xls, simpan ulang sebagai .xlsx.']);
        }
        $besar = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $besar += $zip->statIndex($i)['size'];
        }
        $zip->close();
        if ($besar > 60 * 1024 * 1024) {
            throw ValidationException::withMessages(['berkas' => 'Isi berkas terlalu besar. Hapus gambar dan lembar lain, lalu coba lagi.']);
        }
    }

    /** @param  callable(Writer): void  $isi */
    public function unduh(string $name, callable $isi): StreamedResponse
    {
        return response()->streamDownload(function () use ($isi) {
            $w = new Writer;
            $w->openToStream(fopen('php://output', 'w'));
            $isi($w);
            $w->close();
        }, $name.'-'.now()->format('Y-m-d').'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** @param  array<int, float>  $lebar */
    public function siapkan(Writer $w, string $nama, int $barisJudul, array $lebar): void
    {
        $lembar = $w->getCurrentSheet();
        $lembar->setName(mb_substr(trim(preg_replace('/[\\\\\/?*:\[\]\']+/', ' ', $nama)), 0, 31));
        $lembar->setSheetView(new SheetView(freezeRow: $barisJudul + 1));
        foreach ($lebar as $i => $l) {
            $lembar->setColumnWidth($l, $i + 1);
        }
    }

    /** @param  array<int, string|int|float|null>  $isi */
    public function baris(array $isi, ?Style $gaya = null): Row
    {
        $gaya ??= new Style;

        return new Row(array_map(fn ($v) => match (true) {
            $v === null || $v === '' => new EmptyCell(null, $gaya),
            is_int($v) => new NumericCell($v, $gaya->withFormat(self::UANG)),
            is_float($v) => new NumericCell($v, $gaya),
            preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $v) === 1 => new DateTimeCell(CarbonImmutable::createFromFormat('!d/m/Y', $v), $gaya->withFormat('dd/mm/yyyy')),
            default => new StringCell($v, $gaya),
        }, array_values($isi)));
    }

    public function gayaJudul(): Style
    {
        return new Style(fontBold: true, backgroundColor: 'F3ECDF');
    }

    /** @return array<int, float> lebar tiap kolom menurut isi terpanjangnya */
    private function lebar(array $baris): array
    {
        $lebar = [];
        foreach ($baris as $b) {
            foreach (array_values($b) as $i => $v) {
                $panjang = is_int($v) ? strlen(number_format($v)) + 2 : mb_strlen((string) $v);
                $lebar[$i] = max($lebar[$i] ?? 10, min(50, $panjang + 2));
            }
        }

        return $lebar;
    }
}
