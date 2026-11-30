<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReviewStage;
use App\Http\Controllers\Controller;
use App\Models\ExamApplication;
use App\Models\Service;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The account and sachiv roles' work: approve or reject the applications waiting at their stage.
 * Staff only see applications that have reached their stage (see ReviewStage).
 */
class ReviewController extends Controller
{
    public function index(Request $request)
    {
        $stage = $this->stage($request);
        $tab = in_array($request->query('tab'), ReviewStage::TABS, true) ? $request->query('tab') : 'review';
        $serviceId = $request->integer('service') ?: null;
        $search = trim((string) $request->query('search'));

        $filtered = fn () => ExamApplication::query()
            ->when($serviceId, fn ($query) => $query->whereHas('exam', fn ($exam) => $exam->where('service_id', $serviceId)))
            ->when($search !== '', function ($query) use ($search) {
                $like = "%$search%";
                $query->where(fn ($q) => $q->where('application_number', 'like', $like)
                    ->orWhereHas('user', fn ($user) => $user->where('email', 'like', $like)
                        ->orWhereHas('applicantProfile', fn ($profile) => $profile->where('name', 'like', $like)->orWhere('name_np', 'like', $like))));
            });

        return view('admin.pages.review.index', [
            'stage' => $stage,
            'tab' => $tab,
            'serviceId' => $serviceId,
            'search' => $search,
            'services' => Service::whereHas('exams')
                ->when($stage->examServicesOnly(), fn ($query) => $query->where('requires_exam', true))->ordered()->get(),
            'counts' => collect(ReviewStage::TABS)->mapWithKeys(fn ($name) => [$name => $filtered()->reviewTab($stage, $name)->count()]),
            'applications' => $filtered()->reviewTab($stage, $tab)
                ->with(['user.applicantProfile', 'media', 'exam.service', $stage->decisionRelation() . '.changedBy'])
                // Waiting longest first; decided lists show the newest first
                ->when($tab === 'review', fn ($query) => $query->orderBy('id'), fn ($query) => $query->latest('updated_at')->latest('id'))
                ->paginate(25)->withQueryString(),
        ]);
    }

    public function show(Request $request, ExamApplication $application)
    {
        $stage = $this->stage($request);
        abort_unless($application->isVisibleAt($stage), 404);

        return view('admin.pages.applications.show', [
            'application' => $application->loadFullDetails()->load('statusLogs.changedBy'),
            'backUrl' => $stage->route('index'),
            'viewer' => $stage->value,
        ]);
    }

    public function decide(Request $request, ExamApplication $application)
    {
        $stage = $this->stage($request);
        abort_unless($application->isVisibleAt($stage), 404);

        $data = $request->validate([
            'status' => ['required', Rule::in($stage->decisions())],
            'remarks' => ['nullable', 'string', 'max:1000', 'required_if:status,' . ExamApplication::REJECTED],
        ], ['remarks.required_if' => __('Give a reason for rejecting the application.')]);

        try {
            DB::transaction(function () use ($application, $data, $request, $stage) {
                // Locked so two people deciding at once cannot both succeed
                $fresh = ExamApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();
                if ($fresh->status !== $stage->waitingStatus()) {
                    throw new DomainException(__('This application is no longer waiting for your review.'));
                }
                $fresh->changeStatus($data['status'], $data['remarks'] ?? null, $request->user());
            });
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect($stage->route('index'))->with('success', $data['status'] === ExamApplication::REJECTED
            ? __('Application :number rejected.', ['number' => $application->application_number])
            : __('Application :number: :status.', [
                'number' => $application->application_number,
                'status' => __(ExamApplication::STATUSES[$data['status']][0]),
            ]));
    }

    private function stage(Request $request): ReviewStage
    {
        return ReviewStage::forUser($request->user()) ?? abort(403);
    }
}
