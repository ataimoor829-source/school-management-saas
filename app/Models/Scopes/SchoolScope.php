<?php

namespace App\Models\Scopes;

use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Restricts every query on a tenant model to the current school.
 *
 * - School resolved  -> WHERE <table>.school_id = ?
 * - Bypass active    -> no constraint (platform/super-admin code paths)
 * - Neither          -> WHERE 1 = 0 (fail closed: never leak other schools' rows)
 */
class SchoolScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $tenant = app(TenantContext::class);

        if ($tenant->isBypassed()) {
            return;
        }

        if ($tenant->hasSchool()) {
            $builder->where($model->qualifyColumn('school_id'), $tenant->id());

            return;
        }

        $builder->whereRaw('1 = 0');
    }
}
