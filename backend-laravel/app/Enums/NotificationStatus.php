<?php

namespace App\Enums;

enum NotificationStatus: string
{
    case Queued = 'queued';
    case Sending = 'sending';
    case Retrying = 'retrying';
    case Sent = 'sent';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
}
