<?php

namespace Database\Factories;

use App\Models\Component;
use App\Models\TestCase;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TestCase>
 */
class TestCaseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'component_id' => Component::factory(),

            'title' => fake()->sentence(4),

            'steps' => [
                'Open the application.',
                'Navigate to the target page.',
                'Enter the required information.',
                'Perform the expected action.',
            ],

            'expected_result' => fake()->sentence(),

            'status' => fake()->randomElement([
                'draft',
                'approved',
                'rejected',
            ]),
        ];
    }
}
