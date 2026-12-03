<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SonaraaAdminSeeder extends Seeder
{
    public function run(): void
    {
        $password = 'Admin@123456';

        // 1. Super Admin (admin@sonaraa.com)
        $superAdmin = User::firstOrNew(['email' => 'admin@sonaraa.com']);
        $superAdmin->forceFill([
            'name' => 'Sonaraa Super Admin',
            'phone' => '+919876543210',
            'password' => Hash::make($password),
            'role' => 'admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ])->save();

        // Also ensure admin@sonaraa.local
        $localAdmin = User::firstOrNew(['email' => 'admin@sonaraa.local']);
        $localAdmin->forceFill([
            'name' => 'Sonaraa Local Admin',
            'phone' => '+919876543210',
            'password' => Hash::make($password),
            'role' => 'admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ])->save();

        // 2. Store Manager Admin
        $managerAdmin = User::firstOrNew(['email' => 'manager@sonaraa.com']);
        $managerAdmin->forceFill([
            'name' => 'Sonaraa Store Manager',
            'phone' => '+919876543211',
            'password' => Hash::make($password),
            'role' => 'admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ])->save();

        // 3. Demo Customer Users
        $customers = [
            ['name' => 'Priya Patel', 'email' => 'priya@example.com', 'phone' => '+919812345678'],
            ['name' => 'Ananya Roy', 'email' => 'ananya@example.com', 'phone' => '+919823456789'],
            ['name' => 'Sneha Kapoor', 'email' => 'sneha@example.com', 'phone' => '+919834567890'],
            ['name' => 'Rohan Verma', 'email' => 'rohan@example.com', 'phone' => '+919845678901'],
        ];

        foreach ($customers as $c) {
            $customer = User::firstOrNew(['email' => $c['email']]);
            $customer->forceFill([
                'name' => $c['name'],
                'phone' => $c['phone'],
                'password' => Hash::make('Customer@123456'),
                'role' => 'customer',
                'is_active' => true,
                'email_verified_at' => now(),
            ])->save();
        }
    }
}
