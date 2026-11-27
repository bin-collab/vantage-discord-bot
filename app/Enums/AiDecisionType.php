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
        return match ($this) {
            self::Answered => '知识库已回答',
            self::RefusedInvestmentAdvice => '拦截：禁止投资/交易建议',
            self::EscalatedAccountIssue => '转人工：账户/合规问题',
            self::EscalatedLowConfidence => '转人工：低置信度/无匹配',
            self::Error => '模型调用异常',
        };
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
