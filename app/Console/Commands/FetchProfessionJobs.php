<?php

namespace App\Console\Commands;

use App\Models\JobSource;
use App\Models\Profession;
use App\Services\Ingestion\JobIngestionService;
use App\Services\Jobs\JobClassificationService;
use Illuminate\Console\Command;

/**
 * Fetches and classifies jobs for one profession at a time, synchronously.
 *
 * Run each profession separately to avoid HTTP timeouts on large scrapes:
 *
 *   php artisan jobs:fetch-profession --list
 *   php artisan jobs:fetch-profession --profession=doctor
 *   php artisan jobs:fetch-profession --profession=nurse
 *   php artisan jobs:fetch-profession --all       (runs every profession sequentially)
 */
class FetchProfessionJobs extends Command
{
    protected $signature = 'jobs:fetch-profession
                            {--profession= : Profession slug (doctor, nurse, physiotherapist, etc.)}
                            {--all         : Fetch every profession one by one}
                            {--list        : Show all available professions and their source counts}
                            {--classify    : Run classifier on new jobs after each source (default: true)}
                            {--no-classify : Skip classification step}
                            {--pause=5     : Seconds to pause between sources (default 5)}';

    protected $description = 'Synchronously fetch NHS Jobs for a specific profession (no queue needed)';

    public function handle(JobIngestionService $ingestion, JobClassificationService $classifier): int
    {
        if ($this->option('list')) {
            return $this->showList();
        }

        $shouldClassify = ! $this->option('no-classify');
        $pause          = max(1, (int) $this->option('pause'));

        if ($this->option('all')) {
            return $this->fetchAll($ingestion, $classifier, $shouldClassify, $pause);
        }

        $professionSlug = $this->option('profession');
        if (! $professionSlug) {
            $this->error('Specify --profession=<slug> or --all. Use --list to see options.');
            return self::FAILURE;
        }

        return $this->fetchProfession($professionSlug, $ingestion, $classifier, $shouldClassify, $pause);
    }

    // ── List ──────────────────────────────────────────────────────────────────

    private function showList(): int
    {
        $rows = [];

        // Built-in professions
        foreach ($this->professionSlugs() as $slug => $label) {
            $profId  = Profession::where('slug', $slug)->value('id');
            $sources = JobSource::where('active', true)
                ->where('authorised', true)
                ->where(function ($q) use ($profId) {
                    $q->where('profession_id', $profId)->orWhereNull('profession_id');
                })
                ->count();
            $rows[] = [$slug, $label, $sources];
        }

        $this->table(['Slug', 'Profession', 'Sources'], $rows);
        $this->line('');
        $this->line('Usage: php artisan jobs:fetch-profession --profession=<slug>');
        $this->line('       php artisan jobs:fetch-profession --all');
        return self::SUCCESS;
    }

    // ── Fetch a single profession ─────────────────────────────────────────────

    private function fetchProfession(
        string $slug,
        JobIngestionService $ingestion,
        JobClassificationService $classifier,
        bool $shouldClassify,
        int $pause
    ): int {
        $slugMap = $this->professionSlugs();

        if (! isset($slugMap[$slug])) {
            $this->error("Unknown profession slug '{$slug}'. Use --list to see valid options.");
            return self::FAILURE;
        }

        $profId  = Profession::where('slug', $slug)->value('id');
        $sources = JobSource::where('active', true)
            ->where('authorised', true)
            ->where('fetch_method', 'pull')
            ->where(function ($q) use ($profId) {
                $q->where('profession_id', $profId)->orWhereNull('profession_id');
            })
            ->orderBy('id')
            ->get();

        if ($sources->isEmpty()) {
            $this->warn("No active sources found for profession '{$slug}'.");
            return self::SUCCESS;
        }

        $this->info("Fetching {$sources->count()} source(s) for: {$slugMap[$slug]}");
        $this->newLine();

        $totalCreated = 0;
        $totalUpdated = 0;
        $totalSkipped = 0;

        foreach ($sources as $i => $source) {
            $this->line("[{$source->id}] <info>{$source->name}</info> — keyword: '{$source->configuration['keyword']}' | pages: {$source->configuration['max_pages']}");

            try {
                $log = $ingestion->ingest($source);

                $totalCreated += $log->records_created;
                $totalUpdated += $log->records_updated;
                $totalSkipped += $log->records_skipped;

                $this->line("    ✓ created:{$log->records_created}  updated:{$log->records_updated}  skipped:{$log->records_skipped}  status:{$log->status}");
            } catch (\Throwable $e) {
                $this->error("    ✗ Failed: {$e->getMessage()}");
            }

            // Pause between sources to be polite to NHS Jobs servers
            if ($i < $sources->count() - 1) {
                $this->line("    ⏱  Pausing {$pause}s before next source…");
                sleep($pause);
            }
        }

        $this->newLine();
        $this->info("Done — created:{$totalCreated}  updated:{$totalUpdated}  skipped:{$totalSkipped}");

        // Classify new untagged jobs for this profession
        if ($shouldClassify && $totalCreated > 0) {
            $this->newLine();
            $this->line("Classifying {$totalCreated} new job(s)…");
            $unclassified = \App\Models\Job::whereNull('profession_id')->get();
            $bar = $this->output->createProgressBar($unclassified->count());
            $bar->start();
            foreach ($unclassified as $job) {
                try { $classifier->classify($job); } catch (\Throwable) {}
                $bar->advance();
            }
            $bar->finish();
            $this->newLine(2);
            $this->info('Classification complete.');
        }

        return self::SUCCESS;
    }

    // ── Fetch all professions ─────────────────────────────────────────────────

    private function fetchAll(
        JobIngestionService $ingestion,
        JobClassificationService $classifier,
        bool $shouldClassify,
        int $pause
    ): int {
        $slugs = array_keys($this->professionSlugs());

        $this->info('Fetching all ' . count($slugs) . ' professions sequentially.');
        $this->warn('This will take 30–60 minutes. Run each profession separately if you need faster results.');
        $this->newLine();

        foreach ($slugs as $slug) {
            $this->line(str_repeat('─', 60));
            $result = $this->fetchProfession($slug, $ingestion, $classifier, $shouldClassify, $pause);
            if ($result !== self::SUCCESS) {
                $this->warn("Profession '{$slug}' had errors — continuing with next.");
            }
            $this->newLine();
            // Longer pause between professions
            sleep($pause * 2);
        }

        $this->info('All professions fetched.');
        return self::SUCCESS;
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function professionSlugs(): array
    {
        return [
            'doctor'                        => 'Doctor',
            'nurse'                         => 'Nurse',
            'pharmacist'                    => 'Pharmacist',
            'physiotherapist'               => 'Physiotherapist',
            'radiographer'                  => 'Radiographer',
            'occupational-therapist'        => 'Occupational Therapist',
            'speech-and-language-therapist' => 'Speech and Language Therapist',
            'healthcare-assistant'          => 'Healthcare Assistant',
            'midwife'                       => 'Midwife',
            'biomedical-scientist'          => 'Biomedical Scientist',
            'other'                         => 'Other (Paramedic, Dentist, etc.)',
        ];
    }
}
