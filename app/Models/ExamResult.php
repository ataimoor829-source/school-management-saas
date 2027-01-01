<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamResult extends TenantModel
{
    protected function casts(): array
    {
        return [
            'total_obtained' => 'decimal:2',
            'total_marks' => 'integer',
            'percentage' => 'decimal:2',
            'is_pass' => 'boolean',
            'class_position' => 'integer',
            'section_position' => 'integer',
            'days_present' => 'integer',
            'days_total' => 'integer',
            'computed_at' => 'datetime',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }
}
