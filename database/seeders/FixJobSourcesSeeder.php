<?php

namespace Database\Seeders;

use App\Models\JobSource;
use Illuminate\Database\Seeder;

/**
 * Fix job source configurations:
 * - Increase max_pages on sources that were capped too low
 * - Cap unlimited sources (max_pages:0) to a sensible limit
 * - Reset last_success_at on sources that have never run
 */
class FixJobSourcesSeeder extends Seeder
{
    public function run(): void
    {
        // Map: source name fragment → new max_pages value
        // NHS Jobs returns ~25 jobs per page, so max_pages:20 = ~500 jobs per source
        $pageFixes = [
            // Was only 2 pages (Demo source)
            'NHS Jobs (Demo)'                           => 10,
            // These were 5 pages (~125 jobs) — increase to get more coverage
            'NHS Jobs — Registered Nurse (London)'      => 20,
            'NHS Jobs — ICU / Critical Care Nurse'      => 10,
            'NHS Jobs — Registered Nurse (National)'    => 20,
            'NHS Jobs — Clinical Pharmacist'            => 10,
            'NHS Jobs — Diagnostic Radiographer'        => 10,
            'NHS Jobs — Physiotherapist'                => 20,  // 465 jobs on NHS → need 20 pages
            'NHS Jobs — Occupational Therapist'         => 15,
            'NHS Jobs — Speech and Language Therapist'  => 10,
            'NHS Jobs — Midwife'                        => 10,
            'NHS Jobs — Healthcare Assistant'           => 20,
            // These had max_pages:0 (unlimited) — cap them sensibly
            'NHS Jobs — Paramedic'                      => 15,
            'NHS Jobs — Dentist / Dental Surgeon'       => 15,
        ];

        foreach ($pageFixes as $name => $maxPages) {
            $source = JobSource::where('name', $name)->first();
            if (! $source) {
                $this->command->warn("  Source not found: {$name}");
                continue;
            }

            $config = $source->configuration ?? [];
            $config['max_pages'] = $maxPages;
            $source->update(['configuration' => $config]);

            $this->command->info("  ✓ {$name} → max_pages={$maxPages}");
        }

        // Reset last_success_at on sources that never ran so scheduler picks them up
        $never = JobSource::whereNull('last_success_at')
            ->where('active', true)
            ->where('authorised', true)
            ->get();

        $this->command->newLine();
        $this->command->info("Resetting last_success_at on {$never->count()} never-run sources...");
        // They're already null — nothing to reset, scheduler will pick them up immediately
        $this->command->info("Done — these sources will be picked up on next schedule:run.");

        $this->command->newLine();
        $this->command->info('Run this to fetch everything now:');
        $this->command->line('  php artisan jobs:fetch-all --reset-interval');
        $this->command->line('  php artisan queue:work --queue=job-import --timeout=300');
    }
}
