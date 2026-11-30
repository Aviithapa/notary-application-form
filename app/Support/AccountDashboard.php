<?php

namespace App\Support;

use App\Models\ExamApplication;
use Illuminate\Support\Collection;

/** Figures for the account dashboard. */
class AccountDashboard
{
    /** @return Collection<string, int> tab => number of applications */
    public function counts(): Collection
    {
        return collect(ExamApplication::ACCOUNT_TABS)->mapWithKeys(fn ($tab) => [$tab => ExamApplication::accountTab($tab)->count()]);
    }

    /** Total paid on applications the account section approved and that were not rejected since. */
    public function verifiedAmount(): float
    {
        return (float) ExamApplication::accountTab('approved')->where('status', '!=', ExamApplication::REJECTED)->sum('paid_amount');
    }

    /** Waiting longest first. */
    public function waiting(int $limit = 8): Collection
    {
        return ExamApplication::accountTab('review')->with(['user.applicantProfile', 'exam.service'])->orderBy('id')->limit($limit)->get();
    }

    public function recentDecisions(int $limit = 8): Collection
    {
        return ExamApplication::whereHas('latestAccountDecision')
            ->with(['user.applicantProfile', 'latestAccountDecision.changedBy'])
            ->get()->sortByDesc('latestAccountDecision.id')->take($limit)->values();
    }
}
