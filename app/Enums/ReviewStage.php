<?php

namespace App\Enums;

use App\Models\ExamApplication;
use App\Models\User;

/**
 * Council staff who review applications after the admin's approval, in order. Each stage has a role
 * of the same name, picks applications up in one status and approves them to the next (or rejects).
 * The decision relation names are on ExamApplication.
 */
enum ReviewStage: string
{
    case ACCOUNT = RoleEnum::ACCOUNT;
    case SACHIV = RoleEnum::SACHIV;

    public const TABS = ['review', 'approved', 'rejected'];

    /** The stage a user works at, if any. */
    public static function forUser(?User $user): ?self
    {
        return self::tryFrom((string) $user?->mainRole()?->name);
    }

    /** Status in which applications wait for this stage. */
    public function waitingStatus(): string
    {
        return match ($this) {
            self::ACCOUNT => ExamApplication::APPROVED,
            self::SACHIV => ExamApplication::ACCOUNT_APPROVED,
        };
    }

    /** Status this stage approves to. */
    public function approvesTo(): string
    {
        return match ($this) {
            self::ACCOUNT => ExamApplication::ACCOUNT_APPROVED,
            self::SACHIV => ExamApplication::READY_FOR_ADMIT_CARD,
        };
    }

    /** @return string[] */
    public function decisions(): array
    {
        return [$this->approvesTo(), ExamApplication::REJECTED];
    }

    /** ExamApplication relation holding this stage's latest decision. */
    public function decisionRelation(): string
    {
        return match ($this) {
            self::ACCOUNT => 'latestAccountDecision',
            self::SACHIV => 'latestSachivDecision',
        };
    }

    /** Admit cards only exist for services with an exam, so the others never reach the sachiv. */
    public function examServicesOnly(): bool
    {
        return $this === self::SACHIV;
    }

    public function tabLabel(string $tab): string
    {
        return match ($tab) {
            'review' => __('To review'),
            'rejected' => __('Rejected'),
            default => $this === self::ACCOUNT ? __('Voucher verified') : __('Ready for admit card'),
        };
    }

    public function waitingLabel(): string
    {
        return $this === self::ACCOUNT ? __('Waiting for voucher verification') : __('Waiting for your review');
    }

    public function approveLabel(): string
    {
        return $this === self::ACCOUNT ? __('Verify voucher') : __('Mark ready for admit card');
    }

    /** URL of one of the stage's pages: index, show or decide. */
    public function route(string $page, mixed $parameters = []): string
    {
        return route("{$this->value}.applications.$page", $parameters);
    }
}
