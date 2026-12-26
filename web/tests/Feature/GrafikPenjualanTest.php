<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class GrafikPenjualanTest extends TestCase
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
        $rina = User::factory()->create(['name' => 'Rina', 'role' => 'staff', 'team' => 'it']);

        $this->jual($this->sari, '2026-12-02', 'Keyboard', 1);
        $this->jual($this->citra, '2026-12-10', 'Printer', 2);
        $this->jual($this->sari, '2026-11-17', 'Keyboard', 2);
        $this->jual($this->sari, '2025-12-31', 'Keyboard', 9);
        $this->jual($rina, '2026-12-05', 'Server', 50, 'it');
    }

    private function jual(User $penjual, string $tanggal, string $produk, int $unit, string $team = 'sales'): void
    {
        Sale::create([
            'sale_date' => $tanggal,
            'product' => $produk,
            'quantity' => $unit,
            'unit_price' => 1000000,
            'total' => $unit * 1000000,
            'team' => $team,
            'user_id' => $penjual->id,
        ]);
    }

    private function grafik(array $query = []): array
    {
        return $this->actingAs($this->sari)
            ->get(route('penjualan', ['tab' => 'grafik'] + $query))
            ->assertOk()
            ->viewData('grafik');
    }

    public function test_tab_data_tidak_memuat_grafik(): void
    {
        $this->actingAs($this->sari)->get(route('penjualan'))
            ->assertOk()
            ->assertViewHas('grafik', null)
            ->assertSee('Grafik')
            ->assertSee('<table', false)
            ->assertDontSee('grafik-tren');
    }

    public function test_tren_dua_belas_bulan_hanya_tim_sales(): void
    {
        $tren = $this->grafik()['tren'];

        $this->assertCount(12, $tren['label']);
        $this->assertSame(2000000, $tren['nilai'][10]);
        $this->assertSame(3000000, $tren['nilai'][11]);
        $this->assertSame(5000000, array_sum($tren['nilai']));
        $this->assertTrue($tren['berjalan']);
    }

    public function test_tren_mengikuti_produk_dan_penjual(): void
    {
        $this->assertSame(3000000, array_sum($this->grafik(['produk' => 'Keyboard'])['tren']['nilai']));
        $this->assertSame(2000000, array_sum($this->grafik(['penjual' => $this->citra->id])['tren']['nilai']));
    }

    public function test_tren_berakhir_di_bulan_tanggal_sampai(): void
    {
        $tren = $this->grafik(['sampai' => '2026-11-30'])['tren'];

        $this->assertSame(9000000, $tren['nilai'][0]);
        $this->assertSame(2000000, $tren['nilai'][11]);
        $this->assertFalse($tren['berjalan']);
    }

    public function test_produk_dan_penjual_mengikuti_periode(): void
    {
        $bulanIni = $this->grafik();
        $this->assertSame(['Printer', 'Keyboard'], $bulanIni['produk']['label']);
        $this->assertSame([2000000, 1000000], $bulanIni['produk']['nilai']);
        $this->assertSame(['Citra', 'Sari'], $bulanIni['penjual']['label']);

        $rentang = $this->grafik(['dari' => '2026-12-01', 'sampai' => '2026-12-05']);
        $this->assertSame(['Keyboard'], $rentang['produk']['label']);
        $this->assertSame([1000000], $rentang['produk']['nilai']);
    }

    public function test_warna_produk_tidak_berubah_karena_urutan(): void
    {
        $sebelum = $this->grafik()['produk'];
        $this->jual($this->sari, '2026-12-11', 'Keyboard', 5);
        $sesudah = $this->grafik()['produk'];

        $this->assertSame(
            array_combine($sebelum['label'], $sebelum['warna'])['Keyboard'],
            array_combine($sesudah['label'], $sesudah['warna'])['Keyboard'],
        );
    }

    public function test_pindah_tab_membawa_filter(): void
    {
        $this->actingAs($this->sari)->get(route('penjualan', ['tab' => 'grafik', 'produk' => 'Keyboard']))
            ->assertSee('produk=Keyboard', false)
            ->assertSee('name="tab" value="grafik"', false);
    }

    public function test_tab_grafik_ditolak_untuk_selain_sales(): void
    {
        $it = User::factory()->create(['role' => 'staff', 'team' => 'it']);

        $this->actingAs($it)->get(route('penjualan', ['tab' => 'grafik']))->assertForbidden();
    }
}