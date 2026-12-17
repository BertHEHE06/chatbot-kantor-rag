<?php

namespace Database\Seeders;

use App\Models\Sale;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class SaleSeeder extends Seeder
{
    public function run(): void
    {
        mt_srand(42); // angka tetap, supaya data sama setiap di-seed

        $harga = [
            'Laptop Kantor' => 9500000,
            'Printer'       => 2400000,
            'Monitor 24"'   => 1800000,
            'Keyboard'      => 350000,
            'Router WiFi'   => 750000,
        ];
        // Keyboard dan Router lebih sering terjual daripada Laptop
        $bobot = [
            'Keyboard', 'Keyboard', 'Keyboard',
            'Router WiFi', 'Router WiFi',
            'Monitor 24"', 'Monitor 24"',
            'Printer', 'Printer',
            'Laptop Kantor',
        ];

        $penjual = User::where('role', 'staff')->where('team', 'sales')
            ->orderBy('id')->pluck('id')->all();
        if (count($penjual) === 0) {
            throw new \RuntimeException('Belum ada staff sales. Jalankan UserSeeder dulu.');
        }

        Sale::truncate();

        $sekarang = now();
        $kemarin = now()->subDay()->startOfDay();
        $baris = [];

        for ($tgl = Carbon::parse('2025-01-01'); $tgl->lte($kemarin); $tgl->addDay()) {
            if ($tgl->isWeekend()) {
                continue;
            }
            $jumlah = mt_rand(3, 5);
            for ($i = 0; $i < $jumlah; $i++) {
                $nama = $bobot[mt_rand(0, count($bobot) - 1)];
                $qty = mt_rand(1, 5);
                $baris[] = [
                    'sale_date'  => $tgl->toDateString(),
                    'product'    => $nama,
                    'quantity'   => $qty,
                    'unit_price' => $harga[$nama],
                    'total'      => $harga[$nama] * $qty,
                    'team'       => 'sales',
                    'user_id'    => $penjual[mt_rand(0, count($penjual) - 1)],
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ];
            }
        }

        foreach (array_chunk($baris, 500) as $bagian) {
            Sale::insert($bagian);
        }
    }
}