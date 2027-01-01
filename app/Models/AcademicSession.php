<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademicSession extends TenantModel
{
    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'is_current' => 'boolean'];
    }

    public static function current(): ?self
    {
        return static::query()->where('is_current', true)->first();
    }

    /** The session whose date range contains the given day. */
    public static function forDate(\DateTimeInterface $date): ?self
    {
        return static::query()
            ->whereDate('starts_on', '<=', $date)
            ->whereDate('ends_on', '>=', $date)
            ->first();
    }

    public function feeStructures(): HasMany
    {
        return $this->hasMany(FeeStructure::class);
    }

    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class);
    }
}
