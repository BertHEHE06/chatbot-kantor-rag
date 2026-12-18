<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatKirimTest extends TestCase
{
    use RefreshDatabase;

    private const TOLAK_GAJI = 'Maaf, Anda tidak memiliki akses ke informasi gaji yang diminta.';

    private function buatUser(string $role, ?string $team): User
    {
        return User::factory()->create(['role' => $role, 'team' => $team]);
    }

    private function fakeAi(array $klasifikasi, array $sop = ['jawaban' => 'x', 'sumber' => []]): void
    {
        Http::fake([
            '*klasifikasi*' => Http::response($klasifikasi),
            '*tanya-sop*' => Http::response($sop),
        ]);
    }

    private function tanya(User $user, string $teks)
    {
        return $this->actingAs($user)->postJson(route('chat.kirim'), ['pertanyaan' => $teks]);
    }

    public function test_sop_mengembalikan_jawaban_dan_sumber_serta_tersimpan(): void
    {
        $user = $this->buatUser('staff', 'sales');
        $this->fakeAi(
            ['jenis' => 'sop', 'nama_orang' => ''],
            ['jawaban' => 'Karyawan berhak 12 hari kerja.', 'sumber' => ['SOP-HR-001 - Pasal 2.1']]
        );

        $this->tanya($user, 'cuti tahunan dapat berapa hari')
            ->assertOk()
            ->assertJson([
                'jenis' => 'sop',
                'jawaban' => 'Karyawan berhak 12 hari kerja.',
                'sumber' => ['SOP-HR-001 - Pasal 2.1'],
            ]);

        $this->assertDatabaseCount('pesan', 1);
        $this->assertDatabaseHas('pesan', ['user_id' => $user->id, 'jenis' => 'sop']);
    }

    public function test_staff_it_ditolak_untuk_sales(): void
    {
        $user = $this->buatUser('staff', 'it');
        $this->fakeAi(['jenis' => 'sales', 'nama_orang' => '']);

        $this->tanya($user, 'berapa total penjualan bulan lalu')
            ->assertOk()
            ->assertJson([
                'jenis' => 'sales',
                'jawaban' => 'Maaf, Anda tidak memiliki akses ke data penjualan.',
            ]);
    }

    public function test_staff_sales_ditolak_untuk_gaji_manager_sales(): void
    {
        $user = $this->buatUser('staff', 'sales');
        $this->buatUser('manager', 'sales');
        $this->fakeAi(['jenis' => 'gaji', 'nama_orang' => 'manager sales']);

        $this->tanya($user, 'gaji manager sales berapa')
            ->assertOk()
            ->assertJson(['jenis' => 'gaji', 'jawaban' => self::TOLAK_GAJI]);
    }

    public function test_manager_sales_boleh_gaji_staff_sales(): void
    {
        $manager = $this->buatUser('manager', 'sales');
        $this->buatUser('staff', 'sales');
        $this->fakeAi(['jenis' => 'gaji', 'nama_orang' => '']);

        $this->tanya($manager, 'gaji staff sales berapa')
            ->assertOk()
            ->assertJson(['jenis' => 'gaji'])
            ->assertJsonMissing(['jawaban' => self::TOLAK_GAJI]);
    }

    public function test_pertanyaan_gaji_tanpa_target_ditolak(): void
    {
        $user = $this->buatUser('staff', 'sales');
        $this->fakeAi(['jenis' => 'gaji', 'nama_orang' => '']);

        $this->tanya($user, 'gaji berapa')
            ->assertOk()
            ->assertJson(['jenis' => 'gaji', 'jawaban' => self::TOLAK_GAJI]);
    }

    public function test_lainnya_memberi_pesan_tetap(): void
    {
        $user = $this->buatUser('staff', 'it');
        $this->fakeAi(['jenis' => 'lainnya', 'nama_orang' => '']);

        $this->tanya($user, 'halo')
            ->assertOk()
            ->assertJson([
                'jenis' => 'lainnya',
                'jawaban' => 'Saya hanya bisa membantu soal aturan perusahaan, penjualan, dan gaji sesuai akses Anda.',
            ]);
    }

    public function test_fastapi_mati_menghasilkan_jenis_error_dan_tersimpan(): void
    {
        $user = $this->buatUser('staff', 'sales');
        Http::fake(fn () => throw new ConnectionException('mati'));

        $this->tanya($user, 'cuti tahunan dapat berapa hari')
            ->assertOk()
            ->assertJson(['jenis' => 'error']);

        $this->assertDatabaseHas('pesan', ['user_id' => $user->id, 'jenis' => 'error']);
    }

    public function test_pertanyaan_kosong_atau_spasi_saja_ditolak_422(): void
    {
        $user = $this->buatUser('staff', 'sales');

        $this->tanya($user, '')->assertStatus(422)->assertJsonValidationErrors('pertanyaan');
        $this->tanya($user, '   ')->assertStatus(422)->assertJsonValidationErrors('pertanyaan');
        $this->assertDatabaseCount('pesan', 0);
    }

    public function test_pertanyaan_lebih_500_karakter_ditolak_422(): void
    {
        $user = $this->buatUser('staff', 'sales');

        $this->tanya($user, str_repeat('a', 501))
            ->assertStatus(422)
            ->assertJsonValidationErrors('pertanyaan');
    }

    public function test_admin_tidak_boleh_memakai_chat(): void
    {
        $admin = $this->buatUser('admin', null);

        $this->tanya($admin, 'halo')->assertForbidden();
        $this->assertDatabaseCount('pesan', 0);
    }
}