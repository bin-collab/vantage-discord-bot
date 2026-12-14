<?php

namespace App\Enums;

enum TicketStatus: string
{
    case New = 'new';
    case Assigned = 'assigned';
    case InProgress = 'in_progress';
    case WaitingPartner = 'waiting_partner';
    case WaitingInternal = 'waiting_internal';
    case Resolved = 'resolved';
    case Closed = 'closed';

    public function label(): string
    {
        return __('enums.ticket_status.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::New => 'info',
            self::Assigned => 'primary',
            self::InProgress => 'warning',
            self::WaitingPartner => 'gray',
            self::WaitingInternal => 'warning',
            self::Resolved => 'success',
            self::Closed => 'gray',
        };
    }
}
