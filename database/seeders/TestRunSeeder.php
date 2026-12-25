<?php

namespace Database\Seeders;

use App\Models\Component;
use App\Models\TestRun;
use Illuminate\Database\Seeder;

class TestRunSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Component::all()->each(function (Component $component): void {
            $approvedCount = $component->testCases()
                ->where('status', 'approved')
                ->count();

            $runCount = fake()->numberBetween(1, 2);

            for ($i = 0; $i < $runCount; $i++) {
                $failedCount = ($approvedCount > 0 && fake()->boolean(30)) ? 1 : 0;
                $passedCount = max(0, $approvedCount - $failedCount);
                $startedAt = now()->subHours(($runCount - $i) * 6);
                $finishedAt = $startedAt->copy()->addSeconds(max(1, $approvedCount));

                TestRun::factory()
                    ->for($component)
                    ->create([
                        'status' => $failedCount > 0 ? 'failed' : 'passed',
                        'passed_count' => $passedCount,
                        'failed_count' => $failedCount,
                        'started_at' => $startedAt,
                        'finished_at' => $finishedAt,
                    ]);
            }
        });
    }
}
