<?php

namespace App\Console\Commands;

use App\Jobs\FetchJobsFromSource;
use App\Models\JobSource;
use Illuminate\Console\Command;

class FetchAllSources extends Command
{
    protected $signature = 'jobs:fetch-all
                            {--profession= : Only fetch sources for this profession_id}
                            {--reset-interval : Reset last_success_at so interval check is skipped}
                            {--dry-run : Show what would be queued without dispatching}';

    protected $description = 'Queue fetch jobs for all active/authorised sources (bypasses profession filter)';

    public function handle(): int
    {
        $query = JobSource::where('active', true)
            ->where('authorised', true)
            ->where('fetch_method', 'pull');

        if ($this->option('profession')) {
            $profId = (int) $this->option('profession');
            $query->where(function ($q) use ($profId) {
                $q->where('profession_id', $profId)->orWhereNull('profession_id');
            });
        }

        $sources = $query->orderBy('id')->get();

        if ($sources->isEmpty()) {
            $this->warn('No matching sources found.');
            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Name', 'Keyword', 'Max Pages', 'Profession ID', 'Last Success'],
            $sources->map(fn($s) => [
                $s->id,
                $s->name,
                $s->configuration['keyword'] ?? '-',
                $s->configuration['max_pages'] ?? 'default',
                $s->profession_id ?? 'ALL',
                $s->last_success_at ?? 'never',
            ])
        );

        if ($this->option('dry-run')) {
            $this->info('Dry run — nothing dispatched.');
            return self::SUCCESS;
        }

        if ($this->option('reset-interval')) {
            $sources->each(fn($s) => $s->update(['last_success_at' => null]));
            $this->info('Reset last_success_at on all matched sources.');
        }

        $count = 0;
        foreach ($sources as $source) {
            FetchJobsFromSource::dispatch($source);
            $this->line("  → Queued: [{$source->id}] {$source->name}");
            $count++;
        }

        $this->newLine();
        $this->info("Dispatched {$count} source(s) to job-import queue.");
        $this->info('Run: php artisan queue:work --queue=job-import --timeout=300');

        return self::SUCCESS;
    }
}
