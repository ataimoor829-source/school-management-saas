<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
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
}
