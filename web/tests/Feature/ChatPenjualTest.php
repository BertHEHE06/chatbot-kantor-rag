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

    private const TIDAK_DITEMUKAN = 'Nama penjual tidak ditemukan di tim sales. Tulis nama depannya, misalnya "penjualan [nama] November".';
    private const SATU_NAMA = 'Saat ini baru bisa satu nama penjual per pertanyaan. Tanyakan satu per satu, atau minta "penjualan per penjual".';
    private const PENGECUALIAN = 'Filter pengecualian penjual (selain atau kecuali) belum tersedia. Coba minta "penjualan per penjual".';

    private User $sari;
    private User $citra;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sari = User::factory()->create(['name' => 'Sari Staff Sales', 'role' => 'staff', 'team' => 'sales']);
        $this->citra = User::factory()->create(['name' => 'Citra Staff Sales', 'role' => 'staff', 'team' => 'sales']);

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

    private function fakeAi(string $penjual, string $jenis = 'total'): void
    {
        Http::fake([
            '*/klasifikasi' => Http::response(['jenis' => 'sales', 'nama_orang' => '']),
            '*/filter-sales' => Http::response([
                'periode' => 'bulan_tertentu', 'bulan' => 11, 'tahun' => 2026, 'kuartal' => 0,
                'tanggal_mulai' => '', 'tanggal_akhir' => '',
                'produk_disebut' => '', 'produk' => '', 'jenis' => $jenis,
                'jumlah' => 5, 'minta_excel' => false, 'penjual' => $penjual,
                'tanggal_valid' => true, 'error' => false,
            ]),
        ]);
    }

    private function tanya(string $pertanyaan, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->sari)
            ->postJson(route('chat.kirim'), ['pertanyaan' => $pertanyaan])
            ->assertOk();
    }

    public function test_saya_hanya_menghitung_transaksi_milik_sendiri(): void
    {
        $this->fakeAi('saya');

        $jawaban = $this->tanya('penjualan saya november')->json('jawaban');

        $this->assertStringContainsString('Anda', $jawaban);
        $this->assertStringContainsString('Rp 700.000', $jawaban);
        $this->assertStringNotContainsString('Rp 3.100.000', $jawaban);
    }

    public function test_semua_tetap_seluruh_tim(): void
    {
        $this->fakeAi('semua');

        $jawaban = $this->tanya('penjualan november')->json('jawaban');

        $this->assertStringContainsString('Rp 3.100.000', $jawaban);
        $this->assertStringNotContainsString('Anda', $jawaban);
    }

    public function test_nama_penjual_menyaring_transaksi_orang_itu(): void
    {
        $this->fakeAi('orang_lain');

        $jawaban = $this->tanya('penjualan citra november')->json('jawaban');

        $this->assertStringContainsString('Total penjualan Citra', $jawaban);
        $this->assertStringContainsString('Rp 2.400.000', $jawaban);
    }

    public function test_nama_tetap_dipakai_walau_model_mengisi_semua(): void
    {
        $this->fakeAi('semua');

        $jawaban = $this->tanya('penjualan Citra november')->json('jawaban');

        $this->assertStringContainsString('Rp 2.400.000', $jawaban);
        $this->assertStringNotContainsString('Rp 3.100.000', $jawaban);
    }

    public function test_nama_yang_tidak_ada_tidak_menampilkan_data_tim(): void
    {
        $this->fakeAi('orang_lain');

        $this->tanya('penjualan joko november')
            ->assertJsonPath('jawaban', self::TIDAK_DITEMUKAN)
            ->assertJsonPath('tabel', null);
    }

    public function test_nama_di_luar_tim_sales_tidak_ditemukan(): void
    {
        User::factory()->create(['name' => 'Rina Staff IT', 'role' => 'staff', 'team' => 'it']);
        $this->fakeAi('semua');

        $this->tanya('penjualan rina november')
            ->assertJsonPath('jawaban', self::TIDAK_DITEMUKAN)
            ->assertJsonPath('tabel', null);
    }

    public function test_dua_nama_ditolak(): void
    {
        $this->fakeAi('semua');

        $this->tanya('penjualan sari dan citra november')
            ->assertJsonPath('jawaban', self::SATU_NAMA)
            ->assertJsonPath('tabel', null);
    }

    public function test_pengecualian_nama_ditolak(): void
    {
        $this->fakeAi('orang_lain');

        $this->tanya('penjualan selain citra november')
            ->assertJsonPath('jawaban', self::PENGECUALIAN)
            ->assertJsonPath('tabel', null);
    }

    public function test_menyebut_nama_sendiri_dijawab_sebagai_anda(): void
    {
        $this->fakeAi('orang_lain');

        $jawaban = $this->tanya('penjualan sari november')->json('jawaban');

        $this->assertStringContainsString('Total penjualan Anda', $jawaban);
        $this->assertStringContainsString('Rp 700.000', $jawaban);
    }

    public function test_per_penjual_untuk_satu_nama_dijawab_sebagai_total(): void
    {
        $this->fakeAi('orang_lain', 'per_penjual');

        $jawaban = $this->tanya('penjualan citra november')->json('jawaban');

        $this->assertStringContainsString('Total penjualan Citra', $jawaban);
    }

    public function test_pilihan_saya_disimpan_di_filter_pesan(): void
    {
        $this->fakeAi('saya');

        $this->tanya('penjualan saya november');

        $pesan = Pesan::where('user_id', $this->sari->id)->firstOrFail();
        $this->assertSame('saya', $pesan->filter['penjual']);
    }

    public function test_penjual_bernama_disimpan_di_filter_pesan(): void
    {
        $this->fakeAi('orang_lain');

        $this->tanya('penjualan citra november');

        $pesan = Pesan::where('user_id', $this->sari->id)->firstOrFail();
        $this->assertSame('nama', $pesan->filter['penjual']);
        $this->assertSame($this->citra->id, $pesan->filter['penjual_id']);
    }

    public function test_manager_sales_tanpa_transaksi_sendiri_mendapat_tidak_ada_data(): void
    {
        $this->fakeAi('saya');
        $manager = User::factory()->create(['name' => 'Budi Manager Sales', 'role' => 'manager', 'team' => 'sales']);

        $r = $this->tanya('penjualan saya november', $manager);

        $this->assertStringContainsString('Tidak ada data penjualan Anda', $r->json('jawaban'));
        $r->assertJsonPath('tabel', null);
    }

    public function test_staff_it_tetap_tidak_boleh_melihat_penjualan_per_nama(): void
    {
        $rina = User::factory()->create(['name' => 'Rina Staff IT', 'role' => 'staff', 'team' => 'it']);
        $this->fakeAi('orang_lain');

        $this->tanya('penjualan citra november', $rina)
            ->assertJsonPath('jawaban', 'Maaf, Anda tidak memiliki akses ke data penjualan.')
            ->assertJsonPath('tabel', null);
    }
    
    public function test_excel_penjual_bernama_memakai_nama_dan_hanya_datanya(): void
    {
        $this->fakeAi('orang_lain');
        $id = $this->tanya('penjualan citra november')->json('pesan_id');

        $r = $this->get(route('chat.excel', $id));
        $r->assertOk();

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($tmp, $r->streamedContent());
        $x = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx())->load($tmp);
        unlink($tmp);

        foreach (['Rekap', 'Per Penjual', 'Detail'] as $sheet) {
            $judul = $x->getSheetByName($sheet)->getCell('A1')->getValue();

            $this->assertStringContainsString('Citra', $judul);
            $this->assertStringNotContainsString('Anda', $judul);
        }

        // Hanya satu transaksi milik Citra
        $this->assertNotNull($x->getSheetByName('Detail')->getCell('A4')->getValue());
        $this->assertNull($x->getSheetByName('Detail')->getCell('A5')->getValue());
    }
    
    public function test_lanjutan_tanpa_nama_mengingat_penjual_sebelumnya(): void
    {
        $this->fakeAi('orang_lain');
        $this->tanya('penjualan citra november');

        $jawaban = $this->tanya('kalau bulan ini?')->json('jawaban');

        $this->assertStringContainsString('Total penjualan Citra', $jawaban);
    }

    public function test_lanjutan_tetap_ingat_walau_model_mengisi_semua(): void
    {
        $this->fakeAi('semua');
        $this->tanya('penjualan citra november');

        $jawaban = $this->tanya('terus bulan oktober gimana?')->json('jawaban');

        $this->assertStringContainsString('Total penjualan Citra', $jawaban);
    }

    public function test_lanjutan_berantai_tetap_penjual_yang_sama(): void
    {
        $this->fakeAi('orang_lain');
        $this->tanya('penjualan citra november');
        $this->tanya('kalau bulan ini?');
        $this->tanya('kalau bulan oktober?');

        $jawaban = $this->tanya('kalau keyboard?')->json('jawaban');

        $this->assertStringContainsString('Total penjualan Citra', $jawaban);
    }

    public function test_lanjutan_menyebut_semua_tidak_mewarisi_nama(): void
    {
        $this->fakeAi('semua');
        $this->tanya('penjualan citra november');

        $jawaban = $this->tanya('kalau semua?')->json('jawaban');

        $this->assertStringContainsString('Rp 3.100.000', $jawaban);
    }

    public function test_lanjutan_dengan_nama_tak_dikenal_tidak_mewarisi_nama(): void
    {
        $this->fakeAi('orang_lain');
        $this->tanya('penjualan citra november');

        $this->tanya('kalau joko?')->assertJsonPath('jawaban', self::TIDAK_DITEMUKAN);
    }

    public function test_pertanyaan_lengkap_tidak_mewarisi_nama(): void
    {
        $this->fakeAi('semua');
        $this->tanya('penjualan citra november');

        $jawaban = $this->tanya('penjualan november')->json('jawaban');

        $this->assertStringContainsString('Rp 3.100.000', $jawaban);
        
    }
    
    public function test_nama_penjual_yang_masuk_isian_produk_diabaikan(): void
    {
        Http::fake([
            '*/klasifikasi' => Http::response(['jenis' => 'sales', 'nama_orang' => '']),
            '*/filter-sales' => Http::response([
                'periode' => 'bulan_tertentu', 'bulan' => 11, 'tahun' => 2026, 'kuartal' => 0,
                'tanggal_mulai' => '', 'tanggal_akhir' => '',
                'produk_disebut' => 'citra', 'produk' => '', 'jenis' => 'total',
                'jumlah' => 5, 'minta_excel' => false, 'penjual' => 'orang_lain',
                'tanggal_valid' => true, 'error' => false,
            ]),
        ]);
        $this->tanya('penjualan citra november');

        $jawaban = $this->tanya('kalau bulan ini?')->json('jawaban');

        $this->assertStringContainsString('Total penjualan Citra', $jawaban);
    }
}