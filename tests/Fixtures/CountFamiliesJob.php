<?php

namespace Tests\Fixtures;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class CountFamiliesJob implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        Cache::put('job.tenant_id', tenant()->id());
        Cache::put('job.family_count', TenantFamily::query()->count());
    }
}
