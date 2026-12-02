<?php

namespace App\Jobs;

use App\Models\Job as JobModel;
use App\Services\Jobs\JobClassificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessJobClassification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 2;
    public int $backoff = 30;

    // Named $jobModel to avoid conflict with InteractsWithQueue::$job
    public function __construct(public JobModel $jobModel) {}

    public function handle(JobClassificationService $classifier): void
    {
        $classifier->classify($this->jobModel);
    }

    public function tags(): array
    {
        return ['job:' . $this->jobModel->id];
    }
}
