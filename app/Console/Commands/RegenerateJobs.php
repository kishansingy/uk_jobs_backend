<?php

namespace App\Console\Commands;

use App\Jobs\FetchJobsFromSource;
use App\Models\CandidateProfile;
use App\Models\Job;
use App\Models\JobSource;
use Illuminate\Console\Command;

class RegenerateJobs extends Command
{
    protected $signature   = 'jobs:regenerate {--force : Skip confirmation prompt}';
    protected $description = 'Delete all existing jobs and re-fetch from sources matching registered users\' professions';

    public function handle(): int
    {
        // Get profession IDs from registered users
        $activeProfessionIds = CandidateProfile::whereNotNull('profession_id')
            ->distinct()
            ->pluck('profession_id')
            ->toArray();

        if (empty($activeProfessionIds)) {
            $this->error('No registered users with a profession found. Aborting.');
            return self::FAILURE;
        }

        $this->info('Found professions from registered users: ' . implode(', ', $activeProfessionIds));

        $totalJobs = Job::count();

        if (! $this->option('force')) {
            if (! $this->confirm("This will delete all {$totalJobs} existing jobs and re-fetch from queue. Continue?")) {
                $this->info('Aborted.');
                return self::SUCCESS;
            }
        }

        // Delete all jobs
        $this->info("Deleting {$totalJobs} existing jobs...");
        Job::query()->delete();
        $this->info('All jobs deleted.');

        // Find matching sources
        $sources = JobSource::where('active', true)
            ->where('authorised', true)
            ->where('fetch_method', 'pull')
            ->where(function ($q) use ($activeProfessionIds) {
                $q->whereIn('profession_id', $activeProfessionIds)
                  ->orWhereNull('profession_id');
            })
            ->get();

        if ($sources->isEmpty()) {
            $this->warn('No matching active/authorised sources found for those professions.');
            return self::SUCCESS;
        }

        // Reset last_success_at so the scheduler interval check doesn't skip them
        $sources->each(fn($s) => $s->update(['last_success_at' => null]));

        // Dispatch fetch jobs to queue
        $this->info("Dispatching fetch jobs for {$sources->count()} source(s)...");
        foreach ($sources as $source) {
            FetchJobsFromSource::dispatch($source);
            $this->line("  → Queued: {$source->name}");
        }

        $this->info('Done. Run `php artisan queue:work --queue=job-import` to process.');

        return self::SUCCESS;
    }
}
