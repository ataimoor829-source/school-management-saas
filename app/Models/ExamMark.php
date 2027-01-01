<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamMark extends TenantModel
{
    protected function casts(): array
    {
        return ['obtained_marks' => 'decimal:2', 'is_absent' => 'boolean'];
    }

    public function examSubject(): BelongsTo
    {
        return $this->belongsTo(ExamSubject::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
