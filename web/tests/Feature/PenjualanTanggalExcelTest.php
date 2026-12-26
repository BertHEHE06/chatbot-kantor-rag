<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class PenjualanTanggalExcelTest extends TestCase
{
    use RefreshDatabase;

    private User $sari;
    private User $citra;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-17 10:00:00'));

        $this->sari = User::factory()->create(['name' => 'Sari', 'role' => 'staff', 'team' => 'sales']);
        $this->citra = User::factory()->create(['name' => 'Citra', 'role' => 'staff', 'team' => 'sales']);

        // Agustus: 14 dan 26 ada di luar rentang 15-25
        $this->jual($this->sari, '2026-08-14', 'Laptop', 1);
        $this->jual($this->sari, '2026-08-15', 'Laptop', 2);
        $this->jual($this->citra, '2026-08-25', 'Laptop', 3);
        $this->jual($this->citra, '2026-08-20', 'Printer', 4);
        $this->jual($this->sari, '2026-08-26', 'Laptop', 5);
        $this->jual($this->sari, '2026-12-01', 'Laptop', 6);
    }

    private function jual(User $penjual, string $tanggal, string $produk, int $unit): void
    {
        Sale::create([
            'sale_date' => $tanggal,
            'product' => $produk,
            'quantity' => $unit,
            'unit_price' => 1000000,
            'total' => $unit * 1000000,
            'team' => 'sales',
            'user_id' => $penjual->id,
        ]);
    }

    private function buka(array $query)
    {
        return $this->actingAs($this->sari)->get(route('penjualan', $query))->assertOk();
    }

    private function ringkasan(int $transaksi, int $unit): array
    {
        return ['omzet' => $unit * 1000000, 'transaksi' => $transaksi, 'unit' => $unit];
    }

    private function unduh(array $query): Spreadsheet
    {
        $isi = $this->actingAs($this->sari)->get(route('penjualan.excel', $query))->assertOk()->streamedContent();
        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($file, $isi);
        $excel = (new Xlsx())->load($file);
        unlink($file);

        return $excel;
    }

    public function test_rentang_tanggal_termasuk_kedua_ujung(): void
    {
        $this->buka(['dari' => '2026-08-15', 'sampai' => '2026-08-25'])
            ->assertViewHas('ringkasan', $this->ringkasan(3, 9));
    }

    public function test_tanggal_mengalahkan_bulan(): void
    {
        $this->buka(['bulan' => '2026-12', 'dari' => '2026-08-15', 'sampai' => '2026-08-15'])
            ->assertViewHas('ringkasan', $this->ringkasan(1, 2));
    }

    public function test_hanya_dari_berarti_sampai_hari_ini(): void
    {
        $this->buka(['dari' => '2026-08-26'])->assertViewHas('ringkasan', $this->ringkasan(2, 11));
    }

    public function test_hanya_sampai_berarti_dari_awal_bulan_itu(): void
    {
        $this->buka(['sampai' => '2026-08-15'])->assertViewHas('ringkasan', $this->ringkasan(2, 3));
    }

    public function test_urutan_terbalik_diberi_catatan_dan_memakai_bulan(): void
    {
        $this->buka(['dari' => '2026-08-25', 'sampai' => '2026-08-15'])
            ->assertSee('Tanggal Sampai lebih awal dari tanggal Dari')
            ->assertViewHas('ringkasan', $this->ringkasan(1, 6));
    }

    public function test_tanggal_ngawur_diabaikan(): void
    {
        foreach (['2026-02-30', 'abc', ['x']] as $ngawur) {
            $this->buka(['dari' => $ngawur])->assertViewHas('ringkasan', $this->ringkasan(1, 6));
        }
    }

    public function test_excel_mengikuti_rentang_tanggal(): void
    {
        $query = ['dari' => '2026-08-15', 'sampai' => '2026-08-25'];

        $this->actingAs($this->sari)->get(route('penjualan.excel', $query))
            ->assertDownload('penjualan-15-25-agustus-2026.xlsx');

        $excel = $this->unduh($query);
        $this->assertStringContainsString('15–25 Agustus 2026', $excel->getSheetByName('Rekap')->getCell('A1')->getValue());
        // 3 baris judul + 3 transaksi
        $this->assertSame(6, $excel->getSheetByName('Detail')->getHighestDataRow());
    }

    public function test_excel_mengikuti_produk_dan_penjual(): void
    {
        $excel = $this->unduh([
            'dari' => '2026-08-15', 'sampai' => '2026-08-25',
            'produk' => 'Laptop', 'penjual' => $this->citra->id,
        ]);

        $this->assertSame(4, $excel->getSheetByName('Detail')->getHighestDataRow());
        $this->assertStringContainsString('Laptop Citra', $excel->getSheetByName('Rekap')->getCell('A1')->getValue());
    }

    public function test_tombol_excel_membawa_filter_dan_hilang_saat_kosong(): void
    {
        $this->buka(['dari' => '2026-08-15', 'sampai' => '2026-08-25'])
            ->assertSee('Download Excel')
            ->assertSee('dari=2026-08-15', false);

        $this->buka(['dari' => '2026-07-01', 'sampai' => '2026-07-31'])->assertDontSee('Download Excel');
    }

    public function test_excel_ditolak_untuk_tamu_dan_selain_sales(): void
    {
        $this->get(route('penjualan.excel'))->assertRedirect(route('login'));

        $it = User::factory()->create(['role' => 'staff', 'team' => 'it']);
        $this->actingAs($it)->get(route('penjualan.excel'))->assertForbidden();
    }
}