<?php

namespace Tests\Feature;

use App\Models\Pesan;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatSalesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Hari ini dikunci supaya "bulan lalu" selalu November 2026.
        $this->travelTo(Carbon::parse('2026-12-17 10:00:00'));
    }

    private function buatUser(string $role, string $team): User
    {
        return User::factory()->create(['role' => $role, 'team' => $team]);
    }

    private function isiData(User $penjual): void
    {
        $baris = [
            ['2026-11-10', 'Router WiFi', 4, 750000, 'sales'],
            ['2026-11-12', 'Keyboard', 6, 350000, 'sales'],
            ['2026-12-01', 'Keyboard', 1, 350000, 'sales'],  // bukan November
            ['2026-11-10', 'Server Rak', 1, 20000000, 'it'], // tim lain
        ];

        foreach ($baris as [$tanggal, $produk, $jumlah, $harga, $team]) {
            Sale::create([
                'sale_date' => $tanggal,
                'product' => $produk,
                'quantity' => $jumlah,
                'unit_price' => $harga,
                'total' => $jumlah * $harga,
                'team' => $team,
                'user_id' => $penjual->id,
            ]);
        }
    }

    // FastAPI palsu: /klasifikasi selalu "sales", /filter-sales mengembalikan filter ini.
    private function fakeAi(array $filter = []): void
    {
        Http::fake([
            '*/klasifikasi' => Http::response(['jenis' => 'sales', 'nama_orang' => '']),
            '*/filter-sales' => Http::response($filter + [
                'periode' => 'bulan_lalu', 'bulan' => 0, 'tahun' => 0, 'kuartal' => 0,
                'tanggal_mulai' => '', 'tanggal_akhir' => '', 'produk_disebut' => '',
                'jenis' => 'total', 'jumlah' => 5, 'minta_excel' => false,
                'produk' => '', 'tanggal_valid' => true, 'error' => false,
            ]),
        ]);
    }

    private function tanya(User $user, string $pertanyaan)
    {
        return $this->actingAs($user)->postJson(route('chat.kirim'), ['pertanyaan' => $pertanyaan]);
    }

    public function test_staff_sales_dapat_kalimat_dan_tabel_dan_tersimpan(): void
    {
        $user = $this->buatUser('staff', 'sales');
        $this->isiData($user);
        $this->fakeAi(['periode' => 'bulan_lalu', 'jenis' => 'total']);

        $this->tanya($user, 'total penjualan bulan lalu')
            ->assertOk()
            ->assertJsonPath('jenis', 'sales')
            ->assertJsonPath('jawaban', 'Total penjualan November 2026: Rp 5.100.000 dari 2 transaksi (10 unit).')
            ->assertJsonStructure(['tabel' => ['kolom', 'baris', 'total_baris']])
            ->assertJsonPath('tabel.total_baris', 2)
            ->assertJsonCount(2, 'tabel.baris');

        $pesan = Pesan::first();
        $this->assertSame(2, $pesan->tabel['total_baris']);
        $this->assertSame('bulan_lalu', $pesan->filter['periode']);
    }

    public function test_filter_sales_menerima_tanggal_hari_ini_dan_produk_tim_sendiri(): void
    {
        $user = $this->buatUser('staff', 'sales');
        $this->isiData($user);
        $this->fakeAi();

        $this->tanya($user, 'total penjualan bulan lalu')->assertOk();

        Http::assertSent(function (Request $request) {
            return str_ends_with($request->url(), '/filter-sales')
                && $request['hari_ini'] === '2026-12-17'
                && in_array('Keyboard', $request['daftar_produk'])
                && in_array('Router WiFi', $request['daftar_produk'])
                && ! in_array('Server Rak', $request['daftar_produk']);
        });
    }

    public function test_produk_tidak_dikenal_ditanya_balik_tanpa_tabel(): void
    {
        $user = $this->buatUser('staff', 'sales');
        $this->isiData($user);
        $this->fakeAi(['produk_disebut' => 'Mouse', 'produk' => '']);

        $jawaban = $this->tanya($user, 'penjualan mouse bulan lalu')
            ->assertOk()
            ->assertJsonPath('jenis', 'sales')
            ->assertJsonPath('tabel', null)
            ->json('jawaban');

        $this->assertStringContainsString('Mouse', $jawaban);
        $this->assertStringContainsString('tidak ditemukan', $jawaban);
        $this->assertStringContainsString('Keyboard', $jawaban);
        $this->assertStringContainsString('Router WiFi', $jawaban);
    }

    public function test_tanggal_bukan_tanggal_sama_sekali_diminta_diulang(): void
    {
        $user = $this->buatUser('staff', 'sales');
        $this->isiData($user);
        $this->fakeAi([
            'periode' => 'rentang',
            'tanggal_mulai' => '2026-13-05',
            'tanggal_akhir' => '2026-13-10',
            'tanggal_valid' => false,
        ]);

        $this->tanya($user, 'penjualan tanggal 5 bulan 13')
            ->assertOk()
            ->assertJsonPath('tabel', null)
            ->assertJsonPath('jawaban', 'Tanggal yang Anda sebut belum valid. Coba tulis lengkap, misalnya "penjualan 1 sampai 15 November 2026".');
    }

    public function test_tanggal_tidak_ada_diberi_catatan_lalu_data_ditampilkan(): void
    {
        $user = $this->buatUser('staff', 'sales');
        Sale::create([
            'sale_date' => '2026-03-02',
            'product' => 'Printer',
            'quantity' => 2,
            'unit_price' => 2400000,
            'total' => 4800000,
            'team' => 'sales',
            'user_id' => $user->id,
        ]);
        $this->fakeAi([
            'periode' => 'rentang',
            'tanggal_mulai' => '2026-02-31',
            'tanggal_akhir' => '2026-03-05',
            'tanggal_valid' => false,
        ]);

        $this->tanya($user, 'penjualan 31 februari sampai 5 maret')
            ->assertOk()
            ->assertJsonPath(
                'jawaban',
                "Catatan: maaf, 31 Februari 2026 tidak ada, jadi dihitung mulai 1 Maret 2026.\n\n"
                . 'Total penjualan 1–5 Maret 2026: Rp 4.800.000 dari 1 transaksi (2 unit).'
            )
            ->assertJsonPath('tabel.total_baris', 1);
    }

    public function test_periode_tidak_valid_tidak_menjadi_error_500(): void
    {
        $user = $this->buatUser('staff', 'sales');
        $this->isiData($user);
        $this->fakeAi(['periode' => 'bulan_tertentu', 'bulan' => 13]);

        $this->tanya($user, 'penjualan bulan 13')
            ->assertOk()
            ->assertJsonPath('tabel', null)
            ->assertJsonPath('jawaban', 'Periode yang Anda sebut belum jelas. Coba sebut bulan dan tahun, misalnya "penjualan November 2026".');
    }

    public function test_filter_sales_error_menghasilkan_jenis_error_dan_tersimpan(): void
    {
        $user = $this->buatUser('staff', 'sales');
        $this->isiData($user);
        Http::fake([
            '*/klasifikasi' => Http::response(['jenis' => 'sales', 'nama_orang' => '']),
            '*/filter-sales' => Http::response(['error' => true, 'pesan' => 'model gagal']),
        ]);

        $this->tanya($user, 'total penjualan bulan lalu')
            ->assertOk()
            ->assertJsonPath('jenis', 'error')
            ->assertJsonPath('tabel', null);

        $this->assertSame('error', Pesan::first()->jenis);
    }

    public function test_staff_it_ditolak_dan_model_filter_tidak_dipanggil(): void
    {
        $penjual = $this->buatUser('staff', 'sales');
        $this->isiData($penjual);
        $user = $this->buatUser('staff', 'it');
        $this->fakeAi();

        $this->tanya($user, 'total penjualan bulan lalu')
            ->assertOk()
            ->assertJsonPath('jawaban', 'Maaf, Anda tidak memiliki akses ke data penjualan.')
            ->assertJsonPath('tabel', null);

        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/filter-sales'));
    }
    
    private function jualNovember(User $penjual, int $banyak): void
    {
        for ($i = 0; $i < $banyak; $i++) {
            Sale::create([
                'sale_date' => '2026-11-10',
                'product' => 'Keyboard',
                'quantity' => 1,
                'unit_price' => 350000,
                'total' => 350000,
                'team' => 'sales',
                'user_id' => $penjual->id,
            ]);
        }
    }

    public function test_detail_mengirim_semua_baris_bukan_hanya_sepuluh(): void
    {
        $user = $this->buatUser('staff', 'sales');
        $this->jualNovember($user, 45);
        $this->fakeAi(['jenis' => 'detail']);

        $this->tanya($user, 'detail transaksi bulan lalu')
            ->assertOk()
            ->assertJsonCount(45, 'tabel.baris')
            ->assertJsonPath('tabel.total_baris', 45);
    }

    public function test_detail_dibatasi_lima_ratus_baris(): void
    {
        $user = $this->buatUser('staff', 'sales');
        $this->jualNovember($user, 505);
        $this->fakeAi(['jenis' => 'detail']);

        $this->tanya($user, 'detail transaksi bulan lalu')
            ->assertOk()
            ->assertJsonCount(500, 'tabel.baris')
            ->assertJsonPath('tabel.total_baris', 505);
    }

    public function test_per_penjual_menampilkan_semua_penjual(): void
    {
        $user = $this->buatUser('staff', 'sales');
        for ($i = 0; $i < 7; $i++) {
            $this->jualNovember($this->buatUser('staff', 'sales'), 1);
        }
        $this->fakeAi(['jenis' => 'per_penjual']);

        $this->tanya($user, 'penjualan per penjual bulan lalu')
            ->assertOk()
            ->assertJsonCount(7, 'tabel.baris');
    }

    public function test_per_penjual_mengikuti_angka_yang_diminta(): void
    {
        $user = $this->buatUser('staff', 'sales');
        for ($i = 0; $i < 7; $i++) {
            $this->jualNovember($this->buatUser('staff', 'sales'), 1);
        }
        $this->fakeAi(['jenis' => 'per_penjual', 'jumlah' => 3]);

        $this->tanya($user, '3 penjual terbaik bulan lalu')
            ->assertOk()
            ->assertJsonCount(3, 'tabel.baris');
    }
    
    public function test_rentang_bulan_dibaca_laravel_bukan_model(): void
    {
        $user = $this->buatUser('staff', 'sales');
        foreach (['2026-06-10', '2026-07-20', '2026-08-01'] as $tanggal) {
            Sale::create([
                'sale_date' => $tanggal,
                'product' => 'Keyboard',
                'quantity' => 1,
                'unit_price' => 350000,
                'total' => 350000,
                'team' => 'sales',
                'user_id' => $user->id,
            ]);
        }
        // Model salah membaca "6-7" sebagai tanggal 6 Juli.
        $this->fakeAi([
            'jenis' => 'detail',
            'periode' => 'rentang',
            'tanggal_mulai' => '2026-07-06',
            'tanggal_akhir' => '2026-07-06',
        ]);

        $res = $this->tanya($user, 'detail transaksi bulan 6-7')
            ->assertOk()
            ->assertJsonPath('tabel.total_baris', 2);

        $this->assertStringContainsString('1 Juni – 31 Juli 2026', $res->json('jawaban'));
    }

    
    public function test_permintaan_ubah_excel_dijawab_tetap(): void
    {
        $user = $this->buatUser('staff', 'sales');
        $this->jualNovember($user, 1);
        $this->fakeAi(['jenis' => 'total']);

        $res = $this->tanya($user, 'di exelnya tambahi harga satuan dan penjualnya siapa aja')
            ->assertOk()
            ->assertJsonPath('tabel', null);

        $this->assertStringContainsString('sheet Detail', $res->json('jawaban'));
        \Illuminate\Support\Facades\Http::assertNotSent(
            fn ($request) => str_contains($request->url(), '/filter-sales')
        );
    }

    public function test_minta_excel_biasa_tetap_dijawab_data(): void
    {
        $user = $this->buatUser('staff', 'sales');
        $this->jualNovember($user, 1);
        $this->fakeAi(['jenis' => 'detail']);

        $this->tanya($user, 'download excel penjualan bulan lalu')
            ->assertOk()
            ->assertJsonPath('tabel.total_baris', 1);
    }

    
    public function test_ubah_excel_dengan_awalan_di_juga_dikenali(): void
    {
        $user = $this->buatUser('staff', 'sales');
        $this->jualNovember($user, 1);
        $this->fakeAi(['jenis' => 'detail']);

        $res = $this->tanya($user, 'tolong diexcel total penjualan September ditambahi harga satuan dan penjualnya')
            ->assertOk()
            ->assertJsonPath('tabel', null);

        $this->assertStringContainsString('sheet Detail', $res->json('jawaban'));
    }

    
    public function test_zona_waktu_aplikasi_wib(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
    }
}