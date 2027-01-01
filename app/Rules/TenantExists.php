<?php

namespace App\Rules;

use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rules\Exists;

/**
 * exists:<table>,id limited to the current school, so a form can never point
 * at another school's class, section, family or challan.
 */
final class TenantExists
{
    public static function in(string $table, string $column = 'id'): Exists
    {
        return (new Exists($table, $column))->where('school_id', app(TenantContext::class)->id());
    }
}
