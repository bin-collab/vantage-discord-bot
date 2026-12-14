<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum AdminNavigationGroup: string implements HasLabel
{
    case Members = 'members';
    case Community = 'community';
    case Moderation = 'moderation';
    case AiFaq = 'ai_faq';
    case Content = 'content';
    case Tickets = 'tickets';
    case Analytics = 'analytics';
    case System = 'system';

    public function getLabel(): string
    {
        return __('admin.nav.groups.'.$this->value);
    }
}
