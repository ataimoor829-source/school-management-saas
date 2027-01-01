<?php

namespace App\Support\Tenancy;

use App\Models\School;
use Closure;
use Illuminate\Support\Facades\Context;

/**
 * Holds the school ("tenant") the current request, job or command is acting for.
 *
 * Registered as a scoped singleton so it is reset between requests/jobs
 * (Octane- and queue-worker-safe). The school id is also written to Laravel's
 * hidden Context so it is automatically carried into queued jobs and restored
 * by the Context::hydrated() hook in TenancyServiceProvider.
 *
 * Tenant-scoped queries FAIL CLOSED: with no school set and no explicit bypass,
 * the SchoolScope returns zero rows instead of leaking every tenant's data.
 */
class TenantContext
{
    public const CONTEXT_KEY = 'tenancy.school_id';

    private ?School $school = null;

    private int $bypassDepth = 0;

    public function set(School $school): void
    {
        $this->school = $school;
        Context::addHidden(self::CONTEXT_KEY, $school->getKey());
    }

    public function forget(): void
    {
        $this->school = null;
        Context::forgetHidden(self::CONTEXT_KEY);
    }

    public function school(): ?School
    {
        return $this->school;
    }

    public function id(): ?int
    {
        return $this->school?->getKey();
    }

    public function hasSchool(): bool
    {
        return $this->school !== null;
    }

    /** The current school, or an exception when none is resolved. */
    public function schoolOrFail(): School
    {
        return $this->school ?? throw new TenantNotResolvedException;
    }

    public function isBypassed(): bool
    {
        return $this->bypassDepth > 0;
    }

    /**
     * Run a callback as a given school, restoring the previous tenant afterwards.
     * Use in console commands and jobs that loop over schools.
     *
     * @template T
     *
     * @param  Closure(School): T  $callback
     * @return T
     */
    public function runAs(School $school, Closure $callback): mixed
    {
        $previous = $this->school;
        $this->set($school);

        try {
            return $callback($school);
        } finally {
            $previous ? $this->set($previous) : $this->forget();
        }
    }

    /**
     * Run a callback with tenant scoping disabled (super-admin / platform tasks only).
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function withoutTenancy(Closure $callback): mixed
    {
        $this->bypassDepth++;

        try {
            return $callback();
        } finally {
            $this->bypassDepth--;
        }
    }
}
