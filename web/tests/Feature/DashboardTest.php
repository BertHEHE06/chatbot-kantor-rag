<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $sari;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-17 10:00:00'));

        $this->sari = User::factory()->create(['name' => 'Sari', 'role' => 'staff', 'team' => 'sales']);
        $rina = User::factory()->create(['name' => 'Rina', 'role' => 'staff', 'team' => 'it']);

        // Desember berjalan: Rp 6.000.000. Periode sama November (1-17): Rp 4.000.000.
        foreach (['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04', '2026-12-05', '2026-12-06'] as $tanggal) {
            $this->jual($this->sari, $tanggal, 'Keyboard', 1);
        }
        $this->jual($this->sari, '2026-11-17', 'Printer', 4);
        $this->jual($this->sari, '2026-11-18', 'Printer', 7); // di luar periode pembanding
        $this->jual($rina, '2026-12-10', 'Server', 50, 'it');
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

    private function buka(User $user)
    {
        return $this->actingAs($user)->get(route('dashboard'))->assertOk();
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_sales_melihat_ringkasan_dibanding_periode_sama(): void
    {
        $this->assertSame(
            ['omzet' => 6000000, 'transaksi' => 6, 'unit' => 6, 'persen' => 50],
            $this->buka($this->sari)->viewData('ringkasan'),
        );
    }

    public function test_bulan_lalu_kosong_tidak_menghitung_persen(): void
    {
        $this->travelTo(Carbon::parse('2027-03-10 10:00:00'));

        $this->assertNull($this->buka($this->sari)->viewData('ringkasan')['persen']);
    }

    public function test_lima_transaksi_terakhir_hanya_tim_sales(): void
    {
        $halaman = $this->buka($this->sari)->assertDontSee('Server');
        $terbaru = $halaman->viewData('terbaru');

        $this->assertCount(5, $terbaru);
        $this->assertSame('2026-12-06', substr((string) $terbaru->first()->sale_date, 0, 10));
    }

    public function test_selain_sales_tidak_mendapat_angka(): void
    {
        foreach ([['staff', 'it'], ['manager', 'it'], ['hr', 'it'], ['admin', 'it']] as [$role, $team]) {
            $user = User::factory()->create(['role' => $role, 'team' => $team]);

            $this->assertNull($this->buka($user)->assertDontSee('Omzet')->viewData('ringkasan'));
        }
    }

    public function test_contoh_pertanyaan_sesuai_akses(): void
    {
        $buat = fn (string $role, string $team) => $this->buka(
            User::factory()->create(['role' => $role, 'team' => $team])
        )->viewData('contoh');

        $this->assertContains('Total penjualan saya bulan ini', $buat('staff', 'sales'));
        $this->assertContains('Gaji semua staff saya', $buat('manager', 'sales'));
        $this->assertContains('Gaji saya berapa?', $buat('staff', 'it'));
        $this->assertStringNotContainsString('penjual', mb_strtolower(implode(' ', $buat('manager', 'it'))));
        $this->assertContains('Gaji semua staff sales', $buat('hr', 'it'));
        $this->assertSame([], $buat('admin', 'it'));
    }

    public function test_contoh_menjadi_tautan_ke_chat(): void
    {
        $this->buka($this->sari)
            ->assertSee(route('chat', ['tanya' => 'Gaji saya berapa?']), false);
    }
}