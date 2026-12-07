<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class SaleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        mt_srand(42); // angka tetap, supaya data sama setiap di-seed
        $produk = [
            'Laptop Kantor' => 9500000,
            'Printer'       => 2400000,
            'Monitor 24"'   => 1800000,
            'Keyboard'      => 350000,
            'Router WiFi'   => 750000,
        ];
        $sales = ['Andi', 'Budi', 'Citra'];

        \App\Models\Sale::truncate();

        for ($bulan = 1; $bulan <= 12; $bulan++) {
            for ($i = 0; $i < 25; $i++) {
                $nama  = array_rand($produk);
                $harga = $produk[$nama];
                $qty   = mt_rand(1, 5);
                $hari  = mt_rand(1, 28);

                \App\Models\Sale::create([
                    'sale_date'   => sprintf('2026-%02d-%02d', $bulan, $hari),
                    'product'     => $nama,
                    'quantity'    => $qty,
                    'unit_price'  => $harga,
                    'total'       => $harga * $qty,
                    'salesperson' => $sales[array_rand($sales)],
                    'team'        => 'sales',
                ]);
            }
        }
    }
}
