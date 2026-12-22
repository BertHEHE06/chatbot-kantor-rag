<?php

namespace Tests\Feature;

use App\Models\Salary;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ChatGajiTimSayaTest extends TestCase
{
    use RefreshDatabase;

    private const TOLAK = 'Maaf, Anda tidak memiliki akses ke informasi gaji yang diminta.';

    /** @var array<string, User> */
    private array $user = [];

    protected function setUp(): void
    {
        parent::setUp();

        $data = [
            'sari' => ['staff', 'sales', 7500000],
            'citra' => ['staff', 'sales', 6500000],
            'budi' => ['manager', 'sales', 15000000],
            'rina' => ['staff', 'it', 7000000],
            'eko' => ['staff', 'it', 6800000],
            'andi' => ['manager', 'it', 14000000],
            'dewi' => ['hr', 'it', 12000000],
        ];

        foreach ($data as $nama => [$role, $team, $gaji]) {
            $u = User::factory()->create(['name' => ucfirst($nama), 'role' => $role, 'team' => $team]);
            Salary::create(['user_id' => $u->id, 'amount' => $gaji]);
            $this->user[$nama] = $u;
        }
    }

    private function tanya(string $penanya, string $namaOrang, string $pertanyaan)
    {
        Http::fake([
            '*/klasifikasi' => Http::response(['jenis' => 'gaji', 'nama_orang' => $namaOrang]),
        ]);

        return $this->actingAs($this->user[$penanya])
            ->postJson(route('chat.kirim'), ['pertanyaan' => $pertanyaan]);
    }

    public function test_manager_sales_staff_saya_hanya_staff_timnya(): void
    {
        $r = $this->tanya('budi', 'staff saya', 'berapa semua gaji staff saya?');

        $r->assertOk()
            ->assertJsonPath('jenis', 'gaji')
            ->assertJsonPath('tabel.baris', [['Citra', 'Rp 6.500.000'], ['Sari', 'Rp 7.500.000']])
            ->assertJsonPath('tabel.total_baris', 2);
        $this->assertStringNotContainsString('Rina', $r->getContent());
    }

    public function test_nama_kosong_tapi_kalimat_staff_saya_tetap_staff_timnya(): void
    {
        $r = $this->tanya('budi', '', 'berapa semua gaji staff saya?');

        $r->assertOk()
            ->assertJsonPath('tabel.baris', [['Citra', 'Rp 6.500.000'], ['Sari', 'Rp 7.500.000']]);
    }

    public function test_manager_it_tim_saya_tanpa_dirinya_sendiri(): void
    {
        $r = $this->tanya('andi', 'tim saya', 'gaji tim saya berapa');

        $r->assertOk()
            ->assertJsonPath('tabel.baris', [['Eko', 'Rp 6.800.000'], ['Rina', 'Rp 7.000.000']]);
        $this->assertStringNotContainsString('Rp 14.000.000', $r->getContent());
    }

    #[DataProvider('permintaanTidakSah')]
    public function test_permintaan_tim_saya_tidak_sah_ditolak(string $penanya, string $nama, string $kalimat): void
    {
        $r = $this->tanya($penanya, $nama, $kalimat);

        $r->assertOk()
            ->assertJsonPath('jawaban', self::TOLAK)
            ->assertJsonPath('tabel', null);
        $this->assertStringNotContainsString('Rp', $r->getContent());
    }

    public static function permintaanTidakSah(): array
    {
        return [
            'staff sales minta staff saya' => ['sari', 'staff saya', 'gaji staff saya berapa'],
            'staff sales minta tim saya' => ['sari', 'tim saya', 'gaji tim saya berapa'],
            'staff it minta tim saya' => ['rina', 'tim saya', 'gaji tim saya berapa'],
            'hr tidak punya staff' => ['dewi', 'staff saya', 'gaji staff saya berapa'],
            'staff saya dan orang lain' => ['budi', 'staff saya dan dewi', 'gaji staff saya dan gaji dewi'],
            'saya dan staff saya' => ['budi', 'saya dan staff saya', 'gaji saya dan staff saya'],
            'staff saya dan manager tim lain' => ['budi', 'staff saya dan manager it', 'gaji staff saya dan manager it'],
        ];
    }
}