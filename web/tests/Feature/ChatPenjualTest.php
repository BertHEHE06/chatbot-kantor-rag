<?php

namespace Tests\Feature;

use App\Models\Pesan;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatPenjualTest extends TestCase
{
    use RefreshDatabase;

    private User $sari;
    private User $citra;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sari = User::factory()->create(['name' => 'Sari', 'role' => 'staff', 'team' => 'sales']);
        $this->citra = User::factory()->create(['name' => 'Citra', 'role' => 'staff', 'team' => 'sales']);

        // November 2026: Sari 1 transaksi (2 unit, Rp 700.000), Citra 1 transaksi (1 unit, Rp 2.400.000)
        $this->jual('2026-11-10', 'Keyboard', 2, 350000, $this->sari);
        $this->jual('2026-11-25', 'Printer', 1, 2400000, $this->citra);
    }

    private function jual(string $tgl, string $produk, int $qty, int $harga, User $penjual): void
    {
        Sale::create([
            'sale_date' => $tgl,
            'product' => $produk,
            'quantity' => $qty,
            'unit_price' => $harga,
            'total' => $qty * $harga,
            'team' => 'sales',
            'user_id' => $penjual->id,
        ]);
    }

    private function fakeAi(string $penjual): void
    {
        Http::fake([
            '*/klasifikasi' => Http::response(['jenis' => 'sales', 'nama_orang' => '']),
            '*/filter-sales' => Http::response([
                'periode' => 'bulan_tertentu', 'bulan' => 11, 'tahun' => 2026, 'kuartal' => 0,
                'tanggal_mulai' => '', 'tanggal_akhir' => '',
                'produk_disebut' => '', 'produk' => '', 'jenis' => 'total',
                'jumlah' => 5, 'minta_excel' => false, 'penjual' => $penjual,
                'tanggal_valid' => true, 'error' => false,
            ]),
        ]);
    }

    public function test_saya_hanya_menghitung_transaksi_milik_sendiri(): void
    {
        $this->fakeAi('saya');

        $r = $this->actingAs($this->sari)->postJson(route('chat.kirim'), ['pertanyaan' => 'penjualan saya november']);

        $r->assertOk();
        $this->assertStringContainsString('Anda', $r->json('jawaban'));
        $this->assertStringContainsString('Rp 700.000', $r->json('jawaban'));
        $this->assertStringNotContainsString('Rp 3.100.000', $r->json('jawaban'));
    }

    public function test_semua_tetap_seluruh_tim(): void
    {
        $this->fakeAi('semua');

        $r = $this->actingAs($this->sari)->postJson(route('chat.kirim'), ['pertanyaan' => 'penjualan november']);

        $this->assertStringContainsString('Rp 3.100.000', $r->json('jawaban'));
        $this->assertStringNotContainsString('Anda', $r->json('jawaban'));
    }

    public function test_menyebut_orang_lain_dijawab_belum_tersedia_tanpa_tabel(): void
    {
        $this->fakeAi('orang_lain');

        $r = $this->actingAs($this->sari)->postJson(route('chat.kirim'), ['pertanyaan' => 'penjualan citra november']);

        $r->assertOk();
        $r->assertJsonPath('jenis', 'sales');
        $r->assertJsonPath('jawaban', 'Filter per nama penjual belum tersedia. Coba minta "penjualan per penjual" untuk melihat semua penjual, atau "penjualan saya" untuk milik Anda.');
        $r->assertJsonPath('tabel', null);
    }

    public function test_pilihan_penjual_disimpan_di_filter_pesan(): void
    {
        $this->fakeAi('saya');

        $this->actingAs($this->sari)->postJson(route('chat.kirim'), ['pertanyaan' => 'penjualan saya november']);

        $pesan = Pesan::where('user_id', $this->sari->id)->firstOrFail();
        $this->assertSame('saya', $pesan->filter['penjual']);
    }

    public function test_manager_sales_tanpa_transaksi_sendiri_mendapat_tidak_ada_data(): void
    {
        $this->fakeAi('saya');
        $manager = User::factory()->create(['name' => 'Budi', 'role' => 'manager', 'team' => 'sales']);

        $r = $this->actingAs($manager)->postJson(route('chat.kirim'), ['pertanyaan' => 'penjualan saya november']);

        $r->assertOk();
        $this->assertStringContainsString('Tidak ada data penjualan Anda', $r->json('jawaban'));
        $r->assertJsonPath('tabel', null);
    }
}