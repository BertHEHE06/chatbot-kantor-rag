<?php

namespace Tests\Feature;

use App\Models\Pesan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatRiwayatTest extends TestCase
{
    use RefreshDatabase;

    public function test_riwayat_hanya_milik_user_yang_login(): void
    {
        $a = User::factory()->create(['role' => 'staff', 'team' => 'sales']);
        $b = User::factory()->create(['role' => 'staff', 'team' => 'it']);
        Pesan::create(['user_id' => $a->id, 'pertanyaan' => 'milik-a', 'jawaban' => 'jawab-a', 'jenis' => 'sop']);
        Pesan::create(['user_id' => $b->id, 'pertanyaan' => 'milik-b', 'jawaban' => 'jawab-b', 'jenis' => 'sop']);

        $this->actingAs($b)->get(route('chat'))
            ->assertOk()
            ->assertViewHas('riwayat', fn ($r) => $r->pluck('pertanyaan')->all() === ['milik-b']);

        $this->actingAs($a)->get(route('chat'))
            ->assertViewHas('riwayat', fn ($r) => $r->pluck('pertanyaan')->all() === ['milik-a']);
    }

    public function test_hanya_50_pesan_terakhir_urut_lama_ke_baru(): void
    {
        $user = User::factory()->create(['role' => 'staff', 'team' => 'sales']);
        for ($i = 1; $i <= 60; $i++) {
            Pesan::create(['user_id' => $user->id, 'pertanyaan' => "p$i", 'jawaban' => 'j', 'jenis' => 'sop']);
        }

        $this->actingAs($user)->get(route('chat'))
            ->assertViewHas('riwayat', function ($r) {
                $daftar = $r->pluck('pertanyaan')->all();

                return count($daftar) === 50 && $daftar[0] === 'p11' && $daftar[49] === 'p60';
            });
    }

    public function test_admin_tidak_boleh_membuka_halaman_chat(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'team' => null]);

        $this->actingAs($admin)->get(route('chat'))->assertForbidden();
    }
}