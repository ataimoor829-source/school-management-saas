<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProxyAssignment extends TenantModel
{
    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d'];
    }

    public function timetableEntry(): BelongsTo
    {
        return $this->belongsTo(TimetableEntry::class);
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function absentStaff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'absent_staff_id');
    }

    public function substituteStaff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'substitute_staff_id');
    }
}
