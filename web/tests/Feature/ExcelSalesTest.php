<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\User;
use App\Support\ExcelSales;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class ExcelSalesTest extends TestCase
{
    use RefreshDatabase;

    private CarbonImmutable $nov1;
    private CarbonImmutable $nov30;
    private User $sari;

    protected function setUp(): void
    {
        parent::setUp();

        $this->nov1 = CarbonImmutable::parse('2026-11-01');
        $this->nov30 = CarbonImmutable::parse('2026-11-30');

        $this->sari = User::factory()->create(['name' => 'Sari', 'role' => 'staff', 'team' => 'sales']);
        $citra = User::factory()->create(['name' => 'Citra', 'role' => 'staff', 'team' => 'sales']);
        $rina = User::factory()->create(['name' => 'Rina', 'role' => 'staff', 'team' => 'it']);

        // November 2026, tim sales: omzet 14.000.000 dari 4 transaksi (8 unit)
        $this->jual('2026-11-03', 'Laptop Kantor', 1, 9500000, $this->sari);
        $this->jual('2026-11-10', 'Keyboard', 4, 350000, $this->sari);
        $this->jual('2026-11-20', 'Keyboard', 2, 350000, $citra);
        $this->jual('2026-11-25', 'Printer', 1, 2400000, $citra);
        // Di luar November
        $this->jual('2026-12-02', 'Router WiFi', 3, 750000, $this->sari);
        // Tim lain: tidak boleh ikut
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

    private function nilai(Spreadsheet $x, string $sheet, string $alamat): mixed
    {
        return $x->getSheetByName($sheet)->getCell($alamat)->getValue();
    }

    public function test_ada_tiga_sheet_rekap_per_penjual_dan_detail(): void
    {
        $x = ExcelSales::buat('sales', $this->nov1, $this->nov30, 'November 2026');

        $this->assertSame(['Rekap', 'Per Penjual', 'Detail'], $x->getSheetNames());
    }

    public function test_rekap_tanpa_produk_per_produk_dengan_angka_asli(): void
    {
        $x = ExcelSales::buat('sales', $this->nov1, $this->nov30, 'November 2026');

        $this->assertSame('Total penjualan November 2026: Rp 14.000.000 dari 4 transaksi (8 unit).', $this->nilai($x, 'Rekap', 'A1'));
        $this->assertSame(['Produk', 'Unit', 'Omzet'], [
            $this->nilai($x, 'Rekap', 'A3'), $this->nilai($x, 'Rekap', 'B3'), $this->nilai($x, 'Rekap', 'C3'),
        ]);
        $this->assertSame(['Laptop Kantor', 1, 9500000], [
            $this->nilai($x, 'Rekap', 'A4'), $this->nilai($x, 'Rekap', 'B4'), $this->nilai($x, 'Rekap', 'C4'),
        ]);
        $this->assertSame(['Printer', 1, 2400000], [
            $this->nilai($x, 'Rekap', 'A5'), $this->nilai($x, 'Rekap', 'B5'), $this->nilai($x, 'Rekap', 'C5'),
        ]);
        $this->assertSame(['Keyboard', 6, 2100000], [
            $this->nilai($x, 'Rekap', 'A6'), $this->nilai($x, 'Rekap', 'B6'), $this->nilai($x, 'Rekap', 'C6'),
        ]);
        $this->assertNull($this->nilai($x, 'Rekap', 'A7'));
        $this->assertSame('"Rp" #,##0', $x->getSheetByName('Rekap')->getStyle('C4')->getNumberFormat()->getFormatCode());
    }

    public function test_rekap_satu_produk_per_penjual(): void
    {
        $x = ExcelSales::buat('sales', $this->nov1, $this->nov30, 'November 2026', 'Keyboard');

        $this->assertSame('Total penjualan Keyboard November 2026: Rp 2.100.000 dari 2 transaksi (6 unit).', $this->nilai($x, 'Rekap', 'A1'));
        $this->assertSame(['Penjual', 'Unit', 'Omzet'], [
            $this->nilai($x, 'Rekap', 'A3'), $this->nilai($x, 'Rekap', 'B3'), $this->nilai($x, 'Rekap', 'C3'),
        ]);
        $this->assertSame(['Sari', 4, 1400000], [
            $this->nilai($x, 'Rekap', 'A4'), $this->nilai($x, 'Rekap', 'B4'), $this->nilai($x, 'Rekap', 'C4'),
        ]);
        $this->assertSame(['Citra', 2, 700000], [
            $this->nilai($x, 'Rekap', 'A5'), $this->nilai($x, 'Rekap', 'B5'), $this->nilai($x, 'Rekap', 'C5'),
        ]);
    }

    public function test_sheet_per_penjual_memuat_transaksi_unit_dan_omzet_tiap_penjual(): void
    {
        $x = ExcelSales::buat('sales', $this->nov1, $this->nov30, 'November 2026');

        $this->assertSame('Penjual terbaik November 2026 adalah Sari dengan omzet Rp 10.900.000.', $this->nilai($x, 'Per Penjual', 'A1'));
        $this->assertSame(['Penjual', 'Transaksi', 'Unit', 'Omzet'], [
            $this->nilai($x, 'Per Penjual', 'A3'), $this->nilai($x, 'Per Penjual', 'B3'),
            $this->nilai($x, 'Per Penjual', 'C3'), $this->nilai($x, 'Per Penjual', 'D3'),
        ]);
        $this->assertSame(['Sari', 2, 5, 10900000], [
            $this->nilai($x, 'Per Penjual', 'A4'), $this->nilai($x, 'Per Penjual', 'B4'),
            $this->nilai($x, 'Per Penjual', 'C4'), $this->nilai($x, 'Per Penjual', 'D4'),
        ]);
        $this->assertSame(['Citra', 2, 3, 3100000], [
            $this->nilai($x, 'Per Penjual', 'A5'), $this->nilai($x, 'Per Penjual', 'B5'),
            $this->nilai($x, 'Per Penjual', 'C5'), $this->nilai($x, 'Per Penjual', 'D5'),
        ]);
        // Penjual dari tim IT tidak ikut
        $this->assertNull($this->nilai($x, 'Per Penjual', 'A6'));
        $this->assertSame('"Rp" #,##0', $x->getSheetByName('Per Penjual')->getStyle('D4')->getNumberFormat()->getFormatCode());
    }

    public function test_sheet_per_penjual_mengikuti_produk_yang_dipilih(): void
    {
        $x = ExcelSales::buat('sales', $this->nov1, $this->nov30, 'November 2026', 'Keyboard');

        $this->assertSame('Penjual terbaik Keyboard November 2026 adalah Sari dengan omzet Rp 1.400.000.', $this->nilai($x, 'Per Penjual', 'A1'));
        $this->assertSame(['Sari', 1, 4, 1400000], [
            $this->nilai($x, 'Per Penjual', 'A4'), $this->nilai($x, 'Per Penjual', 'B4'),
            $this->nilai($x, 'Per Penjual', 'C4'), $this->nilai($x, 'Per Penjual', 'D4'),
        ]);
        $this->assertSame(['Citra', 1, 2, 700000], [
            $this->nilai($x, 'Per Penjual', 'A5'), $this->nilai($x, 'Per Penjual', 'B5'),
            $this->nilai($x, 'Per Penjual', 'C5'), $this->nilai($x, 'Per Penjual', 'D5'),
        ]);
    }

    public function test_detail_memuat_semua_transaksi_tim_sendiri_terbaru_dulu(): void
    {
        $x = ExcelSales::buat('sales', $this->nov1, $this->nov30, 'November 2026');
        $detail = $x->getSheetByName('Detail');

        $this->assertSame('Ada 4 transaksi November 2026 dengan total Rp 14.000.000.', $this->nilai($x, 'Detail', 'A1'));
        $this->assertSame(
            ['Tanggal', 'Produk', 'Jumlah', 'Harga satuan', 'Total', 'Penjual'],
            [
                $this->nilai($x, 'Detail', 'A3'), $this->nilai($x, 'Detail', 'B3'), $this->nilai($x, 'Detail', 'C3'),
                $this->nilai($x, 'Detail', 'D3'), $this->nilai($x, 'Detail', 'E3'), $this->nilai($x, 'Detail', 'F3'),
            ]
        );

        // Baris pertama: transaksi terbaru
        $this->assertSame('25/11/2026', $detail->getCell('A4')->getFormattedValue());
        $this->assertSame(
            ['Printer', 1, 2400000, 2400000, 'Citra'],
            [
                $this->nilai($x, 'Detail', 'B4'), $this->nilai($x, 'Detail', 'C4'), $this->nilai($x, 'Detail', 'D4'),
                $this->nilai($x, 'Detail', 'E4'), $this->nilai($x, 'Detail', 'F4'),
            ]
        );

        // Baris keempat: transaksi paling lama; transaksi tim IT tidak ikut
        $this->assertSame('03/11/2026', $detail->getCell('A7')->getFormattedValue());
        $this->assertSame('Laptop Kantor', $this->nilai($x, 'Detail', 'B7'));
        $this->assertNull($this->nilai($x, 'Detail', 'A8'));
    }

    public function test_detail_tidak_dibatasi_sepuluh_baris(): void
    {
        for ($i = 1; $i <= 8; $i++) {
            $this->jual('2026-11-05', 'Mouse', 1, 100000, $this->sari);
        }

        $x = ExcelSales::buat('sales', $this->nov1, $this->nov30, 'November 2026');

        // 12 transaksi: baris data 4 sampai 15
        $this->assertNotNull($this->nilai($x, 'Detail', 'A15'));
        $this->assertNull($this->nilai($x, 'Detail', 'A16'));
    }

    public function test_tidak_ada_data_memberi_pesan_tanpa_tabel(): void
    {
        $x = ExcelSales::buat(
            'sales',
            CarbonImmutable::parse('2026-01-01'),
            CarbonImmutable::parse('2026-01-31'),
            'Januari 2026'
        );

        foreach (['Rekap', 'Per Penjual', 'Detail'] as $sheet) {
            $this->assertSame('Tidak ada data penjualan Januari 2026.', $this->nilai($x, $sheet, 'A1'));
            $this->assertNull($this->nilai($x, $sheet, 'A3'));
        }
    }
}