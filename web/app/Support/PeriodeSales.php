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
     * @return array{mulai: ?CarbonImmutable, akhir: ?CarbonImmutable, label: string}
     *         mulai dan akhir bernilai null untuk periode "semua".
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
            return ['mulai' => null, 'akhir' => null, 'label' => 'seluruh data'];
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
            'rentang' => self::rentang($filter),
            default => throw new InvalidArgumentException("Periode tidak dikenal: {$periode}"),
        };

        return ['mulai' => $mulai, 'akhir' => $akhir, 'label' => self::label($mulai, $akhir)];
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

    private static function rentang(array $filter): array
    {
        $mulai = self::tanggal((string) ($filter['tanggal_mulai'] ?? ''));
        $akhir = self::tanggal((string) ($filter['tanggal_akhir'] ?? ''));
        if ($mulai > $akhir) {
            throw new InvalidArgumentException('Tanggal mulai lebih besar dari tanggal akhir.');
        }

        return [$mulai, $akhir];
    }

    private static function tanggal(string $teks): CarbonImmutable
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $teks);
        if ($d === false || $d->format('Y-m-d') !== $teks) {
            throw new InvalidArgumentException("Tanggal tidak valid: {$teks}");
        }

        return CarbonImmutable::instance($d);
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