<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReviewStage;
use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamApplication;
use Illuminate\Http\Request;

/**
 * The sachiv's read-only record of everyone who applied to an exam and the stage each is at, whether
 * or not the application has reached the sachiv. Full applications open only once it has.
 */
class ExamRecordController extends Controller
{
    public function show(Request $request, Exam $exam)
    {
        $exam->load('service');
        abort_unless($exam->service->requires_exam, 404);

        $statuses = ExamApplication::statusesFor($exam->service);
        $status = in_array($request->query('status'), $statuses, true) ? $request->query('status') : null;
        $search = trim((string) $request->query('search'));

        $filtered = fn () => ExamApplication::where('exam_id', $exam->id)->search($search);
        $applications = $filtered()
            ->when($status, fn ($query) => $query->where('status', $status))
            ->with(['user.applicantProfile', 'latestStatusLog.changedBy'])
            ->orderBy('id')
            ->paginate(25)->withQueryString();
        // Every row shares the exam already loaded
        $applications->each(fn ($application) => $application->setRelation('exam', $exam));

        return view('admin.pages.review.exam', [
            'exam' => $exam,
            'statuses' => $statuses,
            'status' => $status,
            'search' => $search,
            'statusCounts' => $filtered()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'applications' => $applications,
            'openable' => ExamApplication::visibleAt(ReviewStage::SACHIV)->whereKey($applications->modelKeys())->pluck('id')->all(),
        ]);
    }
}
