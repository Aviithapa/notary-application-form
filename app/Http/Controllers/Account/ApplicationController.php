<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\ExamApplication;
use App\Models\Service;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The account role's work: check the payment of approved applications, then approve or reject
 * them. Account users only see applications that have reached this stage.
 */
class ApplicationController extends Controller
{
    public function index(Request $request)
    {
        $tab = in_array($request->query('tab'), ExamApplication::ACCOUNT_TABS, true) ? $request->query('tab') : 'review';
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

        return view('admin.pages.account.index', [
            'tab' => $tab,
            'serviceId' => $serviceId,
            'search' => $search,
            'services' => Service::whereHas('exams')->ordered()->get(),
            'counts' => collect(ExamApplication::ACCOUNT_TABS)->mapWithKeys(fn ($name) => [$name => $filtered()->accountTab($name)->count()]),
            'applications' => $filtered()->accountTab($tab)
                ->with(['user.applicantProfile', 'media', 'exam.service', 'latestAccountDecision.changedBy'])
                // Waiting longest first; decided lists show the newest first
                ->when($tab === 'review', fn ($query) => $query->orderBy('id'), fn ($query) => $query->latest('updated_at')->latest('id'))
                ->paginate(25)->withQueryString(),
        ]);
    }

    public function show(ExamApplication $application)
    {
        abort_unless($application->reachedAccount(), 404);

        return view('admin.pages.applications.show', [
            'application' => $application->loadFullDetails()->load('statusLogs.changedBy'),
            'backUrl' => route('account.applications.index'),
            'viewer' => 'account',
        ]);
    }

    public function decide(Request $request, ExamApplication $application)
    {
        abort_unless($application->reachedAccount(), 404);

        $data = $request->validate([
            'status' => ['required', Rule::in(ExamApplication::ACCOUNT_DECISIONS)],
            'remarks' => ['nullable', 'string', 'max:1000', 'required_if:status,' . ExamApplication::REJECTED],
        ], ['remarks.required_if' => __('Give a reason for rejecting the application.')]);

        try {
            DB::transaction(function () use ($application, $data, $request) {
                // Locked so two people deciding at once cannot both succeed
                $fresh = ExamApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();
                if ($fresh->status !== ExamApplication::APPROVED) {
                    throw new DomainException(__('This application is no longer waiting for the account section.'));
                }
                $fresh->changeStatus($data['status'], $data['remarks'] ?? null, $request->user());
            });
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('account.applications.index')->with('success', $data['status'] === ExamApplication::REJECTED
            ? __('Application :number rejected.', ['number' => $application->application_number])
            : __('Application :number approved by account.', ['number' => $application->application_number]));
    }
}
