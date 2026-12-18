<?php

namespace Tests\Feature;

use App\Models\Pesan;
use App\Models\Salary;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatGajiTest extends TestCase
{
    use RefreshDatabase;

    private const TOLAK = 'Maaf, Anda tidak memiliki akses ke informasi gaji yang diminta.';

    private User $sari;
    private User $citra;
    private User $budi;
    private User $rina;
    private User $eko;
    private User $andi;
    private User $dewi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sari = User::factory()->create(['name' => 'Sari', 'role' => 'staff', 'team' => 'sales']);
        $this->citra = User::factory()->create(['name' => 'Citra', 'role' => 'staff', 'team' => 'sales']);
        $this->budi = User::factory()->create(['name' => 'Budi', 'role' => 'manager', 'team' => 'sales']);
        $this->rina = User::factory()->create(['name' => 'Rina', 'role' => 'staff', 'team' => 'it']);
        $this->eko = User::factory()->create(['name' => 'Eko', 'role' => 'staff', 'team' => 'it']);
        $this->andi = User::factory()->create(['name' => 'Andi', 'role' => 'manager', 'team' => 'it']);
        // Team HR di tes ini tidak berpengaruh, Gate HR tidak melihat team.
        $this->dewi = User::factory()->create(['name' => 'Dewi', 'role' => 'hr', 'team' => 'it']);

        Salary::create(['user_id' => $this->sari->id, 'amount' => 7500000]);
        Salary::create(['user_id' => $this->citra->id, 'amount' => 6500000]);
        Salary::create(['user_id' => $this->budi->id, 'amount' => 15000000]);
        Salary::create(['user_id' => $this->rina->id, 'amount' => 7000000]);
        Salary::create(['user_id' => $this->eko->id, 'amount' => 6800000]);
        Salary::create(['user_id' => $this->andi->id, 'amount' => 14000000]);
    }

    private function tanya(User $penanya, string $namaOrang, string $pertanyaan)
    {
        Http::fake([
            '*/klasifikasi' => Http::response(['jenis' => 'gaji', 'nama_orang' => $namaOrang]),
        ]);

        return $this->actingAs($penanya)->postJson(route('chat.kirim'), ['pertanyaan' => $pertanyaan]);
    }

    public function test_staff_melihat_gaji_sendiri_lewat_kata_saya(): void
    {
        $r = $this->tanya($this->sari, 'saya', 'berapa gaji saya');

        $r->assertOk();
        $r->assertJsonPath('jenis', 'gaji');
        $r->assertJsonPath('jawaban', 'Gaji Anda: Rp 7.500.000.');
        $r->assertJsonPath('tabel', null);
    }

    public function test_nama_kosong_tapi_kalimat_memuat_saya_dianggap_gaji_sendiri(): void
    {
        $r = $this->tanya($this->sari, '', 'berapa gaji saya bulan ini');

        $r->assertJsonPath('jawaban', 'Gaji Anda: Rp 7.500.000.');
    }

    public function test_nama_kosong_tanpa_saya_ditolak(): void
    {
        $r = $this->tanya($this->sari, '', 'berapa gaji?');

        $r->assertJsonPath('jawaban', self::TOLAK);
    }

    public function test_manager_melihat_satu_staff_timnya(): void
    {
        $r = $this->tanya($this->budi, 'Sari', 'berapa gaji sari');

        $r->assertJsonPath('jawaban', 'Gaji Sari: Rp 7.500.000.');
    }

    public function test_manager_melihat_kelompok_staff_timnya_dalam_tabel(): void
    {
        $r = $this->tanya($this->budi, 'staff sales', 'gaji semua staff sales');

        $r->assertJsonPath('jawaban', 'Ada 2 orang yang gajinya Anda minta.');
        $r->assertJsonPath('tabel.kolom', ['Nama', 'Gaji']);
        $r->assertJsonPath('tabel.baris', [['Citra', 'Rp 6.500.000'], ['Sari', 'Rp 7.500.000']]);
        $r->assertJsonPath('tabel.total_baris', 2);
    }

    public function test_manager_meminta_tim_lain_ditolak_tanpa_angka(): void
    {
        $r = $this->tanya($this->budi, 'staff it', 'gaji semua staff it');

        $r->assertJsonPath('jawaban', self::TOLAK);
        $r->assertJsonPath('tabel', null);
        $this->assertStringNotContainsString('Rp', $r->getContent());
    }

    public function test_hr_melihat_gaji_manager(): void
    {
        $this->tanya($this->dewi, 'Andi', 'gaji andi')
            ->assertJsonPath('jawaban', 'Gaji Andi: Rp 14.000.000.');
    }

    public function test_hr_melihat_kelompok_lintas_tim_dalam_tabel(): void
    {
        $r = $this->tanya($this->dewi, 'staff it', 'gaji semua staff it');

        $r->assertJsonPath('tabel.baris', [['Eko', 'Rp 6.800.000'], ['Rina', 'Rp 7.000.000']]);
    }

    public function test_staff_meminta_gaji_orang_lain_ditolak_tanpa_angka(): void
    {
        $r = $this->tanya($this->sari, 'Citra', 'berapa gaji citra');

        $r->assertJsonPath('jawaban', self::TOLAK);
        $this->assertStringNotContainsString('Rp', $r->getContent());
    }

    public function test_orang_tanpa_data_gaji_diberi_keterangan(): void
    {
        $tanpaGaji = User::factory()->create(['name' => 'Joko', 'role' => 'staff', 'team' => 'it']);

        $this->tanya($this->dewi, 'Joko', 'gaji joko')
            ->assertJsonPath('jawaban', 'Data gaji Joko belum tersedia.');
        $this->assertNotNull($tanpaGaji->id);
    }

    public function test_kelompok_dengan_satu_orang_tanpa_gaji_diberi_tanda_strip(): void
    {
        Salary::where('user_id', $this->citra->id)->delete();

        $r = $this->tanya($this->dewi, 'staff sales', 'gaji semua staff sales');

        $r->assertJsonPath('tabel.baris', [['Citra', '-'], ['Sari', 'Rp 7.500.000']]);
    }
}