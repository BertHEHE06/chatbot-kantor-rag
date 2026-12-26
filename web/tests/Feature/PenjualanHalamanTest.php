<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PenjualanHalamanTest extends TestCase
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

        // November: Rp 3.100.000, 2 transaksi, 3 unit. Desember: Rp 350.000.
        $this->jual($this->sari, '2026-11-10', 'Keyboard', 2, 350000);
        $this->jual($this->citra, '2026-11-25', 'Printer', 1, 2400000);
        $this->jual($this->sari, '2026-12-01', 'Keyboard', 1, 350000);
        // Tim IT: tidak boleh tampil
        $this->jual($rina, '2026-11-15', 'Server Rak', 1, 20000000, 'it');
    }

    private function jual(User $penjual, string $tanggal, string $produk, int $unit, int $harga, string $team = 'sales'): void
    {
        Sale::create([
            'sale_date' => $tanggal,
            'product' => $produk,
            'quantity' => $unit,
            'unit_price' => $harga,
            'total' => $unit * $harga,
            'team' => $team,
            'user_id' => $penjual->id,
        ]);
    }

    private function buka(array $query = [])
    {
        return $this->actingAs($this->sari)->get(route('penjualan', $query))->assertOk();
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('penjualan'))->assertRedirect(route('login'));
    }

    public function test_selain_tim_sales_ditolak(): void
    {
        foreach ([['staff', 'it'], ['manager', 'it'], ['hr', 'it'], ['admin', 'it']] as [$role, $team]) {
            $user = User::factory()->create(['role' => $role, 'team' => $team]);

            $this->actingAs($user)->get(route('penjualan'))->assertForbidden();
        }
    }

    public function test_tanpa_filter_menampilkan_bulan_berjalan(): void
    {
        $this->buka()->assertViewHas('ringkasan', ['omzet' => 350000, 'transaksi' => 1, 'unit' => 1]);
    }

    public function test_filter_bulan_hanya_data_tim_sales(): void
    {
        $this->buka(['bulan' => '2026-11'])
            ->assertViewHas('ringkasan', ['omzet' => 3100000, 'transaksi' => 2, 'unit' => 3])
            ->assertSee('Rp 2.400.000')
            ->assertDontSee('Server Rak');
    }

    public function test_filter_produk(): void
    {
        $this->buka(['bulan' => '2026-11', 'produk' => 'Printer'])
            ->assertViewHas('ringkasan', ['omzet' => 2400000, 'transaksi' => 1, 'unit' => 1]);
    }

    public function test_filter_penjual(): void
    {
        $this->buka(['bulan' => '2026-11', 'penjual' => $this->sari->id])
            ->assertViewHas('ringkasan', ['omzet' => 700000, 'transaksi' => 1, 'unit' => 2]);
    }

    public function test_sepuluh_baris_per_halaman(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->jual($this->sari, '2026-10-05', 'Keyboard', 1, 350000);
        }

        $this->buka(['bulan' => '2026-10'])
            ->assertViewHas('transaksi', fn ($p) => $p->total() === 12 && $p->count() === 10);

        $this->buka(['bulan' => '2026-10', 'page' => 2])
            ->assertViewHas('transaksi', fn ($p) => $p->count() === 2);
    }

    public function test_bulan_ngawur_kembali_ke_bulan_berjalan(): void
    {
        foreach (['2026-13', 'abc', ['x']] as $ngawur) {
            $this->buka(['bulan' => $ngawur])
                ->assertViewHas('ringkasan', ['omzet' => 350000, 'transaksi' => 1, 'unit' => 1]);
        }
    }

    public function test_menu_hanya_untuk_tim_sales(): void
    {
        $this->actingAs($this->sari)->get(route('chat'))->assertSee('Data Penjualan');

        $it = User::factory()->create(['role' => 'staff', 'team' => 'it']);
        $this->actingAs($it)->get(route('chat'))->assertDontSee('Data Penjualan');
    }
}