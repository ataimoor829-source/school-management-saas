<?php

namespace Tests\Fixtures;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Minimal tenant model over the real `families` table (full models arrive in Phase 2). */
class TenantFamily extends Model
{
    use BelongsToSchool;

    protected $table = 'families';

    protected $guarded = ['id'];
}
