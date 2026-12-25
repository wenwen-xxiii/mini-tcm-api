<?php

namespace Database\Seeders;

use App\Models\Component;
use Illuminate\Database\Seeder;

class ComponentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $components = [
            [
                'name' => 'Login Form',
                'route' => '/login',
                'description' => 'User authentication and login functionality.',
            ],
            [
                'name' => 'Registration Form',
                'route' => '/register',
                'description' => 'New user account registration.',
            ],
            [
                'name' => 'Dashboard',
                'route' => '/dashboard',
                'description' => 'Main application dashboard.',
            ],
            [
                'name' => 'Checkout Page',
                'route' => '/checkout',
                'description' => 'Order checkout and payment process.',
            ],
            [
                'name' => 'Profile Page',
                'route' => '/profile',
                'description' => 'User profile and account settings.',
            ],
        ];

        foreach ($components as $componentData) {
            Component::factory()->create($componentData);
        }
    }
}
