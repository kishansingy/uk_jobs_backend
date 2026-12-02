<?php

namespace App\Console\Commands;

use App\Models\Job;
use App\Services\Jobs\JobClassificationService;
use Illuminate\Console\Command;

class ClassifyJobs extends Command
{
    protected $signature = 'jobs:classify
                            {--only-unclassified : Only process jobs where profession_id is NULL (default)}
                            {--all              : Re-classify every job, even already-tagged ones}
                            {--chunk=100        : How many jobs to process per batch}';

    protected $description = 'Run deterministic (+ AI fallback) classification on unclassified jobs';

    public function handle(JobClassificationService $classifier): int
    {
        $reClassifyAll = $this->option('all');
        $chunk         = (int) $this->option('chunk');

        $query = Job::query();

        if (! $reClassifyAll) {
            $query->whereNull('profession_id');
        }

        $total = $query->count();

        if ($total === 0) {
            $this->info('No jobs to classify.');
            return self::SUCCESS;
        }

        $this->info("Classifying {$total} jobs (chunk size: {$chunk})…");
        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $classified = 0;
        $failed     = 0;

        $query->chunkById($chunk, function ($jobs) use ($classifier, $bar, &$classified, &$failed) {
            foreach ($jobs as $job) {
                try {
                    $classifier->classify($job);
                    $classified++;
                } catch (\Throwable $e) {
                    $failed++;
                    $this->newLine();
                    $this->warn("  Job #{$job->id} failed: {$e->getMessage()}");
                }
                $bar->advance();
            }
        });

        $bar->finish();
        $this->newLine(2);

        $this->info("Done. Classified: {$classified}  |  Failed: {$failed}");

        // Show a quick breakdown by profession
        $this->newLine();
        $this->info('-- Classification results --');
        Job::selectRaw('p.name, count(*) as cnt')
            ->join('professions as p', 'jobs.profession_id', '=', 'p.id')
            ->groupBy('p.name')
            ->orderByDesc('cnt')
            ->each(fn ($r) => $this->line("  {$r->name}: {$r->cnt}"));

        $stillNull = Job::whereNull('profession_id')->count();
        $this->line("  Unclassified: {$stillNull}");

        return self::SUCCESS;
    }
}
