<?php

namespace Database\Factories;

use App\Models\Component;
use App\Models\TestRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TestRun>
 */
class TestRunFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $status = fake()->randomElement([
            'queued',
            'running',
            'passed',
            'failed',
        ]);

        $startedAt = fake()->dateTimeBetween('-7 days', 'now');

        return [
            'component_id' => Component::factory(),

            'status' => $status,

            'passed_count' => fake()->numberBetween(0, 20),

            'failed_count' => fake()->numberBetween(0, 5),

            'started_at' => $startedAt,

            'finished_at' => in_array($status, ['passed', 'failed'])
                ? fake()->dateTimeBetween($startedAt, 'now')
                : null,
        ];
    }
}
