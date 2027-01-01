<?php

use App\Models\School;
use App\Support\Tenancy\TenantContext;

if (! function_exists('tenant')) {
    /** The tenant context, or the current School when $resolve is true. */
    function tenant(bool $resolve = false): TenantContext|School|null
    {
        $context = app(TenantContext::class);

        return $resolve ? $context->school() : $context;
    }
}
