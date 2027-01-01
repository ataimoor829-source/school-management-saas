<?php

namespace App\Providers;

use App\Models\School;
use App\Support\Tenancy\TenantContext;
use Illuminate\Log\Context\Repository as ContextRepository;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\ServiceProvider;

class TenancyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped: reset per request / per queued job (safe for Octane & queue workers).
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        // Queued jobs carry the dispatching request's hidden Context; restore the tenant from it.
        Context::hydrated(function (ContextRepository $context): void {
            $schoolId = $context->getHidden(TenantContext::CONTEXT_KEY);

            if ($schoolId !== null) {
                $school = School::query()->find($schoolId);

                if ($school !== null) {
                    $this->app->make(TenantContext::class)->set($school);
                }
            }
        });
    }
}
