<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class SalarySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $gaji = [
            'staff.sales@contoh.test'   => 6000000,
            'manager.sales@contoh.test' => 12000000,
            'staff.it@contoh.test'      => 7000000,
            'manager.it@contoh.test'    => 13000000,
            'hr@contoh.test'            => 9000000,
        ];

        foreach ($gaji as $email => $jumlah) {
            $user = \App\Models\User::where('email', $email)->first();
            if ($user) {
                \App\Models\Salary::updateOrCreate(
                    ['user_id' => $user->id],
                    ['amount' => $jumlah]
                );
            }
        }
    }
}
