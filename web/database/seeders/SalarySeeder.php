<?php

namespace Database\Seeders;

use App\Models\Salary;
use App\Models\User;
use Illuminate\Database\Seeder;

class SalarySeeder extends Seeder
{
    public function run(): void
    {
        $gaji = [
            'staff.sales@contoh.test'   => 6000000,
            'staff.sales2@contoh.test'  => 6200000,
            'staff.sales3@contoh.test'  => 5800000,
            'manager.sales@contoh.test' => 12000000,
            'staff.it@contoh.test'      => 7000000,
            'staff.it2@contoh.test'     => 7200000,
            'staff.it3@contoh.test'     => 6800000,
            'manager.it@contoh.test'    => 13000000,
            'hr@contoh.test'            => 9000000,
        ];

        foreach ($gaji as $email => $jumlah) {
            $user = User::where('email', $email)->first();
            if ($user) {
                Salary::updateOrCreate(
                    ['user_id' => $user->id],
                    ['amount' => $jumlah]
                );
            }
        }
    }
}