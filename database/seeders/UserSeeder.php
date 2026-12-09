<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::firstOrNew(['email' => 'admin@example.com']);
        if (! $admin->exists) {
            $admin->forceFill([
                'name' => 'Admin',
                'password' => Hash::make('admin123'),
                'role' => 'admin',
                'status' => 'active',
                'phone' => '08123456789',
            ])->save();
        }

        $member = User::firstOrNew(['email' => 'member@gmail.com']);
        if (! $member->exists) {
            $member->forceFill([
                'name' => 'Member',
                'password' => Hash::make('password'),
                'role' => 'member',
                'status' => 'active',
                'phone' => '089123456789',
            ])->save();
        }
    }
}
