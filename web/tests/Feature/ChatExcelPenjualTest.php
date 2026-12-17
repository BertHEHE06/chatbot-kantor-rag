<?php

namespace Tests\Feature;

use App\Models\Pesan;
use App\Models\Sale;
use App\Models\User;
use App\Support\ExcelSales;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class ChatExcelPenjualTest extends TestCase
{
    use RefreshDatabase;

    private const FILTER_NOVEMBER = [
        'periode' => 'rentang',
        'tanggal_mulai' => '2026-11-01',
        'tanggal_akhir' => '2026-11-30',
        'produk' => '',
        'jenis' => 'total',
        'jumlah' => 5,
    ];

    private User $sari;
    private User $citra;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sari = User::factory()->create(['name' => 'Sari', 'role' => 'staff', 'team' => 'sales']);
        $this->citra = User::factory()->create(['name' => 'Citra', 'role' => 'staff', 'team' => 'sales']);

        // November 2026: Sari 1 transaksi (4 unit, Rp 3.000.000), Citra 1 transaksi (6 unit, Rp 2.100.000)
        $this->jual('2026-11-05', 'Router WiFi', 4, 750000, $this->sari);
        $this->jual('2026-11-12', 'Keyboard', 6, 350000, $this->citra);
    }

    private function jual(string $tgl, string $produk, int $qty, int $harga, User $penjual): void
    {
        Sale::create([
            'sale_date' => $tgl,
            'product' => $produk,
            'quantity' => $qty,
            'unit_price' => $harga,
            'total' => $qty * $harga,
            'team' => 'sales',
            'user_id' => $penjual->id,
        ]);
    }

    private function pesan(User $user, array $filter): Pesan
    {
        return Pesan::create([
            'user_id' => $user->id,
            'pertanyaan' => 'penjualan november 2026',
            'jawaban' => 'jawaban contoh',
            'jenis' => 'sales',
            'sumber' => [],
            'tabel' => [
                'kolom' => ['Produk', 'Unit', 'Omzet'],
                'baris' => [['Router WiFi', '4', 'Rp 3.000.000']],
                'total_baris' => 1,
            ],
            'filter' => $filter,
        ]);
    }

    private function unduh(User $user, Pesan $pesan): Spreadsheet
    {
        $r = $this->actingAs($user)->get(route('chat.excel', ['pesan' => $pesan->id]));
        $r->assertOk();

        $file = tempnam(sys_get_temp_dir(), 'xls');
        file_put_contents($file, $r->streamedContent());
        $x = (new Xlsx())->load($file);
        unlink($file);

        return $x;
    }

    public function test_excel_buat_dengan_penjual_hanya_memuat_milik_penjual_di_tiga_sheet(): void
    {
        $x = ExcelSales::buat(
            'sales',
            CarbonImmutable::parse('2026-11-01'),
            CarbonImmutable::parse('2026-11-30'),
            'November 2026',
            '',
            penjualId: $this->sari->id,
        );

        $rekap = $x->getSheetByName('Rekap');
        $this->assertSame('Total penjualan Anda November 2026: Rp 3.000.000 dari 1 transaksi (4 unit).', $rekap->getCell('A1')->getValue());

        $perPenjual = $x->getSheetByName('Per Penjual');
        $this->assertSame('Sari', $perPenjual->getCell('A4')->getValue());
        $this->assertNull($perPenjual->getCell('A5')->getValue());

        $detail = $x->getSheetByName('Detail');
        $this->assertSame('Router WiFi', $detail->getCell('B4')->getValue());
        $this->assertSame('Sari', $detail->getCell('F4')->getValue());
        $this->assertNull($detail->getCell('A5')->getValue());
    }

    public function test_unduh_pesan_saya_hanya_berisi_data_pemilik_pesan(): void
    {
        $pesan = $this->pesan($this->sari, self::FILTER_NOVEMBER + ['penjual' => 'saya']);

        $x = $this->unduh($this->sari, $pesan);

        $detail = $x->getSheetByName('Detail');
        $this->assertSame('Sari', $detail->getCell('F4')->getValue());
        $this->assertNull($detail->getCell('A5')->getValue());
        $this->assertStringContainsString('Anda', $x->getSheetByName('Rekap')->getCell('A1')->getValue());
    }

    public function test_unduh_pesan_tanpa_kunci_penjual_tetap_seluruh_tim(): void
    {
        // Pesan lama (sebelum fitur penjual) tidak punya kunci 'penjual'.
        $pesan = $this->pesan($this->sari, self::FILTER_NOVEMBER);

        $x = $this->unduh($this->sari, $pesan);

        $detail = $x->getSheetByName('Detail');
        $this->assertNotNull($detail->getCell('A5')->getValue());
        $this->assertStringNotContainsString('Anda', $x->getSheetByName('Rekap')->getCell('A1')->getValue());
    }
}