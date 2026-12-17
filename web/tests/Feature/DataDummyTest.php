<?php

namespace Tests\Feature;

use App\Models\Salary;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\SalarySeeder;
use Database\Seeders\SaleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DataDummyTest extends TestCase
{
    use RefreshDatabase;

    public function test_ada_tiga_staff_sales_dan_tiga_staff_it(): void
    {
        $this->seed(UserSeeder::class);

        $this->assertSame(3, User::where('role', 'staff')->where('team', 'sales')->count());
        $this->assertSame(3, User::where('role', 'staff')->where('team', 'it')->count());
    }

    public function test_semua_user_selain_admin_punya_gaji(): void
    {
        $this->seed(UserSeeder::class);
        $this->seed(SalarySeeder::class);

        $this->assertSame(User::where('role', '!=', 'admin')->count(), Salary::count());
    }

    public function test_penjualan_dibuat_dari_staff_sales_sampai_kemarin(): void
    {
        $this->seed(UserSeeder::class);
        $this->seed(SaleSeeder::class);

        $this->assertGreaterThan(1500, Sale::count());
        $this->assertSame('2025-01-01', Sale::min('sale_date'));

        $terakhir = Sale::max('sale_date');
        $this->assertLessThanOrEqual(now()->subDay()->toDateString(), $terakhir);
        $this->assertGreaterThanOrEqual(now()->subDays(4)->toDateString(), $terakhir);

        $bukanStaffSales = Sale::whereDoesntHave('user', function ($q) {
            $q->where('role', 'staff')->where('team', 'sales');
        })->count();
        $this->assertSame(0, $bukanStaffSales);

        $this->assertSame(0, Sale::whereRaw('total <> quantity * unit_price')->count());

        $akhirPekan = Sale::pluck('sale_date')->unique()->filter(fn ($t) => $t->isWeekend())->count();
        $this->assertSame(0, $akhirPekan);
    }

    public function test_seed_ulang_menghasilkan_data_yang_sama(): void
    {
        $this->seed(UserSeeder::class);
        $this->seed(SaleSeeder::class);
        $jumlah = Sale::count();
        $omzet = Sale::sum('total');

        $this->seed(SaleSeeder::class);

        $this->assertSame($jumlah, Sale::count());
        $this->assertEquals($omzet, Sale::sum('total'));
    }
}