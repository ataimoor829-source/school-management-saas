<?php

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;

/**
 * Audit trail for money-sensitive actions (voids, cancellations, concessions).
 */
class ActivityLogger
{
    public function log(string $event, ?Model $subject = null, array $properties = [], ?int $userId = null): ActivityLog
    {
        $log = new ActivityLog([
            'user_id' => $userId ?? auth()->id(),
            'event' => $event,
            'properties' => $properties ?: null,
            'ip_address' => app()->runningInConsole() ? null : request()->ip(),
        ]);

        if ($subject !== null) {
            $log->subject()->associate($subject);
        }

        $log->save();

        return $log;
    }
}
