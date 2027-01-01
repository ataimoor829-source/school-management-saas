<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceSession extends TenantModel
{
    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'present_count' => 'integer',
            'absent_count' => 'integer',
            'late_count' => 'integer',
            'leave_count' => 'integer',
            'recorded_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function records(): HasMany
    {
        return $this->hasMany(StudentAttendance::class);
    }

    public function taker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by');
    }
}
