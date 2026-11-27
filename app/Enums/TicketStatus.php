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
        return match ($this) {
            self::New => '新建 (NEW)',
            self::Assigned => '已分配 (ASSIGNED)',
            self::InProgress => '处理中 (IN_PROGRESS)',
            self::WaitingPartner => '等待伙伴回复',
            self::WaitingInternal => '等待内部协查',
            self::Resolved => '已解决 (RESOLVED)',
            self::Closed => '已关闭 (CLOSED)',
        };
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
