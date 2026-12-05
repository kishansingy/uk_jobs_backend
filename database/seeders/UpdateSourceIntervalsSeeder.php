<?php

namespace Database\Seeders;

use App\Models\JobSource;
use Illuminate\Database\Seeder;

/**
 * Set fetch_interval_minutes = 60 on all pull sources so each
 * source refreshes exactly once per hour via the scheduler.
 */
class UpdateSourceIntervalsSeeder extends Seeder
{
    public function run(): void
    {
        $updated = JobSource::where('fetch_method', 'pull')
            ->update(['fetch_interval_minutes' => 60]);

        $this->command->info("Updated {$updated} source(s) → fetch_interval_minutes = 60 (hourly).");
    }
}
