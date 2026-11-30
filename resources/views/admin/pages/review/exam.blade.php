@extends('admin.layout.app')

{{-- Everyone who applied to an exam and where each application is now (sachiv, read-only). --}}
@php
    use App\Enums\ReviewStage;
    use App\Models\ExamApplication;

    $tz = config('app.business_timezone');
    $url = fn (?string $key) => route('sachiv.exams.show', [$exam] + array_filter(['status' => $key, 'search' => $search]));
@endphp

@section('content')
    @include('admin.component.breadcrumb', ['title' => __('Exam-wise applicants')])

    <div class="card">
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <h5 class="mb-1">{{ $exam->localized('title') }}</h5>
                <div class="text-muted small">
                    {{ $exam->service->localized('name') }}
                    @if ($exam->exam_date_bs) · {{ __('Exam date') }}: {{ $exam->exam_date_bs }} {{ __('B.S.') }} @endif
                </div>
            </div>
            <form method="GET" action="{{ route('sachiv.exams.show', $exam) }}" class="d-flex flex-wrap gap-2">
                @if ($status) <input type="hidden" name="status" value="{{ $status }}"> @endif
                <input type="search" name="search" value="{{ $search }}" class="form-control form-control-sm" style="width: 220px;"
                    placeholder="{{ __('Application no., name or email') }}" aria-label="{{ __('Search') }}">
                <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-search"></i> {{ __('Search') }}</button>
                @if ($search !== '')
                    <a href="{{ route('sachiv.exams.show', [$exam] + array_filter(['status' => $status])) }}" class="btn btn-sm btn-light">{{ __('Clear') }}</a>
                @endif
                <a href="{{ route('dashboard') }}" class="btn btn-sm btn-light"><i class="bi bi-arrow-left"></i> {{ __('Back') }}</a>
            </form>
        </div>
    </div>

    <ul class="nav nav-pills flex-wrap gap-1 mb-3 review-tabs">
        <li class="nav-item">
            <a href="{{ $url(null) }}" class="nav-link {{ $status ? '' : 'active' }}">
                {{ __('All') }} <span class="badge bg-light text-dark ms-1">{{ $statusCounts->sum() }}</span>
            </a>
        </li>
        @foreach ($statuses as $key)
            <li class="nav-item">
                <a href="{{ $url($key) }}" class="nav-link {{ $status === $key ? 'active' : '' }}">
                    {{ __(ExamApplication::STATUSES[$key][0]) }} <span class="badge bg-light text-dark ms-1">{{ $statusCounts[$key] ?? 0 }}</span>
                </a>
            </li>
        @endforeach
    </ul>

    <div class="card">
        <div class="card-body p-0">
            @if ($applications->isEmpty())
                <div class="text-center text-muted py-5">{{ __('No applications here yet.') }}</div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>{{ __('Application no.') }}</th>
                                <th>{{ __('Applicant') }}</th>
                                <th>{{ __('Applied on') }}</th>
                                <th>{{ __('Fee') }} / {{ __('Paid') }}</th>
                                <th>{{ __('Current stage') }}</th>
                                <th>{{ __('Now with') }}</th>
                                <th>{{ __('Last change') }}</th>
                                <th class="text-end">{{ __('Actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($applications as $application)
                                @php
                                    $profile = $application->user->applicantProfile;
                                    $applied = $application->created_at->setTimezone($tz);
                                    $log = $application->latestStatusLog;
                                @endphp
                                <tr>
                                    <td class="fw-semibold text-nowrap">
                                        {{ $application->application_number }}
                                        @if ($application->roll_number)
                                            <div class="text-muted small fw-normal">{{ __('Roll no.') }} {{ $application->rollNumberLabel() }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <div>{{ $profile?->localized('name') ?: '—' }}</div>
                                        <div class="text-muted small">{{ $application->user->email }}@if ($profile?->phone) · {{ $profile->phone }}@endif</div>
                                    </td>
                                    <td class="text-nowrap small">
                                        {{ \App\Support\NepaliDate::adToBs($applied->toDateString()) }} {{ __('B.S.') }}
                                        <div class="text-muted">{{ $applied->format('Y-m-d H:i') }}</div>
                                    </td>
                                    <td class="text-nowrap">
                                        {{ $application->fee_amount === null ? __('Free') : __('Rs.') . ' ' . number_format((float) $application->fee_amount, 2) }}
                                        @if ($application->fee_amount !== null)
                                            <div class="small {{ (float) $application->paid_amount < (float) $application->fee_amount ? 'text-danger fw-semibold' : 'text-muted' }}">{{ __('Paid') }}: {{ number_format((float) $application->paid_amount, 2) }}</div>
                                        @endif
                                    </td>
                                    <td>@include('admin.pages.applications.partials.status')</td>
                                    <td class="text-nowrap">{{ $application->currentlyWith() ?? '—' }}</td>
                                    <td class="small" style="min-width: 150px;">
                                        @if ($log)
                                            <div>{{ $log->created_at->setTimezone($tz)->format('Y-m-d H:i') }}</div>
                                            <div class="text-muted">{{ $log->changedBy?->username ?: $log->changedBy?->email }}</div>
                                            @if ($log->remarks) <div>{{ $log->remarks }}</div> @endif
                                        @endif
                                    </td>
                                    <td class="text-end text-nowrap">
                                        @if (in_array($application->id, $openable, true))
                                            <a href="{{ ReviewStage::SACHIV->route('show', $application) }}" class="btn btn-sm btn-primary">
                                                <i class="bi bi-eye"></i> {{ $application->status === ReviewStage::SACHIV->waitingStatus() ? __('Review') : __('View') }}
                                            </a>
                                        @else
                                            <span class="text-muted small">{{ __('Not yet with you') }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <div class="mt-2">{{ $applications->links('pagination::bootstrap-5') }}</div>
@endsection

@push('styles')
    <style>
        .review-tabs .nav-link { padding: .3rem .7rem; font-size: .85rem; border: 1px solid #e3e8f4; }
        .review-tabs .nav-link.active { background-color: #003893; border-color: #003893; }
    </style>
@endpush
