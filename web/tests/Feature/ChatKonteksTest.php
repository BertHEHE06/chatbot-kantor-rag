<?php

namespace Tests\Feature;

use App\Models\Pesan;
use App\Models\Salary;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatKonteksTest extends TestCase
{
    use RefreshDatabase;

    private User $sari;
    private User $budi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sari = User::factory()->create(['name' => 'Sari', 'role' => 'staff', 'team' => 'sales']);
        $this->budi = User::factory()->create(['name' => 'Budi', 'role' => 'manager', 'team' => 'sales']);
        Salary::create(['user_id' => $this->sari->id, 'amount' => 7500000]);
        Salary::create(['user_id' => $this->budi->id, 'amount' => 15000000]);
    }

    private function simpan(User $u, string $pertanyaan, string $jenis): void
    {
        Pesan::create([
            'user_id' => $u->id,
            'pertanyaan' => $pertanyaan,
            'jawaban' => 'x',
            'jenis' => $jenis,
            'sumber' => null,
        ]);
    }

    private function fakeSemua(string $jenis, string $namaOrang = ''): void
    {
        Http::fake([
            '*/klasifikasi' => Http::response(['jenis' => $jenis, 'nama_orang' => $namaOrang]),
            '*/filter-sales' => Http::response([
                'error' => false, 'periode' => 'semua', 'bulan' => 0, 'tahun' => 0, 'kuartal' => 0,
                'tanggal_mulai' => '', 'tanggal_akhir' => '', 'produk_disebut' => '', 'produk' => '',
                'jenis' => 'total', 'jumlah' => 5, 'minta_excel' => false, 'penjual' => 'semua',
                'tanggal_valid' => true,
            ]),
            '*/tanya-sop' => Http::response(['jawaban' => 'ok', 'sumber' => []]),
        ]);
    }

    private function tanya(User $u, string $pertanyaan)
    {
        return $this->actingAs($u)->postJson(route('chat.kirim'), ['pertanyaan' => $pertanyaan]);
    }

    private function riwayatDikirimKe(string $akhiranUrl): ?array
    {
        $dikirim = null;
        Http::assertSent(function (Request $r) use ($akhiranUrl, &$dikirim) {
            if (str_ends_with($r->url(), $akhiranUrl)) {
                $dikirim = $r['riwayat'] ?? null;

                return true;
            }

            return false;
        });

        return $dikirim;
    }

    public function test_klasifikasi_menerima_dua_pertanyaan_terakhir_urut_lama_ke_baru(): void
    {
        $this->simpan($this->sari, 'p1', 'sop');
        $this->simpan($this->sari, 'p2', 'sales');
        $this->simpan($this->sari, 'p3', 'sop');
        $this->fakeSemua('sop');

        $this->tanya($this->sari, 'kalau 3 hari?')->assertOk();

        $this->assertSame(['p2', 'p3'], $this->riwayatDikirimKe('/klasifikasi'));
    }

    public function test_hanya_pesan_sop_dan_sales_yang_ikut(): void
    {
        $this->simpan($this->sari, 'q-sop', 'sop');
        $this->simpan($this->sari, 'q-gaji', 'gaji');
        $this->simpan($this->sari, 'q-error', 'error');
        $this->simpan($this->sari, 'q-lain', 'lainnya');
        $this->simpan($this->sari, 'q-sales', 'sales');
        $this->fakeSemua('sop');

        $this->tanya($this->sari, 'lanjut')->assertOk();

        $this->assertSame(['q-sop', 'q-sales'], $this->riwayatDikirimKe('/klasifikasi'));
    }

    public function test_pesan_milik_user_lain_tidak_ikut(): void
    {
        $this->simpan($this->budi, 'milik-budi', 'sales');
        $this->simpan($this->sari, 'milik-sari', 'sales');
        $this->fakeSemua('sop');

        $this->tanya($this->sari, 'lanjut')->assertOk();

        $this->assertSame(['milik-sari'], $this->riwayatDikirimKe('/klasifikasi'));
    }

    public function test_tanpa_riwayat_dikirim_daftar_kosong(): void
    {
        $this->fakeSemua('sop');

        $this->tanya($this->sari, 'halo')->assertOk();

        $this->assertSame([], $this->riwayatDikirimKe('/klasifikasi'));
    }

    public function test_pertanyaan_panjang_dipotong_dua_ratus_karakter(): void
    {
        $this->simpan($this->sari, str_repeat('a', 300), 'sop');
        $this->fakeSemua('sop');

        $this->tanya($this->sari, 'lanjut')->assertOk();

        $this->assertSame([str_repeat('a', 200)], $this->riwayatDikirimKe('/klasifikasi'));
    }

    public function test_filter_sales_menerima_riwayat(): void
    {
        $this->simpan($this->sari, 'penjualan printer bulan lalu', 'sales');
        $this->fakeSemua('sales');

        $this->tanya($this->sari, 'kalau bulan ini?')->assertOk();

        $this->assertSame(['penjualan printer bulan lalu'], $this->riwayatDikirimKe('/filter-sales'));
    }

    public function test_tanya_sop_menerima_riwayat(): void
    {
        $this->simpan($this->sari, 'berapa hari cuti tahunan', 'sop');
        $this->fakeSemua('sop');

        $this->tanya($this->sari, 'kalau untuk karyawan baru?')->assertOk();

        $this->assertSame(['berapa hari cuti tahunan'], $this->riwayatDikirimKe('/tanya-sop'));
    }

    public function test_gaji_tidak_pernah_diselesaikan_dari_konteks(): void
    {
        $this->simpan($this->sari, 'gaji budi', 'gaji');
        $this->simpan($this->sari, 'penjualan printer', 'sales');
        $this->fakeSemua('gaji', 'dia');

        $r = $this->tanya($this->sari, 'dia gajinya berapa?');

        $r->assertOk()
            ->assertJsonPath('jawaban', 'Maaf, Anda tidak memiliki akses ke informasi gaji yang diminta.')
            ->assertJsonPath('tabel', null);
        $this->assertStringNotContainsString('Rp', $r->getContent());
    }

    public function test_nama_dari_konteks_tidak_dipakai_untuk_gaji(): void
    {
        $citra = User::factory()->create(['name' => 'Citra', 'role' => 'staff', 'team' => 'sales']);
        Salary::create(['user_id' => $citra->id, 'amount' => 6500000]);
        $this->simpan($this->budi, 'total penjualan bu citra kemarin', 'sales');
        $this->fakeSemua('gaji', 'bu citra');

        $r = $this->tanya($this->budi, 'gaji dia berapa?');

        $r->assertOk()
            ->assertJsonPath('jawaban', 'Maaf, Anda tidak memiliki akses ke informasi gaji yang diminta.')
            ->assertJsonPath('tabel', null);
        $this->assertStringNotContainsString('Rp', $r->getContent());
    }

    public function test_nama_yang_disebut_di_pertanyaan_sekarang_tetap_dijawab(): void
    {
        $citra = User::factory()->create(['name' => 'Citra', 'role' => 'staff', 'team' => 'sales']);
        Salary::create(['user_id' => $citra->id, 'amount' => 6500000]);
        $this->simpan($this->budi, 'total penjualan bu citra kemarin', 'sales');
        $this->fakeSemua('gaji', 'bu citra');

        $r = $this->tanya($this->budi, 'gaji bu citra berapa?');

        $r->assertOk()->assertJsonPath('jawaban', 'Gaji Citra: Rp 6.500.000.');
    }
}