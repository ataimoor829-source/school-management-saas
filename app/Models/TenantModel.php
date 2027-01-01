<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Base class for every school-owned table: tenant scope, school_id stamping
 * and cross-tenant write guards come from BelongsToSchool.
 */
abstract class TenantModel extends Model
{
    use BelongsToSchool, HasFactory;

    protected $guarded = ['id'];

    /**
     * Datetimes serialize with the school's UTC offset (e.g. +05:00) so the
     * browser never shifts them; date-only columns use the `date:Y-m-d` cast.
     */
    protected function serializeDate(\DateTimeInterface $date): string
    {
        return CarbonImmutable::instance($date)->toIso8601String();
    }
}
