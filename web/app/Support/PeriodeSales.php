<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

class PeriodeSales
{
    private const BULAN = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    /**
     * Ubah filter dari FastAPI menjadi rentang tanggal pasti.
     *
     * @return array{mulai: ?CarbonImmutable, akhir: ?CarbonImmutable, label: string, catatan: string}
     *         mulai dan akhir bernilai null untuk periode "semua".
     *         catatan terisi bila ada tanggal rentang yang tidak ada di kalender (misalnya 31 Februari).
     *
     * @throws InvalidArgumentException bila bulan, kuartal, atau tanggal tidak valid
     */
    public static function hitung(array $filter, CarbonInterface $hariIni): array
    {
        $hari = CarbonImmutable::instance($hariIni)->startOfDay();
        $periode = $filter['periode'] ?? 'semua';
        $bulan = (int) ($filter['bulan'] ?? 0);
        $tahun = (int) ($filter['tahun'] ?? 0);
        $kuartal = (int) ($filter['kuartal'] ?? 0);

        if ($periode === 'semua') {
            return ['mulai' => null, 'akhir' => null, 'label' => 'seluruh data', 'catatan' => ''];
        }

        if ($periode === 'rentang') {
            [$mulai, $akhir, $catatan] = self::rentang($filter);

            return [
                'mulai' => $mulai,
                'akhir' => $akhir,
                'label' => self::label($mulai, $akhir),
                'catatan' => $catatan,
            ];
        }

        [$mulai, $akhir] = match ($periode) {
            'hari_ini' => [$hari, $hari],
            'kemarin' => [$hari->subDay(), $hari->subDay()],
            'minggu_ini' => [
                $hari->startOfWeek(CarbonInterface::MONDAY),
                $hari->endOfWeek(CarbonInterface::SUNDAY),
            ],
            'minggu_lalu' => [
                $hari->subWeek()->startOfWeek(CarbonInterface::MONDAY),
                $hari->subWeek()->endOfWeek(CarbonInterface::SUNDAY),
            ],
            'bulan_ini' => self::satuBulan($hari->year, $hari->month),
            'bulan_lalu' => self::satuBulan(
                $hari->subMonthNoOverflow()->year,
                $hari->subMonthNoOverflow()->month
            ),
            'tahun_ini' => self::satuTahun($hari->year),
            'tahun_lalu' => self::satuTahun($hari->year - 1),
            'tahun_tertentu' => self::satuTahun(self::cekTahun($tahun)),
            'bulan_tertentu' => self::bulanTertentu($hari, $bulan, $tahun),
            'kuartal' => self::kuartal($hari, $kuartal, $tahun),
            default => throw new InvalidArgumentException("Periode tidak dikenal: {$periode}"),
        };

        return ['mulai' => $mulai, 'akhir' => $akhir, 'label' => self::label($mulai, $akhir), 'catatan' => ''];
    }

    /**
     * "bulan 6-7" dibaca dari kalimat, karena model sering menganggapnya tanggal 6-7.
     * Mengembalikan isian filter rentang, atau null bila kalimat tidak memakai pola ini.
     * Urutan terbalik atau bulan di luar 1-12 ditolak oleh hitung().
     */
    public static function bacaRentangBulan(string $kalimat, CarbonInterface $hariIni): ?array
    {
        $namaBulan = 'januari|februari|maret|april|mei|juni|juli|agustus|september|oktober|november|desember'
            . '|jan|feb|mar|apr|jun|jul|agu|agt|sep|okt|nov|des';
        $pola = '/\b(?:bulan|bln)\s+(\d{1,2})\s*(?:-|–|s\/d|sd|sampai|hingga|ke)\s*(?:(?:bulan|bln)\s+)?(\d{1,2})\b'
            . '(?:\s+(?:tahun\s+)?(20\d{2}))?'
            // "bulan 1-5 November" adalah tanggal, bukan bulan.
            . '(?!\s*(?:' . $namaBulan . ')\b)/iu';

        if (preg_match($pola, $kalimat, $p) !== 1) {
            return null;
        }

        $awal = (int) $p[1];
        $akhir = (int) $p[2];
        // Bulan yang belum dimulai tahun ini berarti tahun lalu.
        $tahun = isset($p[3]) ? (int) $p[3] : ($awal > $hariIni->month ? $hariIni->year - 1 : $hariIni->year);
        $hariAkhir = CarbonImmutable::create($tahun, min(max($akhir, 1), 12), 1)->daysInMonth;

        return [
            'periode' => 'rentang',
            'tanggal_mulai' => sprintf('%04d-%02d-01', $tahun, $awal),
            'tanggal_akhir' => sprintf('%04d-%02d-%02d', $tahun, $akhir, $hariAkhir),
        ];
    }

    private static function satuBulan(int $tahun, int $bulan): array
    {
        $awal = CarbonImmutable::create($tahun, $bulan, 1)->startOfDay();

        return [$awal, $awal->endOfMonth()];
    }

    private static function satuTahun(int $tahun): array
    {
        $awal = CarbonImmutable::create($tahun, 1, 1)->startOfDay();

        return [$awal, $awal->endOfYear()];
    }

    private static function bulanTertentu(CarbonImmutable $hari, int $bulan, int $tahun): array
    {
        if ($bulan < 1 || $bulan > 12) {
            throw new InvalidArgumentException('Bulan harus 1 sampai 12.');
        }
        if ($tahun === 0) {
            // Bulan yang belum dimulai tahun ini berarti bulan itu di tahun lalu.
            $tahun = $bulan > $hari->month ? $hari->year - 1 : $hari->year;
        }

        return self::satuBulan(self::cekTahun($tahun), $bulan);
    }

    private static function kuartal(CarbonImmutable $hari, int $kuartal, int $tahun): array
    {
        if ($kuartal < 1 || $kuartal > 4) {
            throw new InvalidArgumentException('Kuartal harus 1 sampai 4.');
        }
        $bulanAwal = ($kuartal - 1) * 3 + 1;
        if ($tahun === 0) {
            $tahun = $bulanAwal > $hari->month ? $hari->year - 1 : $hari->year;
        }
        $awal = CarbonImmutable::create(self::cekTahun($tahun), $bulanAwal, 1)->startOfDay();

        return [$awal, $awal->addMonths(2)->endOfMonth()];
    }

    /**
     * Rentang tanggal dari user. Tanggal yang tidak ada di kalender tidak ditolak,
     * tetapi dirapikan ke tanggal sah terdekat DI DALAM rentang, disertai catatan.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string}
     */
    private static function rentang(array $filter): array
    {
        [$mulai, $catatanMulai] = self::titik((string) ($filter['tanggal_mulai'] ?? ''), true);
        [$akhir, $catatanAkhir] = self::titik((string) ($filter['tanggal_akhir'] ?? ''), false);

        if ($mulai > $akhir) {
            throw new InvalidArgumentException('Tanggal mulai lebih besar dari tanggal akhir.');
        }

        return [$mulai, $akhir, implode(' ', array_filter([$catatanMulai, $catatanAkhir]))];
    }

    /**
     * Satu ujung rentang. Bila harinya tidak ada di bulan itu (31 Februari):
     * ujung awal maju ke tanggal 1 bulan berikutnya, ujung akhir mundur ke akhir bulan itu.
     *
     * @return array{0: CarbonImmutable, 1: ?string} tanggal dan catatan (null bila tanggal sah)
     */
    private static function titik(string $teks, bool $awal): array
    {
        [$tahun, $bulan, $hari] = self::pecahTanggal($teks);
        $tanggalSatu = CarbonImmutable::create($tahun, $bulan, 1)->startOfDay();

        if ($hari <= $tanggalSatu->daysInMonth) {
            return [CarbonImmutable::create($tahun, $bulan, $hari)->startOfDay(), null];
        }

        $asal = $hari . ' ' . self::BULAN[$bulan] . ' ' . $tahun;
        if ($awal) {
            $hasil = $tanggalSatu->addMonthNoOverflow();

            return [$hasil, "Maaf, {$asal} tidak ada, jadi dihitung mulai " . self::tulis($hasil) . '.'];
        }

        $hasil = $tanggalSatu->endOfMonth()->startOfDay();

        return [$hasil, "Maaf, {$asal} tidak ada, jadi dihitung sampai " . self::tulis($hasil) . '.'];
    }

    /**
     * Pecah "YYYY-MM-DD" menjadi [tahun, bulan, hari]. Bulan harus 1-12 dan hari 1-31,
     * tetapi hari boleh tidak ada di bulan itu (ditangani titik()).
     */
    private static function pecahTanggal(string $teks): array
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $teks, $p)) {
            throw new InvalidArgumentException("Tanggal tidak valid: {$teks}");
        }
        $bulan = (int) $p[2];
        $hari = (int) $p[3];
        if ($bulan < 1 || $bulan > 12 || $hari < 1 || $hari > 31) {
            throw new InvalidArgumentException("Tanggal tidak valid: {$teks}");
        }

        return [self::cekTahun((int) $p[1]), $bulan, $hari];
    }

    private static function cekTahun(int $tahun): int
    {
        if ($tahun < 2000 || $tahun > 2100) {
            throw new InvalidArgumentException("Tahun tidak masuk akal: {$tahun}");
        }

        return $tahun;
    }

    private static function namaBulan(CarbonImmutable $d): string
    {
        return self::BULAN[$d->month];
    }

    private static function tulis(CarbonImmutable $d): string
    {
        return $d->day . ' ' . self::namaBulan($d) . ' ' . $d->year;
    }

    private static function label(CarbonImmutable $m, CarbonImmutable $a): string
    {
        if ($m->isSameDay($a)) {
            return $m->day . ' ' . self::namaBulan($m) . ' ' . $m->year;
        }
        if ($m->year === $a->year && $m->month === 1 && $m->day === 1 && $a->month === 12 && $a->day === 31) {
            return 'tahun ' . $m->year;
        }
        if ($m->year === $a->year && $m->month === $a->month) {
            if ($m->day === 1 && $a->isSameDay($m->endOfMonth())) {
                return self::namaBulan($m) . ' ' . $m->year;
            }

            return $m->day . '–' . $a->day . ' ' . self::namaBulan($m) . ' ' . $m->year;
        }
        if ($m->year === $a->year) {
            return $m->day . ' ' . self::namaBulan($m) . ' – ' . $a->day . ' ' . self::namaBulan($a) . ' ' . $a->year;
        }

        return $m->day . ' ' . self::namaBulan($m) . ' ' . $m->year . ' – '
            . $a->day . ' ' . self::namaBulan($a) . ' ' . $a->year;
    }
}