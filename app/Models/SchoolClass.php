<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchoolClass extends TenantModel
{
    protected $table = 'school_classes';

    protected function casts(): array
    {
        return ['level' => 'integer', 'is_active' => 'boolean'];
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('level');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class);
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'class_subjects')
            ->withPivot(['id', 'default_total_marks', 'sort_order'])
            ->orderByPivot('sort_order');
    }

    public function feeStructures(): HasMany
    {
        return $this->hasMany(FeeStructure::class);
    }
}
