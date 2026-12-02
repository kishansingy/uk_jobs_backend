<?php

namespace App\Contracts;

use App\DTOs\JobData;
use App\Models\JobSource;

interface JobSourceInterface
{
    /**
     * Fetch jobs from this source as a generator, yielding JobData one at a time.
     * This avoids loading all pages into memory at once.
     *
     * @return \Generator<JobData>
     */
    public function stream(JobSource $source): \Generator;

    /**
     * Fetch jobs from this source and return normalised DTOs.
     * @deprecated Use stream() instead to avoid memory issues with large sources.
     * @return JobData[]
     */
    public function fetch(JobSource $source): array;

    /**
     * Whether this source type is supported by this implementation.
     */
    public function supports(string $type): bool;
}
