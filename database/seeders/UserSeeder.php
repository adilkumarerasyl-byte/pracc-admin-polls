<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['login' => 'admin'],
            [
                'name' => 'Администратор',
                'password' => Hash::make('toor'),
                'role' => User::ROLE_ADMIN,
            ]
        );

        User::query()->updateOrCreate(
            ['login' => 'analyst'],
            [
                'name' => 'Аналитик',
                'password' => Hash::make('an@lyst-2026'),
                'role' => User::ROLE_ANALYST,
            ]
        );
    }
}
