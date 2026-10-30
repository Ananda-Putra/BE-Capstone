<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::unguarded(function () {
            User::updateOrCreate(['email' => 'admin@olimpiade.test'], [
                'name'              => 'Admin',
                'password'          => Hash::make('password'),
                'role'              => 'admin',
                'phone'             => '6281200000001',
                'email_verified_at' => now(),
            ]);

            foreach (range(1, 3) as $i) {
                User::updateOrCreate(['email' => "user{$i}@olimpiade.test"], [
                    'name'              => "User {$i}",
                    'password'          => Hash::make('password'),
                    'role'              => 'user',
                    'phone'             => "628120000010{$i}",
                    'email_verified_at' => now(),
                ]);
            }
        });
    }
}