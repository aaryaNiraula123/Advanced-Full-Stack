<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $password = config('admin.password');

        if (! is_string($password) || $password === '') {
            throw new RuntimeException('Set ADMIN_PASSWORD before seeding the administrator account.');
        }

        $email = config('admin.email');
        $name = config('admin.name');

        if (! is_string($email) || $email === '' || ! is_string($name) || $name === '') {
            throw new RuntimeException('Set ADMIN_EMAIL and ADMIN_NAME before seeding the administrator account.');
        }

        $user = User::firstOrNew(['email' => $email]);
        $user->forceFill([
            'name' => $name,
            'password' => Hash::make($password),
            'role' => 'admin',
        ])->save();
    }
}
