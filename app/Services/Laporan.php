<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Jenis;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Semua laporan keuangan, dihitung langsung dari jurnal.
 *
 * Setiap laporan menghasilkan bentuk yang sama: judul, periode, kolom, baris.
 * Baris: ['jenis' => judul|baris|total, 'sel' => [...], 'tingkat' => int, 'url' => ?string]. Angka selalu int.
 */
class Laporan
{
    private const ARUS = ['aset_tetap' => 'investasi', 'aset_lain' => 'investasi', 'utang_panjang' => 'pendanaan', 'ekuitas' => 'pendanaan'];

    /** @var Collection<int, Account>|null */
    private ?Collection $akun = null;

    /** @param  string  $banding  kosong, "sebelumnya" (akhir bulan lalu), atau "tahun" (tanggal yang sama tahun lalu) */
    public function neraca(CarbonImmutable $per, string $banding = ''): array
    {
        $tanggal = [$per, ...match ($banding) {
            'sebelumnya' => [$per->startOfMonth()->subDay()], 'tahun' => [$per->subYearNoOverflow()], default => []
        }];
        $idDitahan = Account::system('retained_earnings')->id;
        $saldo = $laba = [];
        foreach ($tanggal as $n => $t) {
            $saldo[$n] = $this->bersih(null, $t);
            $laba[$n] = $this->labaDari($this->bersih($t->startOfYear(), $t));
            $saldo[$n][$idDitahan] = ($saldo[$n][$idDitahan] ?? 0) - ($this->labaDari($saldo[$n]) - $laba[$n]);
        }
        $selisih = count($tanggal) === 2;
        $awalTahun = $per->startOfYear();

        $baris = [];
        $total = [];
        foreach (['aset' => 'Aset', 'kewajiban' => 'Kewajiban', 'ekuitas' => 'Ekuitas'] as $jenis => $nama) {
            $baris[] = $this->judul($nama);
            $total[$jenis] = array_map(fn () => 0, $tanggal);
            foreach (Account::groupsOf($jenis) as $kelompok) {
                [$isi, $jumlah] = $this->kelompok($kelompok, $saldo, $awalTahun, $per, $selisih);
                array_push($baris, ...$isi);
                $total[$jenis] = $this->tambah($total[$jenis], $jumlah);
            }
            if ($jenis === 'ekuitas') {
                $baris[] = $this->baris($this->kolom('Laba tahun berjalan', $laba, $selisih), 1, route('laporan', ['laba-rugi', 'from' => $awalTahun->toDateString(), 'to' => $per->toDateString()]));
                $total[$jenis] = $this->tambah($total[$jenis], $laba);
            }
            $baris[] = $this->total($this->kolom('Total '.mb_strtolower($nama), $total[$jenis], $selisih));
        }
        $kanan = $this->tambah($total['kewajiban'], $total['ekuitas']);
        $baris[] = $this->total($this->kolom('Total kewajiban dan ekuitas', $kanan, $selisih));

        return [
            'judul' => 'Neraca', 'periode' => 'Per '.tanggal($per), 'baris' => $baris,
            'kolom' => $selisih ? ['Akun', ...array_map(fn ($t) => '#'.$t->format('d/m/Y'), $tanggal), '#Selisih'] : ['Akun', '#Jumlah'],
            'total' => array_map(fn ($t) => $t[0], $total) + ['laba' => $laba[0]], 'seimbang' => $total['aset'] === $kanan,
        ];
    }

    /** @param  string  $banding  kosong, "sebelumnya" (periode yang sama panjang tepat sebelumnya), "tahun" (tahun lalu), atau "bulanan" (dirinci per bulan) */
    public function labaRugi(CarbonImmutable $dari, CarbonImmutable $sampai, string $banding = ''): array
    {
        $rentang = [[$dari, $sampai]];
        $judul = ['#Jumlah'];
        $selisih = in_array($banding, ['sebelumnya', 'tahun'], true);
        if ($selisih) {
            $rentang[] = $lalu = $banding === 'tahun' ? [$dari->subYearNoOverflow(), $sampai->isLastOfMonth() ? $sampai->subYearNoOverflow()->endOfMonth()->startOfDay() : $sampai->subYearNoOverflow()] : $this->sebelumnya($dari, $sampai);
            $nama = fn (array $r) => '#'.($r[0]->isStartOfMonth() && $r[1]->isLastOfMonth() && $r[0]->isSameMonth($r[1]) ? $r[0]->locale('id')->translatedFormat('M Y') : $r[0]->format('d/m/y').' - '.$r[1]->format('d/m/y'));
            $judul = [$nama([$dari, $sampai]), $nama($lalu), '#Selisih'];
        } elseif ($banding === 'bulanan') {
            $dari = $dari->max($sampai->startOfMonth()->subMonths(11));
            $rentang = $judul = [];
            for ($b = $dari; $b->lte($sampai); $b = $b->startOfMonth()->addMonth()) {
                $rentang[] = [$b, $b->endOfMonth()->startOfDay()->min($sampai)];
                $judul[] = '#'.$b->locale('id')->translatedFormat('M Y');
            }
            array_unshift($rentang, [$dari, $sampai]); // jumlah semua bulan, ditampilkan paling kanan
            $judul[] = '#Total';
        }
        $saldo = array_map(fn ($r) => $this->bersih(...$r), $rentang);
        $susun = fn (string $nama, array $nilai) => $this->kolom($nama, $banding === 'bulanan' ? [...array_slice($nilai, 1), $nilai[0]] : $nilai, $selisih);

        $baris = [];
        $t = [];
        $tambah = function (string $kelompok) use (&$baris, &$t, $saldo, $dari, $sampai, $susun) {
            [$isi, $jumlah] = $this->kelompok($kelompok, $saldo, $dari, $sampai, false, $susun);
            $nama = Account::GROUPS[$kelompok][0];
            if ($isi !== []) {
                array_push($baris, $this->judul($nama), ...$isi, ...[$this->total($susun('Total '.mb_strtolower($nama), $jumlah))]);
            }
            $t[$kelompok] = $jumlah;
        };
        $kurang = fn (array $a, array $b) => array_map(fn ($x, $y) => $x - $y, $a, $b);

        $tambah('pendapatan');
        $tambah('hpp');
        $baris[] = $this->total($susun('Laba kotor', $laba = $kurang($t['pendapatan'], $t['hpp'])));
        $tambah('beban');
        $baris[] = $this->total($susun('Laba usaha', $laba = $kurang($laba, $t['beban'])));
        $tambah('pendapatan_lain');
        $tambah('beban_lain');
        $baris[] = $this->total($susun('Laba bersih', $laba = $kurang($this->tambah($laba, $t['pendapatan_lain']), $t['beban_lain'])));

        return [
            'judul' => 'Laba rugi', 'periode' => $this->rentang($dari, $sampai), 'kolom' => ['Akun', ...$judul], 'baris' => $baris,
            'total' => array_map(fn ($x) => $x[0], $t) + ['laba' => $laba[0]],
        ];
    }

    /** Periode tepat sebelumnya: mundur sekian bulan jika bulan penuh, atau sekian hari. @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function sebelumnya(CarbonImmutable $dari, CarbonImmutable $sampai): array
    {
        if ($dari->isStartOfMonth()) {
            $bulan = ($sampai->year - $dari->year) * 12 + $sampai->month - $dari->month + 1;

            return [$dari->subMonths($bulan), $sampai->isLastOfMonth() ? $dari->subDay() : $sampai->subMonthsNoOverflow($bulan)];
        }

        return [$dari->subDays((int) $dari->diffInDays($sampai) + 1), $dari->subDay()];
    }

    /** @return array<int, int> */
    private function tambah(array $a, array $b): array
    {
        return array_map(fn ($x, $y) => $x + $y, $a, $b);
    }

    private function kolom(string $nama, array $nilai, bool $selisih): array
    {
        return [$nama, ...array_values($nilai), ...($selisih ? [$nilai[0] - $nilai[1]] : [])];
    }

    /** Metode langsung: lawan dari setiap pergerakan kas, dikelompokkan menurut akunnya. */
    public function arusKas(CarbonImmutable $dari, CarbonImmutable $sampai): array
    {
        $mulai = Setting::startDate();
        if ($mulai && $dari->lt($mulai)) {
            $dari = $mulai;
        }
        $kas = $this->akun()->where('group', 'kas_bank')->keys();
        $lawan = $this->jurnal($dari, $sampai)
            ->whereNotIn('l.account_id', $kas)
            ->whereExists(fn (Builder $q) => $q->from('journal_lines as k')->whereColumn('k.journal_id', 'j.id')->whereIn('k.account_id', $kas))
            ->groupBy('l.account_id')->selectRaw('l.account_id, SUM(l.credit) - SUM(l.debit) as jumlah')->pluck('jumlah', 'account_id');

        $awal = (int) $this->jurnal(null, $dari->subDay())->whereIn('l.account_id', $kas)->sum(DB::raw('CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED)'));
        $baris = [];
        $total = [];
        foreach (['operasi' => 'Kegiatan operasi', 'investasi' => 'Kegiatan investasi', 'pendanaan' => 'Kegiatan pendanaan'] as $kunci => $nama) {
            $baris[] = $this->judul($nama);
            $total[$kunci] = 0;
            foreach ($this->akun() as $akun) {
                $jumlah = (int) ($lawan[$akun->id] ?? 0);
                if ($jumlah === 0 || (self::ARUS[$akun->group] ?? 'operasi') !== $kunci) {
                    continue;
                }
                $baris[] = $this->baris([$akun->label(), $jumlah], 1, $this->tautan($akun, $dari, $sampai));
                $total[$kunci] += $jumlah;
            }
            $baris[] = $this->total(['Total '.mb_strtolower($nama), $total[$kunci]]);
        }
        $naik = array_sum($total);
        array_push($baris, $this->total(['Kenaikan (penurunan) kas', $naik]), $this->baris(['Saldo awal kas dan bank', $awal]), $this->total(['Saldo akhir kas dan bank', $awal + $naik]));

        return [
            'judul' => 'Arus kas', 'periode' => $this->rentang($dari, $sampai), 'kolom' => ['Kegiatan', '#Jumlah'], 'baris' => $baris,
            'total' => $total + ['awal' => $awal, 'akhir' => $awal + $naik],
        ];
    }

    public function neracaSaldo(CarbonImmutable $dari, CarbonImmutable $sampai): array
    {
        $dari = $this->satuTahun($dari, $sampai);
        $awal = $this->saldoAwalTahunBuku($dari);
        $mutasi = $this->jurnal($dari, $sampai)->groupBy('l.account_id')->selectRaw('l.account_id, SUM(l.debit) as d, SUM(l.credit) as k')->get()->keyBy('account_id');

        $baris = [];
        $jumlah = array_fill(0, 6, 0);
        foreach ($this->akun() as $akun) {
            $a = $awal[$akun->id] ?? 0;
            $d = (int) ($mutasi[$akun->id]->d ?? 0);
            $k = (int) ($mutasi[$akun->id]->k ?? 0);
            if ($a === 0 && $d === 0 && $k === 0) {
                continue;
            }
            $akhir = $a + $d - $k;
            $sel = [max($a, 0), max(-$a, 0), $d, $k, max($akhir, 0), max(-$akhir, 0)];
            $baris[] = $this->baris([$akun->label(), ...$sel], 0, $this->tautan($akun, $dari, $sampai));
            $jumlah = array_map(fn ($x, $y) => $x + $y, $jumlah, $sel);
        }
        $baris[] = $this->total(['Total', ...$jumlah]);

        return [
            'judul' => 'Neraca saldo', 'periode' => $this->rentang($dari, $sampai),
            'kolom' => ['Akun', '#Awal debit', '#Awal kredit', '#Mutasi debit', '#Mutasi kredit', '#Akhir debit', '#Akhir kredit'], 'baris' => $baris,
            'total' => $jumlah, 'seimbang' => $jumlah[0] === $jumlah[1] && $jumlah[2] === $jumlah[3] && $jumlah[4] === $jumlah[5],
        ];
    }

    public function bukuBesar(Account $akun, CarbonImmutable $dari, CarbonImmutable $sampai): array
    {
        $dari = $this->satuTahun($dari, $sampai);
        $tanda = $akun->isDebitNormal() ? 1 : -1;
        $saldo = $tanda * ($this->saldoAwalTahunBuku($dari)[$akun->id] ?? 0);
        $baris = [$this->baris([null, null, 'Saldo awal', null, null, $saldo])];
        $td = $tk = 0;

        $data = $this->jurnal($dari, $sampai)->where('l.account_id', $akun->id)->orderBy('j.date')->orderBy('j.id')->orderBy('l.id')
            ->get(['j.date', 'j.number', 'j.memo', 'j.source_type', 'j.source_id', 'l.memo as rincian', 'l.debit', 'l.credit']);
        foreach ($data as $r) {
            $saldo += $tanda * ($r->debit - $r->credit);
            $td += $r->debit;
            $tk += $r->credit;
            $baris[] = $this->baris([
                CarbonImmutable::parse($r->date)->format('d/m/Y'), $r->number, $r->rincian ?: $r->memo, (int) $r->debit, (int) $r->credit, $saldo,
            ], 0, route('dokumen.show', [Jenis::from($r->source_type)->slug(), $r->source_id]));
        }
        $baris[] = $this->total([null, null, 'Total dan saldo akhir', $td, $tk, $saldo]);

        return [
            'judul' => 'Buku besar '.$akun->label(), 'periode' => $this->rentang($dari, $sampai),
            'kolom' => ['Tanggal', 'Nomor', 'Keterangan', '#Debit', '#Kredit', '#Saldo'], 'baris' => $baris, 'total' => ['akhir' => $saldo],
        ];
    }

    /** Semua uang masuk dan keluar satu rekening dengan saldo berjalan, dari dokumen apa pun. */
    public function riwayatKas(Account $rekening, CarbonImmutable $dari, CarbonImmutable $sampai): array
    {
        $saldo = $this->bersih(null, $dari->subDay())[$rekening->id] ?? 0;
        $data = $this->jurnal($dari, $sampai)->where('l.account_id', $rekening->id)->orderBy('j.date')->orderBy('j.id')->orderBy('l.id')
            ->get(['j.id', 'j.date', 'j.number', 'j.memo', 'j.source_type', 'j.source_id', 'l.debit', 'l.credit']);
        $lawan = DB::table('journal_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->whereIn('l.journal_id', $data->pluck('id')->unique())->where('l.account_id', '!=', $rekening->id)
            ->orderBy('l.id')->get(['l.journal_id', 'a.name'])->groupBy('journal_id')->map(fn ($n) => $n->pluck('name')->unique()->join(', '));
        $pihak = $data->groupBy('source_type')->map(function ($isi, $tipe) {
            $jenis = Jenis::from($tipe);
            $tabel = (new ($jenis->model()))->getTable();
            $id = $isi->pluck('source_id')->unique();

            return match (true) {
                $jenis === Jenis::Kas => DB::table($tabel)->whereIn('id', $id)->pluck('party', 'id'),
                $jenis->sisi() !== null => DB::table("$tabel as d")->join('contacts as c', 'c.id', '=', 'd.contact_id')->whereIn('d.id', $id)->pluck('c.name', 'd.id'),
                default => collect(),
            };
        });

        $baris = [$this->baris([null, null, 'Saldo awal', null, null, null, $saldo])];
        $masuk = $keluar = 0;
        foreach ($data as $r) {
            $saldo += $r->debit - $r->credit;
            $masuk += $r->debit;
            $keluar += $r->credit;
            $baris[] = $this->baris([CarbonImmutable::parse($r->date)->format('d/m/Y'), $r->number, collect([$pihak[$r->source_type][$r->source_id] ?? null, $r->memo])->filter()->join('. ') ?: Jenis::from($r->source_type)->nama(),
                $lawan[$r->id] ?? null, (int) $r->debit ?: null, (int) $r->credit ?: null, $saldo], 0, route('dokumen.show', [Jenis::from($r->source_type)->slug(), $r->source_id]));
        }
        $baris[] = $this->total([null, null, 'Total dan saldo akhir', null, $masuk, $keluar, $saldo]);

        return ['judul' => 'Riwayat '.$rekening->name, 'periode' => $this->rentang($dari, $sampai), 'kolom' => ['Tanggal', 'Nomor', 'Keterangan', 'Untuk atau dari', '#Masuk', '#Keluar', '#Saldo'],
            'baris' => $baris, 'total' => ['masuk' => $masuk, 'keluar' => $keluar, 'akhir' => $saldo]];
    }

    public function jurnalUmum(CarbonImmutable $dari, CarbonImmutable $sampai): array
    {
        $baris = [];
        $terakhir = null;
        $td = $tk = 0;
        $data = $this->jurnal($dari, $sampai)->join('accounts as a', 'a.id', '=', 'l.account_id')->orderBy('j.date')->orderBy('j.id')->orderBy('l.id')
            ->get(['j.id', 'j.date', 'j.number', 'j.memo', 'j.source_type', 'j.source_id', 'a.code', 'a.name', 'l.debit', 'l.credit']);
        foreach ($data as $r) {
            if ($r->id !== $terakhir) {
                $baris[] = $this->judul(CarbonImmutable::parse($r->date)->format('d/m/Y').' · '.$r->number.($r->memo ? ' · '.$r->memo : ''),
                    route('dokumen.show', [Jenis::from($r->source_type)->slug(), $r->source_id]));
                $terakhir = $r->id;
            }
            $baris[] = $this->baris([$r->code.' '.$r->name, (int) $r->debit, (int) $r->credit], $r->credit > 0 ? 2 : 1);
            $td += $r->debit;
            $tk += $r->credit;
        }
        $baris[] = $this->total(['Total', $td, $tk]);

        return ['judul' => 'Jurnal', 'periode' => $this->rentang($dari, $sampai), 'kolom' => ['Akun', '#Debit', '#Kredit'], 'baris' => $baris, 'total' => [$td, $tk]];
    }

    /** @return Collection<int, int> saldo setiap rekening kas dan bank */
    public function saldoKas(CarbonImmutable $per): Collection
    {
        $saldo = $this->bersih(null, $per);

        return $this->akun()->where('group', 'kas_bank')->where('is_postable', true)->map(fn (Account $a) => $saldo[$a->id] ?? 0);
    }

    /** Saldo satu akun dari semua jurnal, menurut sisi normalnya. */
    public function saldoAkun(Account $akun): int
    {
        $r = DB::table('journal_lines')->where('account_id', $akun->id)->selectRaw('COALESCE(SUM(debit), 0) as d, COALESCE(SUM(credit), 0) as k')->first();

        return ($akun->isDebitNormal() ? 1 : -1) * ((int) $r->d - (int) $r->k);
    }

    /** Saldo setiap akun pada satu tanggal, menurut sisi normalnya. @return Collection<int, int> */
    public function saldoSemua(CarbonImmutable $per): Collection
    {
        $saldo = $this->bersih(null, $per);

        return $this->akun()->map(fn (Account $a) => ($a->isDebitNormal() ? 1 : -1) * ($saldo[$a->id] ?? 0));
    }

    /** Realisasi satu akun laba rugi, Januari sampai Desember. @return array<int, int> */
    public function labaRugiPerBulan(int $tahun, Account $akun): array
    {
        $dari = CarbonImmutable::create($tahun, 1, 1);
        $isi = $this->jurnal($dari, $dari->endOfYear())->where('l.account_id', $akun->id)->groupByRaw('MONTH(j.date)')->selectRaw('MONTH(j.date) as b, SUM(l.debit) as d, SUM(l.credit) as k')->get()->keyBy('b');

        return array_map(fn ($b) => ($akun->isDebitNormal() ? 1 : -1) * ((int) ($isi[$b]->d ?? 0) - (int) ($isi[$b]->k ?? 0)), range(1, 12));
    }

    /** Anggaran dibanding realisasi, dalam bulan penuh. Selisih positif berarti lebih baik dari anggaran. */
    public function anggaran(CarbonImmutable $dari, CarbonImmutable $sampai): array
    {
        [$dari, $sampai] = [$dari->startOfMonth(), $sampai->endOfMonth()->startOfDay()];
        $nyata = $this->bersih($dari, $sampai);
        $rencana = DB::table('budgets')->whereBetween('month', [$dari->format('Y-m'), $sampai->format('Y-m')])->groupBy('account_id')->selectRaw('account_id, SUM(amount) as n')->pluck('n', 'account_id');
        $baris = [];
        $total = [];
        $sel = fn (string $nama, int $a, int $r, bool $beban) => [$nama, $a, $r, $beban ? $a - $r : $r - $a, $a ? round($r / $a * 100, 1) : null];
        foreach (['pendapatan', 'hpp', 'beban', 'pendapatan_lain', 'beban_lain'] as $kelompok) {
            [$nama, $jenis] = Account::GROUPS[$kelompok];
            $beban = $jenis === 'beban';
            $isi = [];
            $total[$kelompok] = [0, 0];
            foreach ($this->akun()->where('group', $kelompok)->where('is_postable', true) as $akun) {
                [$a, $r] = [(int) ($rencana[$akun->id] ?? 0), ($beban ? 1 : -1) * ($nyata[$akun->id] ?? 0)];
                if ($a !== 0 || $r !== 0) {
                    $isi[] = $this->baris($sel($akun->label(), $a, $r, $beban), 1, $this->tautan($akun, $dari, $sampai));
                    $total[$kelompok] = [$total[$kelompok][0] + $a, $total[$kelompok][1] + $r];
                }
            }
            if ($isi !== []) {
                array_push($baris, $this->judul($nama), ...$isi, ...[$this->total($sel('Total '.mb_strtolower($nama), ...[...$total[$kelompok], $beban]))]);
            }
        }
        $laba = array_map(fn ($i) => $total['pendapatan'][$i] - $total['hpp'][$i] - $total['beban'][$i] + $total['pendapatan_lain'][$i] - $total['beban_lain'][$i], [0, 1]);
        if ($baris !== []) {
            $baris[] = $this->total($sel('Laba bersih', $laba[0], $laba[1], false));
        }

        return ['judul' => 'Anggaran dan realisasi', 'periode' => $this->rentang($dari, $sampai).', selisih minus berarti lebih buruk dari anggaran', 'kolom' => ['Akun', '#Anggaran', '#Realisasi', '#Selisih', '~Tercapai %'], 'baris' => $baris, 'total' => ['anggaran' => $laba[0], 'realisasi' => $laba[1]]];
    }

    /** Pendapatan dan beban 12 bulan terakhir, untuk grafik. */
    public function perBulan(CarbonImmutable $sampai): Collection
    {
        $dari = $sampai->startOfMonth()->subMonths(11);
        $data = $this->jurnal($dari, $sampai)->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->whereIn('a.group', Account::groupsOf('pendapatan', 'beban'))->where('j.source_type', '!=', Jenis::SaldoAwal->value)
            ->groupByRaw("DATE_FORMAT(j.date, '%Y-%m'), a.group")
            ->selectRaw("DATE_FORMAT(j.date, '%Y-%m') as bulan, a.group as kelompok, SUM(l.credit) - SUM(l.debit) as jumlah")->get();

        return collect(range(0, 11))->map(function (int $i) use ($dari, $data) {
            $bulan = $dari->addMonths($i);
            $isi = $data->where('bulan', $bulan->format('Y-m'));

            return [
                'bulan' => $bulan,
                'pendapatan' => (int) $isi->whereIn('kelompok', Account::groupsOf('pendapatan'))->sum('jumlah'),
                'beban' => -(int) $isi->whereIn('kelompok', Account::groupsOf('beban'))->sum('jumlah'),
            ];
        });
    }

    // ---------------------------------------------------------------- hitungan dasar

    private function akun(): Collection
    {
        return $this->akun ??= Account::orderBy('code')->get()->keyBy('id');
    }

    private function jurnal(?CarbonImmutable $dari, CarbonImmutable $sampai): Builder
    {
        return DB::table('journal_lines as l')->join('journals as j', 'j.id', '=', 'l.journal_id')
            ->when($dari, fn (Builder $q) => $q->where('j.date', '>=', $dari->toDateString()))
            ->where('j.date', '<=', $sampai->toDateString());
    }

    /** @return array<int, int> debit dikurangi kredit per akun */
    private function bersih(?CarbonImmutable $dari, CarbonImmutable $sampai): array
    {
        return $this->jurnal($dari, $sampai)->groupBy('l.account_id')->selectRaw('l.account_id, SUM(l.debit) as d, SUM(l.credit) as k')->get()
            ->mapWithKeys(fn ($r) => [$r->account_id => (int) $r->d - (int) $r->k])->all();
    }

    private function labaDari(array $saldo): int
    {
        return -(int) collect($saldo)->filter(fn (int $v, int $id) => $this->akun()[$id]->isProfitLoss())->sum();
    }

    /**
     * Saldo sebelum $dari menurut tahun buku: pendapatan dan beban mulai dari nol setiap 1 Januari,
     * dan laba tahun-tahun sebelumnya sudah berada di laba ditahan.
     */
    private function saldoAwalTahunBuku(CarbonImmutable $dari): array
    {
        $semua = $this->bersih(null, $dari->subDay());
        $tahunIni = $dari->isSameDay($dari->startOfYear()) ? [] : $this->bersih($dari->startOfYear(), $dari->subDay());
        $ditahan = $this->labaDari($semua) - $this->labaDari($tahunIni);

        $hasil = [];
        foreach ($semua as $id => $nilai) {
            $hasil[$id] = $this->akun()[$id]->isProfitLoss() ? ($tahunIni[$id] ?? 0) : $nilai;
        }
        $id = Account::system('retained_earnings')->id;
        $hasil[$id] = ($hasil[$id] ?? 0) - $ditahan;

        return $hasil;
    }

    private function satuTahun(CarbonImmutable $dari, CarbonImmutable $sampai): CarbonImmutable
    {
        return $dari->year === $sampai->year ? $dari : $sampai->startOfYear();
    }

    /**
     * Baris satu kelompok akun menurut susunan induknya, untuk satu atau beberapa periode sekaligus.
     *
     * @param  array<int, array<int, int>>  $saldo  per periode: id akun => debit dikurangi kredit
     * @return array{0: array, 1: array<int, int>} baris, dan jumlahnya per periode
     */
    private function kelompok(string $kelompok, array $saldo, CarbonImmutable $dari, CarbonImmutable $sampai, bool $selisih = false, ?callable $kolom = null): array
    {
        $anggota = $this->akun()->where('group', $kelompok);
        $tanda = in_array(Account::GROUPS[$kelompok][1], ['aset', 'beban'], true) ? 1 : -1;
        $kolom ??= fn (string $nama, array $nilai) => $this->kolom($nama, $nilai, $selisih);
        $nol = array_map(fn () => 0, $saldo);

        $susun = function (?int $induk, int $tingkat) use (&$susun, $anggota, $saldo, $tanda, $dari, $sampai, $kolom, $nol): array {
            $baris = [];
            $jumlah = $nol;
            foreach ($anggota->where('parent_id', $induk) as $akun) {
                [$anak, $jumlahAnak] = $susun($akun->id, $tingkat + 1);
                $nilai = $this->tambah(array_map(fn ($s) => $tanda * ($s[$akun->id] ?? 0), $saldo), $jumlahAnak);
                if ($anak === [] && $nilai === $nol) {
                    continue;
                }
                $baris[] = $this->baris($kolom($akun->label(), $nilai), $tingkat, $akun->is_postable ? $this->tautan($akun, $dari, $sampai) : null);
                array_push($baris, ...$anak);
                $jumlah = $this->tambah($jumlah, $nilai);
            }

            return [$baris, $jumlah];
        };

        return $susun(null, 1);
    }

    private function tautan(Account $akun, CarbonImmutable $dari, CarbonImmutable $sampai): string
    {
        return route('laporan', ['buku-besar', 'account_id' => $akun->id, 'from' => $dari->toDateString(), 'to' => $sampai->toDateString()]);
    }

    private function rentang(CarbonImmutable $dari, CarbonImmutable $sampai): string
    {
        return tanggal($dari).' sampai '.tanggal($sampai);
    }

    private function judul(string $teks, ?string $url = null): array
    {
        return ['jenis' => 'judul', 'sel' => [$teks], 'tingkat' => 0, 'url' => $url];
    }

    private function baris(array $sel, int $tingkat = 0, ?string $url = null): array
    {
        return ['jenis' => 'baris', 'sel' => $sel, 'tingkat' => $tingkat, 'url' => $url];
    }

    private function total(array $sel): array
    {
        return ['jenis' => 'total', 'sel' => $sel, 'tingkat' => 0, 'url' => null];
    }
}
