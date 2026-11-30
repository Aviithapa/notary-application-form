<?php

namespace App\Support;

use App\Enums\ReviewStage;
use App\Models\ExamApplication;
use Illuminate\Support\Collection;

/** Figures for the dashboard of a review stage (account, sachiv). */
class ReviewDashboard
{
    public function __construct(public readonly ReviewStage $stage)
    {
    }

    /** @return Collection<string, int> tab => number of applications */
    public function counts(): Collection
    {
        return collect(ReviewStage::TABS)->mapWithKeys(fn ($tab) => [$tab => ExamApplication::reviewTab($this->stage, $tab)->count()]);
    }

    /** Total paid on applications this stage approved and that were not rejected since. */
    public function verifiedAmount(): float
    {
        return (float) ExamApplication::reviewTab($this->stage, 'approved')->where('status', '!=', ExamApplication::REJECTED)->sum('paid_amount');
    }

    /** Waiting longest first. */
    public function waiting(int $limit = 8): Collection
    {
        return ExamApplication::reviewTab($this->stage, 'review')->with(['user.applicantProfile', 'exam.service'])->orderBy('id')->limit($limit)->get();
    }

    public function recentDecisions(int $limit = 8): Collection
    {
        $relation = $this->stage->decisionRelation();

        return ExamApplication::visibleAt($this->stage)->whereHas($relation)
            ->with(['user.applicantProfile', "$relation.changedBy"])
            ->get()->sortByDesc("$relation.id")->take($limit)->values();
    }
}
