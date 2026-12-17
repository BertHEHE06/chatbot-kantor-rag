<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $akun = [
            ['Sari Staff Sales',    'staff.sales@contoh.test',   'staff',   'sales'],
            ['Budi Manager Sales',  'manager.sales@contoh.test', 'manager', 'sales'],
            ['Rina Staff IT',       'staff.it@contoh.test',      'staff',   'it'],
            ['Andi Manager IT',     'manager.it@contoh.test',    'manager', 'it'],
            ['Dewi HR',             'hr@contoh.test',            'hr',      null],
            ['Admin Sistem',        'admin@contoh.test',         'admin',   null],
            ['Citra Staff Sales',   'staff.sales2@contoh.test',  'staff',   'sales'],
            ['Dimas Staff Sales',   'staff.sales3@contoh.test',  'staff',   'sales'],
            ['Eko Staff IT',        'staff.it2@contoh.test',     'staff',   'it'],
            ['Fani Staff IT',       'staff.it3@contoh.test',     'staff',   'it'],
        ];

        foreach ($akun as [$name, $email, $role, $team]) {
            User::updateOrCreate(
                ['email' => $email],
                [
                    'name'     => $name,
                    'password' => Hash::make('password123'),
                    'role'     => $role,
                    'team'     => $team,
                ]
            );
        }
    }
}