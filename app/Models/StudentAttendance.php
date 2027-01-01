<?php

namespace App\Models;

use App\Enums\AttendanceStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentAttendance extends TenantModel
{
    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'status' => AttendanceStatus::class, 'alert_sent_at' => 'datetime'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AttendanceSession::class, 'attendance_session_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
