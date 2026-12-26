<?php

namespace App\Modules\BusinessProcesses\Enums;

/** What happened to one copy of a notice: in the bell, or by email (step 9d). */
enum DeliveryStatus: string
{
    case Waiting = 'waiting';
    case Sent = 'sent';
    case Failed = 'failed';
    case NotSent = 'not_sent';

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'Waiting to send',
            self::Sent => 'Sent',
            self::Failed => 'Failed',
            self::NotSent => 'Not sent',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Waiting => 'warning',
            self::Sent => 'success',
            self::Failed => 'danger',
            self::NotSent => 'gray',
        };
    }
}
