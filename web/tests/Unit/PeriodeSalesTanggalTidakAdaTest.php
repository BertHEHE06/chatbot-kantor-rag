<?php

namespace Tests\Unit;

use App\Support\PeriodeSales;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PeriodeSalesTanggalTidakAdaTest extends TestCase
{
    private function rentang(string $mulai, string $akhir): array
    {
        return PeriodeSales::hitung(
            ['periode' => 'rentang', 'tanggal_mulai' => $mulai, 'tanggal_akhir' => $akhir],
            CarbonImmutable::parse('2026-12-17')
        );
    }

    public function test_tanggal_awal_tidak_ada_mulai_dari_tanggal_sah_berikutnya(): void
    {
        $p = $this->rentang('2026-02-31', '2026-03-05');

        $this->assertSame('2026-03-01', $p['mulai']->toDateString());
        $this->assertSame('2026-03-05', $p['akhir']->toDateString());
        $this->assertSame('1–5 Maret 2026', $p['label']);
        $this->assertSame('Maaf, 31 Februari 2026 tidak ada, jadi dihitung mulai 1 Maret 2026.', $p['catatan']);
    }

    public function test_tanggal_akhir_tidak_ada_berhenti_di_akhir_bulan(): void
    {
        $p = $this->rentang('2026-02-01', '2026-02-30');

        $this->assertSame('2026-02-01', $p['mulai']->toDateString());
        $this->assertSame('2026-02-28', $p['akhir']->toDateString());
        $this->assertSame('Februari 2026', $p['label']);
        $this->assertSame('Maaf, 30 Februari 2026 tidak ada, jadi dihitung sampai 28 Februari 2026.', $p['catatan']);
    }

    public function test_dua_tanggal_tidak_ada_catatan_digabung(): void
    {
        $p = $this->rentang('2026-02-30', '2026-04-31');

        $this->assertSame('2026-03-01', $p['mulai']->toDateString());
        $this->assertSame('2026-04-30', $p['akhir']->toDateString());
        $this->assertSame(
            'Maaf, 30 Februari 2026 tidak ada, jadi dihitung mulai 1 Maret 2026. '
            . 'Maaf, 31 April 2026 tidak ada, jadi dihitung sampai 30 April 2026.',
            $p['catatan']
        );
    }

    public function test_tanggal_sah_tidak_punya_catatan(): void
    {
        $this->assertSame('', $this->rentang('2026-11-01', '2026-11-15')['catatan']);

        $bulanLalu = PeriodeSales::hitung(['periode' => 'bulan_lalu'], CarbonImmutable::parse('2026-12-17'));
        $this->assertSame('', $bulanLalu['catatan']);
    }

    public function test_tahun_kabisat_29_februari_dianggap_sah(): void
    {
        $p = $this->rentang('2028-02-29', '2028-03-02');

        $this->assertSame('2028-02-29', $p['mulai']->toDateString());
        $this->assertSame('', $p['catatan']);
    }

    public function test_seluruh_rentang_tidak_ada_melempar_error(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->rentang('2026-02-30', '2026-02-31');
    }

    public function test_bukan_tanggal_sama_sekali_melempar_error(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->rentang('2026-13-05', '2026-13-10');
    }
}