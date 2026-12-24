<?php

namespace Tests\Feature;

use App\Models\Pesan;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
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
            ->assertJsonPath('tabel.angka.0', ['Keyboard', 1000000, 2250000]);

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

    private function unduh(int $pesanId): Spreadsheet
    {
        $r = $this->actingAs($this->sari)->get(route('chat.excel', $pesanId))->assertOk();

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($tmp, $r->streamedContent());
        $x = (new Xlsx())->load($tmp);
        unlink($tmp);

        return $x;
    }

    public function test_excel_perbandingan_berisi_angka_yang_sama_dengan_chat(): void
    {
        $res = $this->tanya('bandingkan penjualan Oktober dan November');
        $sheet = $this->unduh($res->json('pesan_id'))->getSheetByName('Perbandingan');

        $this->assertSame($res->json('jawaban'), $sheet->getCell('A1')->getValue());
        $this->assertSame('Oktober 2026', $sheet->getCell('B3')->getValue());
        $this->assertSame('Keyboard', $sheet->getCell('A4')->getValue());
        $this->assertEquals(1000000, $sheet->getCell('B4')->getValue());
        $this->assertEquals(2250000, $sheet->getCell('C4')->getValue());
        $this->assertEquals(1250000, $sheet->getCell('D4')->getValue());
        $this->assertEquals(1.25, $sheet->getCell('E4')->getValue());
        $this->assertSame('Total', $sheet->getCell('A6')->getValue());
        $this->assertEquals(3750000, $sheet->getCell('C6')->getValue());
        $this->assertNull($sheet->getCell('A7')->getValue());
    }

    public function test_excel_perbandingan_bulan_lama_kosong_ditulis_baru(): void
    {
        $res = $this->tanya('bandingkan penjualan November tahun ini dengan Oktober tahun lalu');
        $sheet = $this->unduh($res->json('pesan_id'))->getSheetByName('Perbandingan');

        $this->assertEquals(0, $sheet->getCell('B4')->getValue());
        $this->assertSame('baru', $sheet->getCell('E4')->getValue());
    }

    public function test_excel_perbandingan_milik_orang_lain_tidak_ditemukan(): void
    {
        $id = $this->tanya('bandingkan penjualan Oktober dan November')->json('pesan_id');
        $this->assertNotNull(Pesan::find($id));

        $this->actingAs($this->citra)->get(route('chat.excel', $id))->assertNotFound();
    }
}