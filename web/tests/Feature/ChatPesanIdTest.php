<?php

namespace Tests\Feature;

use App\Models\Pesan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatPesanIdTest extends TestCase
{
    use RefreshDatabase;

    public function test_jawaban_sales_membawa_id_pesan_untuk_tombol_excel(): void
    {
        Http::fake([
            '*/klasifikasi' => Http::response(['jenis' => 'sales', 'nama_orang' => '']),
            '*/filter-sales' => Http::response([
                'periode' => 'rentang', 'bulan' => 0, 'tahun' => 0, 'kuartal' => 0,
                'tanggal_mulai' => '2026-11-01', 'tanggal_akhir' => '2026-11-30',
                'produk_disebut' => '', 'produk' => '', 'jenis' => 'total',
                'jumlah' => 5, 'minta_excel' => false,
            ]),
        ]);
        $sari = User::factory()->create(['role' => 'staff', 'team' => 'sales']);

        $r = $this->actingAs($sari)->postJson(route('chat.kirim'), ['pertanyaan' => 'penjualan november 2026']);

        $r->assertOk();
        $pesan = Pesan::where('user_id', $sari->id)->firstOrFail();
        $r->assertJsonPath('pesan_id', $pesan->id);
    }
}