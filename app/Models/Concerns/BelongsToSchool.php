<?php

namespace App\Models\Concerns;

use App\Models\School;
use App\Models\Scopes\SchoolScope;
use App\Support\Tenancy\CrossTenantWriteException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantNotResolvedException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Makes an Eloquent model tenant-owned.
 *
 *  - Adds the SchoolScope global scope (fail-closed reads).
 *  - Stamps school_id on create from the TenantContext.
 *  - Refuses to create/update/delete a row belonging to a different school.
 *  - Refuses to move a row between schools by changing school_id.
 *
 * @mixin Model
 */
trait BelongsToSchool
{
    public static function bootBelongsToSchool(): void
    {
        static::addGlobalScope(new SchoolScope);

        static::creating(function (Model $model): void {
            $tenant = app(TenantContext::class);

            if (! $model->getAttribute('school_id')) {
                if (! $tenant->hasSchool()) {
                    throw new TenantNotResolvedException(
                        'Cannot create '.class_basename($model).' without a school context.'
                    );
                }

                $model->setAttribute('school_id', $tenant->id());
            }

            static::guardTenant($model);
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('school_id')) {
                throw new CrossTenantWriteException(
                    class_basename($model).' cannot be moved to another school.'
                );
            }

            static::guardTenant($model);
        });

        static::deleting(fn (Model $model) => static::guardTenant($model));
    }

    protected static function guardTenant(Model $model): void
    {
        $tenant = app(TenantContext::class);

        if ($tenant->isBypassed() || ! $tenant->hasSchool()) {
            return;
        }

        if ((int) $model->getAttribute('school_id') !== (int) $tenant->id()) {
            throw new CrossTenantWriteException(
                class_basename($model).' belongs to a different school.'
            );
        }
    }

    public function initializeBelongsToSchool(): void
    {
        // school_id is always set by the trait, never by mass assignment.
        if (! in_array('school_id', $this->guarded, true) && $this->guarded !== ['*']) {
            $this->guarded[] = 'school_id';
        }
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /** Explicitly query across every school (super-admin reports, platform jobs). */
    public static function acrossSchools(): Builder
    {
        return static::withoutGlobalScope(SchoolScope::class);
    }
}
