<?php

namespace App\Models;

use App\Enums\MessageStatus;
use App\Enums\MessageType;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class WhatsappMessage extends TenantModel
{
    protected function casts(): array
    {
        return [
            'type' => MessageType::class,
            'status' => MessageStatus::class,
            'queue_date' => 'date:Y-m-d',
            'opened_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function related(): MorphTo
    {
        return $this->morphTo();
    }

    /** https://wa.me/923001234567?text=... */
    public function deepLink(): string
    {
        return 'https://wa.me/'.$this->recipient_phone.'?text='.rawurlencode($this->body);
    }
}
