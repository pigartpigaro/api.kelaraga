<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['username' => 'sa'],
            [
                'name' => 'Super Admin Kelaraga',
                'email' => 'superadmin@kelaraga.test',
                'phone' => '08110000001',
                'password' => Hash::make('sasa0102'),
                'is_super_admin' => true,
                'is_active' => true,
            ]
        );
    }
}
