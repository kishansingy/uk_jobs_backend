<?php

use App\Jobs\CloseExpiredJobs;
use App\Jobs\FetchJobsFromSource;
use App\Jobs\SendJobAlertNotifications;
use App\Models\JobSource;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

// ─────────────────────────────────────────────────────────────────────────────
// JOB IMPORT — every hour, all registered categories
//
// Strategy:
//   - Runs every 5 minutes but each source has its own fetch_interval_minutes
//     (default 60) so each source only actually fetches once per hour.
//   - Fetches ALL active/authorised pull sources — not filtered by profession.
//     This ensures every category stays up-to-date regardless of which
//     candidate professions are registered.
//   - Deduplication is handled inside JobIngestionService::upsertJob() using
//     external_id — existing jobs are updated, new ones inserted, nothing duplicated.
// ─────────────────────────────────────────────────────────────────────────────
Schedule::call(function () {
    $now     = now();
    $queued  = 0;
    $skipped = 0;

    JobSource::where('active', true)
        ->where('authorised', true)
        ->where('fetch_method', 'pull')
        ->orderBy('id')
        ->get()
        ->each(function (JobSource $source) use ($now, &$queued, &$skipped) {
            $interval = $source->fetch_interval_minutes ?? 60;

            // Skip if this source was successfully fetched within its interval
            if ($source->last_success_at &&
                $source->last_success_at->diffInMinutes($now) < $interval) {
                $skipped++;
                return;
            }

            FetchJobsFromSource::dispatch($source);
            $queued++;
        });

    if ($queued > 0) {
        Log::info("Scheduler: queued {$queued} source(s) for import, skipped {$skipped} (within interval).");
    }

})->everyFiveMinutes()
  ->name('fetch-all-sources-hourly')
  ->withoutOverlapping()
  ->runInBackground();

// ─────────────────────────────────────────────────────────────────────────────
// JOB MAINTENANCE — close expired/expiring jobs daily at 1am
// ─────────────────────────────────────────────────────────────────────────────
Schedule::job(new CloseExpiredJobs())
    ->dailyAt('01:00')
    ->name('close-expired-jobs');

// ─────────────────────────────────────────────────────────────────────────────
// ALERT NOTIFICATIONS
// ─────────────────────────────────────────────────────────────────────────────
Schedule::job(new SendJobAlertNotifications('daily'))
    ->dailyAt('07:00')
    ->name('daily-alerts');

Schedule::job(new SendJobAlertNotifications('weekly'))
    ->weeklyOn(1, '07:00')
    ->name('weekly-alerts');

Schedule::job(new SendJobAlertNotifications('instant'))
    ->everyFifteenMinutes()
    ->name('instant-alerts');
