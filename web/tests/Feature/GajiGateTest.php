<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class GajiGateTest extends TestCase
{
    use RefreshDatabase;

    private function buat(string $role, string $team, string $nama): User
    {
        return User::factory()->create(['name' => $nama, 'role' => $role, 'team' => $team]);
    }

    private function boleh(User $penanya, User $target): bool
    {
        return Gate::forUser($penanya)->allows('view-salary', $target);
    }

    public function test_staff_boleh_melihat_gaji_sendiri(): void
    {
        $sari = $this->buat('staff', 'sales', 'Sari');

        $this->assertTrue($this->boleh($sari, $sari));
    }

    public function test_manager_boleh_melihat_gaji_sendiri(): void
    {
        $budi = $this->buat('manager', 'sales', 'Budi');

        $this->assertTrue($this->boleh($budi, $budi));
    }

    public function test_hr_boleh_melihat_gaji_sendiri(): void
    {
        // Team HR di tes ini tidak berpengaruh, Gate HR tidak melihat team.
        $dewi = $this->buat('hr', 'it', 'Dewi');

        $this->assertTrue($this->boleh($dewi, $dewi));
    }

    public function test_staff_tidak_boleh_melihat_gaji_rekan_atau_orang_lain(): void
    {
        $sari = $this->buat('staff', 'sales', 'Sari');
        $citra = $this->buat('staff', 'sales', 'Citra');
        $budi = $this->buat('manager', 'sales', 'Budi');

        $this->assertFalse($this->boleh($sari, $citra));
        $this->assertFalse($this->boleh($sari, $budi));
    }

    public function test_manager_boleh_gaji_staff_timnya(): void
    {
        $budi = $this->buat('manager', 'sales', 'Budi');
        $sari = $this->buat('staff', 'sales', 'Sari');

        $this->assertTrue($this->boleh($budi, $sari));
    }

    public function test_manager_tidak_boleh_gaji_manager_lain_atau_staff_tim_lain(): void
    {
        $budi = $this->buat('manager', 'sales', 'Budi');
        $andi = $this->buat('manager', 'it', 'Andi');
        $rina = $this->buat('staff', 'it', 'Rina');

        $this->assertFalse($this->boleh($budi, $andi));
        $this->assertFalse($this->boleh($budi, $rina));
    }

    public function test_hr_boleh_gaji_semua(): void
    {
        $dewi = $this->buat('hr', 'it', 'Dewi');
        $andi = $this->buat('manager', 'it', 'Andi');
        $sari = $this->buat('staff', 'sales', 'Sari');

        $this->assertTrue($this->boleh($dewi, $andi));
        $this->assertTrue($this->boleh($dewi, $sari));
    }
}