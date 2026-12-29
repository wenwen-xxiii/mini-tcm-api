<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database with synthetic users and sample data.
     */
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'demo@example.com'],
            [
                'name' => 'Demo Admin',
                'password' => 'password',
                'role' => User::ROLE_ADMIN,
            ]
        );

        User::updateOrCreate(
            ['email' => 'member@example.com'],
            [
                'name' => 'QA Engineer',
                'password' => 'password',
                'role' => User::ROLE_MEMBER,
            ]
        );

        User::updateOrCreate(
            ['email' => 'viewer@example.com'],
            [
                'name' => 'Vendor Viewer',
                'password' => 'password',
                'role' => User::ROLE_VIEWER,
            ]
        );

        $this->call([
            ComponentSeeder::class,
            TestCaseSeeder::class,
            TestRunSeeder::class,
        ]);
    }
}
