<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            ['name' => 'Manager Operasional', 'email' => 'manager@nusra.test', 'phone' => '081234567801', 'role' => Role::Manager],
            ['name' => 'Supervisor Gudang', 'email' => 'spv@nusra.test', 'phone' => '081234567802', 'role' => Role::Spv],
            ['name' => 'Admin Gudang', 'email' => 'admin@nusra.test', 'phone' => '081234567803', 'role' => Role::Admin],
            ['name' => 'Teknisi Lapangan', 'email' => 'teknisi@nusra.test', 'phone' => '081234567804', 'role' => Role::Teknisi],
            ['name' => 'Technical Support Representative', 'email' => 'ts.rep@nusra.test', 'phone' => '081234567805', 'role' => Role::TsRepresentative],
            ['name' => 'Technical Support Area', 'email' => 'ts.area@nusra.test', 'phone' => '081234567806', 'role' => Role::TsArea],
        ];

        foreach ($users as $user) {
            User::query()->updateOrCreate(
                ['email' => $user['email']],
                [
                    'name' => $user['name'],
                    'phone' => $user['phone'],
                    'role' => $user['role'],
                    'email_verified_at' => now(),
                    'password' => 'password',
                ],
            );
        }
    }
}
