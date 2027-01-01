<?php

namespace App\Enums;

/** wa.me deep links can't report delivery, so "sent" is confirmed by the clerk. */
enum MessageStatus: string
{
    case Queued = 'queued';
    case Opened = 'opened';   // clerk clicked "Open in WhatsApp" / "Copy"
    case Sent = 'sent';       // clerk confirmed
    case Skipped = 'skipped';
}
