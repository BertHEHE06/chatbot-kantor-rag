<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\User;
use App\Support\LaporanSales;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LaporanSalesPenjualTest extends TestCase
{
    use RefreshDatabase;

    private CarbonImmutable $nov1;
    private CarbonImmutable $nov30;
    private User $sari;
    private User $citra;
    private User $dimas;
    private User $rina;

    protected function setUp(): void
    {
        parent::setUp();

        $this->nov1 = CarbonImmutable::parse('2026-11-01');
        $this->nov30 = CarbonImmutable::parse('2026-11-30');

        $this->sari = User::factory()->create(['name' => 'Sari', 'role' => 'staff', 'team' => 'sales']);
        $this->citra = User::factory()->create(['name' => 'Citra', 'role' => 'staff', 'team' => 'sales']);
        $this->dimas = User::factory()->create(['name' => 'Dimas', 'role' => 'staff', 'team' => 'sales']);
        $this->rina = User::factory()->create(['name' => 'Rina', 'role' => 'staff', 'team' => 'it']);

        // November 2026, tim sales: Sari 2 transaksi (5 unit, Rp 10.900.000), Citra 2 transaksi (3 unit, Rp 3.100.000)
        $this->jual('2026-11-03', 'Laptop Kantor', 1, 9500000, $this->sari);
        $this->jual('2026-11-10', 'Keyboard', 4, 350000, $this->sari);
        $this->jual('2026-11-20', 'Keyboard', 2, 350000, $this->citra);
        $this->jual('2026-11-25', 'Printer', 1, 2400000, $this->citra);
        // Dimas tidak punya penjualan. Rina (tim IT) punya satu, tidak boleh ikut terhitung.
        $this->jual('2026-11-15', 'Laptop Kantor', 1, 9500000, $this->rina, 'it');
    }

    private function jual(string $tgl, string $produk, int $qty, int $harga, User $penjual, string $team = 'sales'): void
    {
        Sale::create([
            'sale_date' => $tgl,
            'product' => $produk,
            'quantity' => $qty,
            'unit_price' => $harga,
            'total' => $qty * $harga,
            'team' => $team,
            'user_id' => $penjual->id,
        ]);
    }

    public function test_tanpa_penjual_tetap_seluruh_tim(): void
    {
        $h = LaporanSales::buat('total', 'sales', $this->nov1, $this->nov30, 'November 2026');

        $this->assertSame('Total penjualan November 2026: Rp 14.000.000 dari 4 transaksi (8 unit).', $h['kalimat']);
    }

    public function test_total_hanya_milik_penjual_yang_diminta(): void
    {
        $h = LaporanSales::buat('total', 'sales', $this->nov1, $this->nov30, 'November 2026', penjualId: $this->sari->id);

        $this->assertSame('Total penjualan Anda November 2026: Rp 10.900.000 dari 2 transaksi (5 unit).', $h['kalimat']);
    }

    public function test_total_dengan_produk_dan_penjual(): void
    {
        $h = LaporanSales::buat('total', 'sales', $this->nov1, $this->nov30, 'November 2026', 'Keyboard', penjualId: $this->citra->id);

        $this->assertSame('Total penjualan Keyboard Anda November 2026: Rp 700.000 dari 1 transaksi (2 unit).', $h['kalimat']);
    }

    public function test_detail_hanya_transaksi_milik_penjual(): void
    {
        $h = LaporanSales::buat('detail', 'sales', $this->nov1, $this->nov30, 'November 2026', penjualId: $this->citra->id);

        $this->assertSame('Ada 2 transaksi Anda November 2026 dengan total Rp 3.100.000.', $h['kalimat']);
        $this->assertSame(2, $h['total_baris']);
        $this->assertSame(['Citra', 'Citra'], array_column($h['baris'], 'penjual'));
    }

    public function test_per_penjual_hanya_satu_baris_milik_sendiri(): void
    {
        $h = LaporanSales::buat('per_penjual', 'sales', $this->nov1, $this->nov30, 'November 2026', penjualId: $this->sari->id);

        $this->assertCount(1, $h['baris']);
        $this->assertSame('Sari', $h['baris'][0]['penjual']);
        $this->assertSame(10900000, $h['baris'][0]['omzet']);
    }

    public function test_penjual_tanpa_transaksi_mendapat_pesan_tidak_ada_data(): void
    {
        $h = LaporanSales::buat('total', 'sales', $this->nov1, $this->nov30, 'November 2026', penjualId: $this->dimas->id);

        $this->assertFalse($h['ada_data']);
        $this->assertSame('Tidak ada data penjualan Anda November 2026.', $h['kalimat']);
    }

    public function test_tim_tetap_dipaksa_walau_id_penjual_dari_tim_lain(): void
    {
        $h = LaporanSales::buat('total', 'sales', $this->nov1, $this->nov30, 'November 2026', penjualId: $this->rina->id);

        $this->assertFalse($h['ada_data']);
    }
}