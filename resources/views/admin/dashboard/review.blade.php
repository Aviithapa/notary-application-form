@extends('admin.layout.app')

{{-- Dashboard of a review stage (account, sachiv): what is waiting, totals and recent decisions. --}}
@php
    $stage = $dashboard->stage;
    $counts = $dashboard->counts();
    $waiting = $dashboard->waiting();
    $recent = $dashboard->recentDecisions();
    $tz = config('app.business_timezone');
    $list = fn (string $tab) => $stage->route('index', ['tab' => $tab]);
@endphp

@section('content')
    <div class="row">
        <div class="col-12"><div class="page-title-box"><h4 class="page-title">{{ __('Dashboard') }}</h4></div></div>
    </div>

    <div class="row g-3 mb-3">
        @foreach (array_filter([
            ['label' => $stage->tabLabel('review'), 'value' => $counts['review'], 'icon' => 'bi-hourglass-split', 'tone' => 'warning', 'url' => $list('review')],
            ['label' => $stage->tabLabel('approved'), 'value' => $counts['approved'], 'icon' => 'bi-check2-circle', 'tone' => 'success', 'url' => $list('approved')],
            ['label' => $stage->tabLabel('rejected'), 'value' => $counts['rejected'], 'icon' => 'bi-x-circle', 'tone' => 'danger', 'url' => $list('rejected')],
            $stage !== \App\Enums\ReviewStage::ACCOUNT ? null : ['label' => __('Verified amount'), 'value' => __('Rs.') . ' ' . number_format($dashboard->verifiedAmount(), 0), 'icon' => 'bi-cash-coin', 'tone' => 'primary'],
        ]) as $tile)
            <div class="col-6 col-xl">
                <a @isset($tile['url']) href="{{ $tile['url'] }}" @endisset class="card h-100 mb-0 text-reset text-decoration-none">
                    <div class="card-body">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="text-muted">{{ $tile['label'] }}</span>
                            <span class="badge bg-{{ $tile['tone'] }}-subtle text-{{ $tile['tone'] }} fs-5"><i class="bi {{ $tile['icon'] }}"></i></span>
                        </div>
                        <div class="fs-3 fw-semibold lh-1">{{ $tile['value'] }}</div>
                    </div>
                </a>
            </div>
        @endforeach
    </div>

    @if ($stage === \App\Enums\ReviewStage::SACHIV)
        @include('admin.dashboard.partials.exam-record', ['exams' => $dashboard->examRecord()])
    @endif

    <div class="row g-3">
        <div class="col-xl-7">
            <div class="card">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h5 class="card-title m-0">{{ $stage->waitingLabel() }}</h5>
                        <a href="{{ $list('review') }}" class="small">{{ __('View all') }} →</a>
                    </div>
                    @forelse ($waiting as $application)
                        <div class="d-flex align-items-center justify-content-between gap-2 py-2 border-top">
                            <div style="min-width: 0;">
                                <div class="fw-semibold">{{ $application->user->applicantProfile?->localized('name') ?: $application->user->email }}</div>
                                <div class="text-muted small">{{ $application->application_number }} · {{ $application->exam->service->localized('name') }}</div>
                            </div>
                            <div class="d-flex align-items-center gap-3 text-nowrap">
                                <span>{{ $application->fee_amount === null ? __('Free') : __('Rs.') . ' ' . number_format((float) $application->paid_amount, 0) }}</span>
                                <a href="{{ $stage->route('show', $application) }}" class="btn btn-sm btn-primary">{{ __('Review') }}</a>
                            </div>
                        </div>
                    @empty
                        <div class="text-center text-muted py-4">{{ __('No applications are waiting for you.') }}</div>
                    @endforelse
                </div>
            </div>
        </div>
        <div class="col-xl-5">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title mb-3">{{ __('Recent decisions') }}</h5>
                    @forelse ($recent as $application)
                        @php $decision = $application->{$stage->decisionRelation()}; @endphp
                        <a href="{{ $stage->route('show', $application) }}" class="d-flex align-items-center justify-content-between gap-2 py-2 border-top text-reset text-decoration-none">
                            <div style="min-width: 0;">
                                <div class="fw-semibold">{{ $application->application_number }}</div>
                                <div class="text-muted small">{{ $decision->created_at->setTimezone($tz)->format('Y-m-d H:i') }} · {{ $decision->changedBy?->username ?: $decision->changedBy?->email }}</div>
                            </div>
                            <span class="badge {{ \App\Models\ExamApplication::STATUSES[$decision->to_status][1] }}">{{ $decision->toLabel() }}</span>
                        </a>
                    @empty
                        <div class="text-center text-muted py-4">{{ __('No decisions yet.') }}</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
@endsection
