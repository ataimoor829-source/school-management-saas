<?php

namespace App\Jobs\Middleware;

use App\Models\School;
use App\Support\Tenancy\TenantContext;
use Closure;

/**
 * Explicit tenant restoration for jobs that carry a $schoolId property.
 * (Most jobs don't need this: TenancyServiceProvider restores the tenant
 * from Laravel's hidden Context automatically. Use this when a job is
 * dispatched from a non-tenant context, e.g. a super-admin batch run.)
 */
class SetTenant
{
    public function __construct(private readonly int $schoolId) {}

    public function handle(object $job, Closure $next): mixed
    {
        $tenant = app(TenantContext::class);
        $school = School::query()->findOrFail($this->schoolId);

        return $tenant->runAs($school, fn () => $next($job));
    }
}
