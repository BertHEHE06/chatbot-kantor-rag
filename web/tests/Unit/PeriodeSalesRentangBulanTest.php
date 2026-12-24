<?php

namespace Tests\Unit;

use App\Support\PeriodeSales;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PeriodeSalesRentangBulanTest extends TestCase
{
    private function baca(string $kalimat, string $hariIni = '2026-12-24'): ?array
    {
        return PeriodeSales::bacaRentangBulan($kalimat, CarbonImmutable::parse($hariIni));
    }

    private function rentang(string $mulai, string $akhir): array
    {
        return ['periode' => 'rentang', 'tanggal_mulai' => $mulai, 'tanggal_akhir' => $akhir];
    }

    public function test_bulan_dengan_tanda_hubung(): void
    {
        $this->assertSame($this->rentang('2026-06-01', '2026-07-31'), $this->baca('penjualan bulan 6-7'));
    }

    public function test_kata_sampai_singkatan_dan_tahun(): void
    {
        $this->assertSame(
            $this->rentang('2025-06-01', '2025-07-31'),
            $this->baca('penjualan dari bulan 6 sampai bulan 7 2025')
        );
        $this->assertSame($this->rentang('2026-09-01', '2026-11-30'), $this->baca('omzet bln 9 s/d 11'));
    }

    public function test_bulan_yang_belum_mulai_memakai_tahun_lalu(): void
    {
        $this->assertSame(
            $this->rentang('2025-06-01', '2025-07-31'),
            $this->baca('penjualan bulan 6-7', '2026-03-10')
        );
    }

    public function test_bukan_rentang_bulan_dibiarkan(): void
    {
        $this->assertNull($this->baca('penjualan bulan 6'));
        $this->assertNull($this->baca('penjualan bulan 1-5 november'));
        $this->assertNull($this->baca('penjualan 6-7'));
    }

    public function test_urutan_terbalik_ditolak_saat_dihitung(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PeriodeSales::hitung($this->baca('penjualan bulan 7-6'), CarbonImmutable::parse('2026-12-24'));
    }
}