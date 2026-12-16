<?php

namespace Tests\Feature;

use App\Models\Pesan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PesanTest extends TestCase
{
    use RefreshDatabase;

    public function test_pesan_tersimpan_dengan_sumber_array(): void
    {
        $user = User::factory()->create(['role' => 'staff', 'team' => 'sales']);

        Pesan::create([
            'user_id' => $user->id,
            'pertanyaan' => 'cuti tahunan dapat berapa hari',
            'jawaban' => 'Karyawan berhak 12 hari kerja.',
            'jenis' => 'sop',
            'sumber' => ['SOP-HR-001 - Pasal 2.1'],
        ]);

        $this->assertSame(['SOP-HR-001 - Pasal 2.1'], $user->pesan()->first()->sumber);
    }
}