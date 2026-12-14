<?php

namespace App\Enums;

enum AiDecisionType: string
{
    case Answered = 'answered';
    case RefusedInvestmentAdvice = 'refused_investment_advice';
    case EscalatedAccountIssue = 'escalated_account_issue';
    case EscalatedLowConfidence = 'escalated_low_confidence';
    case Error = 'error';

    public function label(): string
    {
        return __('enums.ai_decision_type.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Answered => 'success',
            self::RefusedInvestmentAdvice => 'danger',
            self::EscalatedAccountIssue => 'warning',
            self::EscalatedLowConfidence => 'info',
            self::Error => 'danger',
        };
    }
}
