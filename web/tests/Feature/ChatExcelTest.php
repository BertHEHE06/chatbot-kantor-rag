<?php

namespace Tests\Feature;

use App\Models\Pesan;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class ChatExcelTest extends TestCase
{
    use RefreshDatabase;

    private const FILTER_NOVEMBER = [
        'periode' => 'rentang',
        'tanggal_mulai' => '2026-11-01',
        'tanggal_akhir' => '2026-11-30',
        'produk' => '',
        'jenis' => 'total',
        'jumlah' => 5,
    ];

    private User $sari;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sari = User::factory()->create(['name' => 'Sari', 'role' => 'staff', 'team' => 'sales']);
        $rina = User::factory()->create(['name' => 'Rina', 'role' => 'staff', 'team' => 'it']);

        // November 2026, tim sales: Rp 5.100.000 dari 2 transaksi (10 unit)
        $this->jual('2026-11-05', 'Router WiFi', 4, 750000, $this->sari, 'sales');
        $this->jual('2026-11-12', 'Keyboard', 6, 350000, $this->sari, 'sales');
        // Tim IT: tidak boleh ikut
        $this->jual('2026-11-15', 'Server Rak', 1, 20000000, $rina, 'it');
    }

    private function jual(string $tgl, string $produk, int $qty, int $harga, User $penjual, string $team): void
    {
        Sale::create([
            'sale_date' => $tgl,
            'product' => $produk,
            'quantity' => $qty,
            'unit_price' => $harga,
            'total' => $qty * $harga,
            'team' => $team,
            'user_id' => $penjual->id,
        ]);
    }

    private function pesan(User $user, ?array $filter = self::FILTER_NOVEMBER, string $jenis = 'sales'): Pesan
    {
        return Pesan::create([
            'user_id' => $user->id,
            'pertanyaan' => 'penjualan november 2026',
            'jawaban' => 'jawaban contoh',
            'jenis' => $jenis,
            'sumber' => [],
            'tabel' => $filter === null ? null : [
                'kolom' => ['Produk', 'Unit', 'Omzet'],
                'baris' => [['Keyboard', '6', 'Rp 2.100.000']],
                'total_baris' => 1,
            ],
            'filter' => $filter,
        ]);
    }

    private function bukaExcel($response): Spreadsheet
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($tmp, $response->streamedContent());
        $x = (new Xlsx())->load($tmp);
        unlink($tmp);

        return $x;
    }

    public function test_pemilik_mengunduh_excel_berisi_data_tim_sendiri(): void
    {
        $pesan = $this->pesan($this->sari);

        $r = $this->actingAs($this->sari)->get(route('chat.excel', $pesan));

        $r->assertOk();
        $r->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('.xlsx', $r->headers->get('Content-Disposition'));

        $x = $this->bukaExcel($r);
        $this->assertSame(['Rekap', 'Per Penjual', 'Detail'], $x->getSheetNames());
        $this->assertSame(
            'Total penjualan November 2026: Rp 5.100.000 dari 2 transaksi (10 unit).',
            $x->getSheetByName('Rekap')->getCell('A1')->getValue()
        );
        // Transaksi tim IT tidak ikut: hanya 2 baris detail
        $this->assertNotNull($x->getSheetByName('Detail')->getCell('A5')->getValue());
        $this->assertNull($x->getSheetByName('Detail')->getCell('A6')->getValue());
    }

    public function test_periode_dihitung_dari_tanggal_pesan_dibuat(): void
    {
        $this->travelTo('2026-12-17 10:00:00');
        $pesan = $this->pesan($this->sari, ['periode' => 'bulan_lalu', 'produk' => '', 'jenis' => 'total', 'jumlah' => 5]);

        // Diunduh dua bulan kemudian: "bulan lalu" tetap November 2026
        $this->travelTo('2027-02-10 09:00:00');
        $r = $this->actingAs($this->sari)->get(route('chat.excel', $pesan));

        $r->assertOk();
        $this->assertStringContainsString(
            'November 2026',
            $this->bukaExcel($r)->getSheetByName('Rekap')->getCell('A1')->getValue()
        );
    }

    public function test_pesan_milik_orang_lain_tidak_ditemukan(): void
    {
        $lain = User::factory()->create(['role' => 'staff', 'team' => 'sales']);
        $pesan = $this->pesan($this->sari);

        $this->actingAs($lain)->get(route('chat.excel', $pesan))->assertNotFound();
    }

    public function test_pesan_bukan_sales_tidak_ditemukan(): void
    {
        $pesan = $this->pesan($this->sari, self::FILTER_NOVEMBER, 'sop');

        $this->actingAs($this->sari)->get(route('chat.excel', $pesan))->assertNotFound();
    }

    public function test_pesan_tanpa_filter_tidak_ditemukan(): void
    {
        $pesan = $this->pesan($this->sari, null);

        $this->actingAs($this->sari)->get(route('chat.excel', $pesan))->assertNotFound();
    }

    public function test_staff_it_ditolak_walau_pesannya_bertanda_sales(): void
    {
        $it = User::factory()->create(['role' => 'staff', 'team' => 'it']);
        $pesan = $this->pesan($it);

        $this->actingAs($it)->get(route('chat.excel', $pesan))->assertForbidden();
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $pesan = $this->pesan($this->sari);

        $this->get(route('chat.excel', $pesan))->assertRedirect(route('login'));
    }
    
}