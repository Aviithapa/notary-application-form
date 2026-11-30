@extends('admin.layout.app')

{{-- Account section: approved applications waiting for a payment check, and those it approved / rejected. --}}
@php
    use App\Models\ExamApplication;

    $tabs = ['review' => __('To review'), 'approved' => __('Approved'), 'rejected' => __('Rejected')];
    $filters = array_filter(['service' => $serviceId, 'search' => $search]);
    $tz = config('app.business_timezone');
@endphp

@section('content')
    @include('admin.component.breadcrumb', ['title' => __('Applications')])

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <ul class="nav nav-pills gap-1 account-tabs">
            @foreach ($tabs as $key => $label)
                <li class="nav-item">
                    <a href="{{ route('account.applications.index', ['tab' => $key] + $filters) }}" class="nav-link {{ $tab === $key ? 'active' : '' }}">
                        {{ $label }} <span class="badge bg-light text-dark ms-1">{{ $counts[$key] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>

        <form method="GET" action="{{ route('account.applications.index') }}" class="d-flex flex-wrap gap-2">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input type="search" name="search" value="{{ $search }}" class="form-control form-control-sm" style="width: 220px;"
                placeholder="{{ __('Application no., name or email') }}" aria-label="{{ __('Search') }}">
            <select name="service" class="form-select form-select-sm" style="width: auto; max-width: 220px;" aria-label="{{ __('Service') }}">
                <option value="">{{ __('All services') }}</option>
                @foreach ($services as $service)
                    <option value="{{ $service->id }}" @selected($serviceId === $service->id)>{{ $service->localized('name') }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-search"></i> {{ __('Search') }}</button>
            @if ($filters)
                <a href="{{ route('account.applications.index', ['tab' => $tab]) }}" class="btn btn-sm btn-light">{{ __('Clear') }}</a>
            @endif
        </form>
    </div>

    <div class="card">
        <div class="card-body p-0">
            @if ($applications->isEmpty())
                <div class="text-center text-muted py-5">
                    {{ $tab === 'review' ? __('No applications are waiting for you.') : __('No applications here yet.') }}
                </div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>{{ __('Application no.') }}</th>
                                <th>{{ __('Applicant') }}</th>
                                <th>{{ __('Exam') }}</th>
                                <th>{{ __('Fee') }} / {{ __('Paid') }}</th>
                                <th>{{ __('Bank voucher') }}</th>
                                @if ($tab !== 'review') <th>{{ __('Decision') }}</th> @endif
                                <th>{{ __('Status') }}</th>
                                <th class="text-end">{{ __('Actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($applications as $application)
                                @php
                                    $short = (float) $application->paid_amount < (float) $application->fee_amount;
                                    $decision = $application->latestAccountDecision;
                                @endphp
                                <tr>
                                    <td class="fw-semibold text-nowrap">{{ $application->application_number }}</td>
                                    <td>
                                        <div>{{ $application->user->applicantProfile?->localized('name') ?: '—' }}</div>
                                        <div class="text-muted small">{{ $application->user->email }}</div>
                                    </td>
                                    <td style="min-width: 160px;">
                                        <div>{{ $application->exam->localized('title') }}</div>
                                        <div class="text-muted small">{{ $application->exam->service->localized('name') }}</div>
                                    </td>
                                    <td class="text-nowrap">
                                        {{ $application->fee_amount === null ? __('Free') : __('Rs.') . ' ' . number_format((float) $application->fee_amount, 2) }}
                                        @if ($application->is_double_fee) <span class="badge bg-warning-subtle text-warning">{{ __('Double fee') }}</span> @endif
                                        @if ($application->fee_amount !== null)
                                            <div class="small {{ $short ? 'text-danger fw-semibold' : 'text-muted' }}">{{ __('Paid') }}: {{ number_format((float) $application->paid_amount, 2) }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($voucher = $application->getFirstMedia(ExamApplication::VOUCHER))
                                            @include('admin.pages.applicant.partials.media-link', ['media' => $voucher, 'caption' => __('Bank voucher') . ' · ' . $application->application_number])
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    @if ($tab !== 'review')
                                        <td class="small" style="min-width: 160px;">
                                            @if ($decision)
                                                <div>{{ $decision->created_at->setTimezone($tz)->format('Y-m-d H:i') }}</div>
                                                <div class="text-muted">{{ $decision->changedBy?->username ?: $decision->changedBy?->email }}</div>
                                                @if ($decision->remarks) <div>{{ $decision->remarks }}</div> @endif
                                            @endif
                                        </td>
                                    @endif
                                    <td>@include('admin.pages.applications.partials.status')</td>
                                    <td class="text-end text-nowrap">
                                        <a href="{{ route('account.applications.show', $application) }}" class="btn btn-sm btn-primary">
                                            <i class="bi bi-eye"></i> {{ $tab === 'review' ? __('Review') : __('View') }}
                                        </a>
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

    @include('admin.pages.applications.partials.image-viewer')
@endsection

@push('styles')
    <style>
        .account-tabs .nav-link { padding: .35rem .8rem; border: 1px solid #e3e8f4; }
        .account-tabs .nav-link.active { background-color: #003893; border-color: #003893; }
        .applicant-thumb { height: 44px; width: 60px; object-fit: cover; }
    </style>
@endpush
