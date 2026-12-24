<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatBandingTest extends TestCase
{
    use RefreshDatabase;

    private User $sari;
    private User $citra;

    protected function setUp(): void
    {
        parent::setUp();
        // Hari ini dikunci: November sudah penuh, Desember masih berjalan.
        $this->travelTo(Carbon::parse('2026-12-17 10:00:00'));

        $this->sari = User::factory()->create(['name' => 'Sari', 'role' => 'staff', 'team' => 'sales']);
        $this->citra = User::factory()->create(['name' => 'Citra', 'role' => 'staff', 'team' => 'sales']);

        // Oktober Rp 3.000.000, November Rp 3.750.000
        $this->jual($this->sari, '2026-10-05', 'Printer', 2000000);
        $this->jual($this->citra, '2026-10-08', 'Keyboard', 1000000);
        $this->jual($this->citra, '2026-11-09', 'Keyboard', 2250000);
        $this->jual($this->sari, '2026-11-20', 'Printer', 1500000);

        Http::fake([
            '*/klasifikasi' => Http::response(['jenis' => 'sales', 'nama_orang' => '']),
        ]);
    }

    private function jual(User $penjual, string $tanggal, string $produk, int $total): void
    {
        Sale::create([
            'sale_date' => $tanggal,
            'product' => $produk,
            'quantity' => 1,
            'unit_price' => $total,
            'total' => $total,
            'team' => 'sales',
            'user_id' => $penjual->id,
        ]);
    }

    private function tanya(string $pertanyaan, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->sari)
            ->postJson(route('chat.kirim'), ['pertanyaan' => $pertanyaan])
            ->assertOk();
    }

    public function test_dua_bulan_diurutkan_lama_ke_baru_tanpa_model_filter(): void
    {
        $this->tanya('bandingkan penjualan November dan Oktober')
            ->assertJsonPath('jawaban', 'Omzet November 2026 Rp 3.750.000, naik 25,0% (Rp 750.000) dari Oktober 2026 Rp 3.000.000.')
            ->assertJsonPath('tabel.kolom', ['Produk', 'Oktober 2026', 'November 2026', 'Selisih', 'Naik/turun'])
            ->assertJsonPath('tabel.baris', [
                ['Keyboard', 'Rp 1.000.000', 'Rp 2.250.000', '+Rp 1.250.000', '+125,0%'],
                ['Printer', 'Rp 2.000.000', 'Rp 1.500.000', '-Rp 500.000', '-25,0%'],
                ['Total', 'Rp 3.000.000', 'Rp 3.750.000', '+Rp 750.000', '+25,0%'],
            ])
            ->assertJsonPath('tabel.excel', false);

        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/filter-sales'));
    }

    public function test_bulan_angka_dan_nama_penjual(): void
    {
        $this->tanya('bandingkan penjualan citra bulan 10 vs 11')
            ->assertJsonPath('tabel.baris', [
                ['Keyboard', 'Rp 1.000.000', 'Rp 2.250.000', '+Rp 1.250.000', '+125,0%'],
                ['Total', 'Rp 1.000.000', 'Rp 2.250.000', '+Rp 1.250.000', '+125,0%'],
            ]);
    }

    public function test_filter_produk(): void
    {
        $this->tanya('perbandingan printer Oktober dengan November')
            ->assertJsonPath('tabel.baris', [
                ['Printer', 'Rp 2.000.000', 'Rp 1.500.000', '-Rp 500.000', '-25,0%'],
                ['Total', 'Rp 2.000.000', 'Rp 1.500.000', '-Rp 500.000', '-25,0%'],
            ]);
    }

    public function test_satu_bulan_saja_ditanya_balik(): void
    {
        $res = $this->tanya('bandingkan penjualan November')->assertJsonPath('tabel', null);

        $this->assertStringContainsString('dua bulan', $res->json('jawaban'));
    }

    public function test_kata_tak_dikenal_tidak_menampilkan_data_tim(): void
    {
        $res = $this->tanya('bandingkan penjualan joko Oktober dan November')->assertJsonPath('tabel', null);

        $this->assertStringContainsString('joko', $res->json('jawaban'));
    }

    public function test_bulan_berjalan_diberi_catatan(): void
    {
        $this->jual($this->sari, '2026-12-01', 'Printer', 500000);

        $res = $this->tanya('bandingkan penjualan bulan ini dengan bulan lalu');

        $this->assertStringContainsString('belum penuh', $res->json('jawaban'));
    }

    public function test_tim_it_tetap_ditolak(): void
    {
        $it = User::factory()->create(['name' => 'Rina', 'role' => 'staff', 'team' => 'it']);

        $res = $this->tanya('bandingkan penjualan Oktober dan November', $it)->assertJsonPath('tabel', null);

        $this->assertStringStartsWith('Maaf', $res->json('jawaban'));
        $this->assertStringNotContainsString('Rp', $res->json('jawaban'));
    }

    public function test_dua_bulan_tanpa_kata_bandingkan_tetap_dibandingkan(): void
    {
        $this->tanya('kalau bulan Oktober dengan November?')
            ->assertJsonPath('tabel.kolom', ['Produk', 'Oktober 2026', 'November 2026', 'Selisih', 'Naik/turun']);
    }

    public function test_tahun_lalu_hanya_berlaku_untuk_bulan_yang_disebut(): void
    {
        $this->tanya('kalau bulan November tahun ini dengan Oktober tahun lalu?')
            ->assertJsonPath('tabel.kolom', ['Produk', 'Oktober 2025', 'November 2026', 'Selisih', 'Naik/turun']);
    }
}