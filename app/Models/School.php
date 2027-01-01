<?php

namespace App\Models;

use App\Enums\SchoolStatus;
use Database\Factories\SchoolFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The tenant. NOT tenant-scoped itself; every tenant table carries school_id -> schools.id.
 */
class School extends Model
{
    /** @use HasFactory<SchoolFactory> */
    use HasFactory, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => SchoolStatus::class,
            'settings' => 'array',
            'working_days' => 'array',
            'late_fee_fixed' => 'integer',
            'trial_ends_at' => 'datetime',
            'fee_due_day' => 'integer',
            'late_fee_per_day' => 'integer',
            'late_fee_cap' => 'integer',
            'academic_year_start_month' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isAccessible(): bool
    {
        return $this->status->canAccess();
    }

    /** Read a value from the JSON settings column with a default. */
    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings, $key, $default);
    }
}
