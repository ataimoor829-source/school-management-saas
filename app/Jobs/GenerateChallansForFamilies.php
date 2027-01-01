<?php

namespace App\Jobs;

use App\Models\ChallanBatch;
use App\Services\Fees\FeeChallanService;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * One chunk of a monthly challan batch. The school (tenant) is restored from the
 * dispatching request's hidden Context by TenancyServiceProvider.
 */
class GenerateChallansForFamilies implements ShouldQueue
{
    use Batchable, Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    /** @param list<int> $familyIds */
    public function __construct(
        public readonly int $challanBatchId,
        public readonly array $familyIds,
    ) {}

    public function handle(FeeChallanService $service): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        // Re-running a chunk is safe: families that already have the month's challan are skipped.
        $service->processFamilies(ChallanBatch::query()->findOrFail($this->challanBatchId), $this->familyIds);
    }

    public function backoff(): array
    {
        return [10, 60];
    }
}
