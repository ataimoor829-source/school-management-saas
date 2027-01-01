<?php

namespace App\Models;

use App\Enums\AttendanceStatus;
use App\Enums\LeaveType;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffAttendance extends TenantModel
{
    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'status' => AttendanceStatus::class, 'leave_type' => LeaveType::class];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }
}
