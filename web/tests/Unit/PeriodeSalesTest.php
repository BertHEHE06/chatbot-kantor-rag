<?php

namespace Tests\Unit;

use App\Support\PeriodeSales;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PeriodeSalesTest extends TestCase
{
    /** Hari ini dikunci 2026-12-17 (hari Kamis), kecuali ditentukan lain. */
    private function hitung(array $filter, string $hari = '2026-12-17'): array
    {
        $h = PeriodeSales::hitung($filter, CarbonImmutable::parse($hari));

        return [$h['mulai']?->toDateString(), $h['akhir']?->toDateString(), $h['label']];
    }

    public function test_hari_ini_dan_kemarin(): void
    {
        $this->assertSame(['2026-12-17', '2026-12-17', '17 Desember 2026'], $this->hitung(['periode' => 'hari_ini']));
        $this->assertSame(['2026-12-16', '2026-12-16', '16 Desember 2026'], $this->hitung(['periode' => 'kemarin']));
    }

    public function test_minggu_dihitung_senin_sampai_minggu(): void
    {
        $this->assertSame(['2026-12-14', '2026-12-20', '14–20 Desember 2026'], $this->hitung(['periode' => 'minggu_ini']));
        $this->assertSame(['2026-12-07', '2026-12-13', '7–13 Desember 2026'], $this->hitung(['periode' => 'minggu_lalu']));
    }

    public function test_bulan_ini_dan_bulan_lalu(): void
    {
        $this->assertSame(['2026-12-01', '2026-12-31', 'Desember 2026'], $this->hitung(['periode' => 'bulan_ini']));
        $this->assertSame(['2026-11-01', '2026-11-30', 'November 2026'], $this->hitung(['periode' => 'bulan_lalu']));
    }

    public function test_bulan_lalu_dari_akhir_januari_tidak_meluap(): void
    {
        $this->assertSame(
            ['2025-12-01', '2025-12-31', 'Desember 2025'],
            $this->hitung(['periode' => 'bulan_lalu'], '2026-01-31')
        );
    }

    public function test_tahun_ini_dan_tahun_lalu(): void
    {
        $this->assertSame(['2026-01-01', '2026-12-31', 'tahun 2026'], $this->hitung(['periode' => 'tahun_ini']));
        $this->assertSame(['2025-01-01', '2025-12-31', 'tahun 2025'], $this->hitung(['periode' => 'tahun_lalu']));
        $this->assertSame(['2025-01-01', '2025-12-31', 'tahun 2025'], $this->hitung(['periode' => 'tahun_tertentu', 'tahun' => 2025]));
    }

    public function test_bulan_tertentu_tanpa_tahun(): void
    {
        $this->assertSame(['2026-10-01', '2026-10-31', 'Oktober 2026'], $this->hitung(['periode' => 'bulan_tertentu', 'bulan' => 10]));
        $this->assertSame(['2026-01-01', '2026-01-31', 'Januari 2026'], $this->hitung(['periode' => 'bulan_tertentu', 'bulan' => 1]));
        $this->assertSame(['2026-12-01', '2026-12-31', 'Desember 2026'], $this->hitung(['periode' => 'bulan_tertentu', 'bulan' => 12]));
    }

    public function test_bulan_yang_belum_mulai_memakai_tahun_lalu(): void
    {
        $this->assertSame(
            ['2025-11-01', '2025-11-30', 'November 2025'],
            $this->hitung(['periode' => 'bulan_tertentu', 'bulan' => 11], '2026-03-10')
        );
    }

    public function test_bulan_tertentu_dengan_tahun(): void
    {
        $this->assertSame(
            ['2025-11-01', '2025-11-30', 'November 2025'],
            $this->hitung(['periode' => 'bulan_tertentu', 'bulan' => 11, 'tahun' => 2025])
        );
    }

    public function test_kuartal(): void
    {
        $this->assertSame(['2026-07-01', '2026-09-30', '1 Juli – 30 September 2026'], $this->hitung(['periode' => 'kuartal', 'kuartal' => 3]));
        $this->assertSame(['2026-10-01', '2026-12-31', '1 Oktober – 31 Desember 2026'], $this->hitung(['periode' => 'kuartal', 'kuartal' => 4]));
        $this->assertSame(['2025-04-01', '2025-06-30', '1 April – 30 Juni 2025'], $this->hitung(['periode' => 'kuartal', 'kuartal' => 2, 'tahun' => 2025]));
    }

    public function test_kuartal_yang_belum_mulai_memakai_tahun_lalu(): void
    {
        $this->assertSame(
            ['2025-10-01', '2025-12-31', '1 Oktober – 31 Desember 2025'],
            $this->hitung(['periode' => 'kuartal', 'kuartal' => 4], '2026-05-10')
        );
    }

    public function test_rentang_tanggal_dan_labelnya(): void
    {
        $this->assertSame(
            ['2026-12-10', '2026-12-15', '10–15 Desember 2026'],
            $this->hitung(['periode' => 'rentang', 'tanggal_mulai' => '2026-12-10', 'tanggal_akhir' => '2026-12-15'])
        );
        $this->assertSame(
            ['2026-12-10', '2026-12-10', '10 Desember 2026'],
            $this->hitung(['periode' => 'rentang', 'tanggal_mulai' => '2026-12-10', 'tanggal_akhir' => '2026-12-10'])
        );
        $this->assertSame(
            ['2026-11-28', '2026-12-03', '28 November – 3 Desember 2026'],
            $this->hitung(['periode' => 'rentang', 'tanggal_mulai' => '2026-11-28', 'tanggal_akhir' => '2026-12-03'])
        );
        $this->assertSame(
            ['2025-12-28', '2026-01-03', '28 Desember 2025 – 3 Januari 2026'],
            $this->hitung(['periode' => 'rentang', 'tanggal_mulai' => '2025-12-28', 'tanggal_akhir' => '2026-01-03'])
        );
    }

    public function test_semua_tidak_membatasi_tanggal(): void
    {
        $this->assertSame([null, null, 'seluruh data'], $this->hitung(['periode' => 'semua']));
    }

    public function test_masukan_tidak_valid_melempar_error(): void
    {
        $salah = [
            ['periode' => 'bulan_tertentu', 'bulan' => 13],
            ['periode' => 'bulan_tertentu', 'bulan' => 0],
            ['periode' => 'kuartal', 'kuartal' => 5],
            ['periode' => 'rentang', 'tanggal_mulai' => '2026-02-31', 'tanggal_akhir' => '2026-03-02'],
            ['periode' => 'rentang', 'tanggal_mulai' => '2026-12-15', 'tanggal_akhir' => '2026-12-10'],
            ['periode' => 'rentang', 'tanggal_mulai' => '', 'tanggal_akhir' => ''],
            ['periode' => 'aneh'],
        ];

        foreach ($salah as $filter) {
            try {
                PeriodeSales::hitung($filter, CarbonImmutable::parse('2026-12-17'));
                $this->fail('Seharusnya error untuk: ' . json_encode($filter));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}