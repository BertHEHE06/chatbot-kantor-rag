<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\User;
use App\Support\LaporanSales;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class LaporanSalesTest extends TestCase
{
    use RefreshDatabase;

    private CarbonImmutable $nov1;
    private CarbonImmutable $nov30;

    protected function setUp(): void
    {
        parent::setUp();

        $this->nov1 = CarbonImmutable::parse('2026-11-01');
        $this->nov30 = CarbonImmutable::parse('2026-11-30');

        $sari = User::factory()->create(['name' => 'Sari', 'role' => 'staff', 'team' => 'sales']);
        $citra = User::factory()->create(['name' => 'Citra', 'role' => 'staff', 'team' => 'sales']);
        $rina = User::factory()->create(['name' => 'Rina', 'role' => 'staff', 'team' => 'it']);

        // November 2026, tim sales: omzet 14.000.000 dari 4 transaksi (8 unit)
        $this->jual('2026-11-03', 'Laptop Kantor', 1, 9500000, $sari);
        $this->jual('2026-11-10', 'Keyboard', 4, 350000, $sari);
        $this->jual('2026-11-20', 'Keyboard', 2, 350000, $citra);
        $this->jual('2026-11-25', 'Printer', 1, 2400000, $citra);
        // Di luar November
        $this->jual('2026-12-02', 'Router WiFi', 3, 750000, $sari);
        // Tim lain: tidak boleh ikut terhitung
        $this->jual('2026-11-15', 'Laptop Kantor', 1, 9500000, $rina, 'it');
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

    public function test_total_tanpa_produk_menampilkan_rekap_per_produk(): void
    {
        $h = LaporanSales::buat('total', 'sales', $this->nov1, $this->nov30, 'November 2026');

        $this->assertSame('Total penjualan November 2026: Rp 14.000.000 dari 4 transaksi (8 unit).', $h['kalimat']);
        $this->assertTrue($h['ada_data']);
        $this->assertSame(3, $h['total_baris']);
        $this->assertSame([
            ['produk' => 'Laptop Kantor', 'unit' => 1, 'omzet' => 9500000],
            ['produk' => 'Printer', 'unit' => 1, 'omzet' => 2400000],
            ['produk' => 'Keyboard', 'unit' => 6, 'omzet' => 2100000],
        ], $h['baris']);
    }

    public function test_total_satu_produk_menampilkan_rekap_per_penjual(): void
    {
        $h = LaporanSales::buat('total', 'sales', $this->nov1, $this->nov30, 'November 2026', 'Keyboard');

        $this->assertSame('Total penjualan Keyboard November 2026: Rp 2.100.000 dari 2 transaksi (6 unit).', $h['kalimat']);
        $this->assertSame([
            ['penjual' => 'Sari', 'unit' => 4, 'omzet' => 1400000],
            ['penjual' => 'Citra', 'unit' => 2, 'omzet' => 700000],
        ], $h['baris']);
    }

    public function test_terlaris_urut_unit_lalu_omzet_dan_dibatasi_jumlah(): void
    {
        $h = LaporanSales::buat('terlaris', 'sales', $this->nov1, $this->nov30, 'November 2026', '', 2);

        $this->assertSame('Produk terlaris November 2026 adalah Keyboard dengan 6 unit terjual.', $h['kalimat']);
        $this->assertSame([
            ['produk' => 'Keyboard', 'unit' => 6, 'omzet' => 2100000],
            ['produk' => 'Laptop Kantor', 'unit' => 1, 'omzet' => 9500000],
        ], $h['baris']);
    }

    public function test_penjual_terbaik_urut_omzet(): void
    {
        $h = LaporanSales::buat('per_penjual', 'sales', $this->nov1, $this->nov30, 'November 2026');

        $this->assertSame('Penjual terbaik November 2026 adalah Sari dengan omzet Rp 10.900.000.', $h['kalimat']);
        $this->assertSame([
            ['penjual' => 'Sari', 'transaksi' => 2, 'unit' => 5, 'omzet' => 10900000],
            ['penjual' => 'Citra', 'transaksi' => 2, 'unit' => 3, 'omzet' => 3100000],
        ], $h['baris']);
    }

    public function test_detail_terbaru_dulu_dan_dibatasi_baris_tampil(): void
    {
        $h = LaporanSales::buat('detail', 'sales', $this->nov1, $this->nov30, 'November 2026', '', 5, 2);

        $this->assertSame('Ada 4 transaksi November 2026 dengan total Rp 14.000.000.', $h['kalimat']);
        $this->assertSame(4, $h['total_baris']);
        $this->assertSame([
            ['tanggal' => '2026-11-25', 'produk' => 'Printer', 'jumlah' => 1, 'harga' => 2400000, 'total' => 2400000, 'penjual' => 'Citra'],
            ['tanggal' => '2026-11-20', 'produk' => 'Keyboard', 'jumlah' => 2, 'harga' => 350000, 'total' => 700000, 'penjual' => 'Citra'],
        ], $h['baris']);
    }

    public function test_tanpa_batas_baris_semua_baris_dikembalikan(): void
    {
        $h = LaporanSales::buat('detail', 'sales', $this->nov1, $this->nov30, 'November 2026', '', 5, null);

        $this->assertCount(4, $h['baris']);
    }

    public function test_seluruh_data_hanya_menghitung_tim_yang_diminta(): void
    {
        $h = LaporanSales::buat('total', 'sales', null, null, 'seluruh data');

        $this->assertSame('Total penjualan seluruh data: Rp 16.250.000 dari 5 transaksi (11 unit).', $h['kalimat']);
    }

    public function test_tidak_ada_data(): void
    {
        $h = LaporanSales::buat(
            'total', 'sales',
            CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-01-31'),
            'Januari 2026'
        );

        $this->assertSame('Tidak ada data penjualan Januari 2026.', $h['kalimat']);
        $this->assertFalse($h['ada_data']);
        $this->assertSame([], $h['baris']);
    }

    public function test_format_baris_untuk_tampilan(): void
    {
        $h = LaporanSales::buat('per_penjual', 'sales', $this->nov1, $this->nov30, 'November 2026');

        $this->assertSame([
            ['Sari', '2', '5', 'Rp 10.900.000'],
            ['Citra', '2', '3', 'Rp 3.100.000'],
        ], LaporanSales::formatBaris($h));

        $d = LaporanSales::buat('detail', 'sales', $this->nov1, $this->nov30, 'November 2026', '', 5, 1);
        $this->assertSame(
            [['25/11/2026', 'Printer', '1', 'Rp 2.400.000', 'Rp 2.400.000', 'Citra']],
            LaporanSales::formatBaris($d)
        );
    }

    public function test_jenis_tidak_dikenal_melempar_error(): void
    {
        $this->expectException(InvalidArgumentException::class);

        LaporanSales::buat('aneh', 'sales', null, null, 'seluruh data');
    }
}