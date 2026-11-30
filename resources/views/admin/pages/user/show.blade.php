@extends('admin.layout.app')

{{--
    One user, for admins: account summary, exam applications, every payment voucher uploaded, and the
    application form (personal details, qualifications, trainings). Images open in the gallery viewer.
--}}
@php
    use App\Enums\RoleEnum;
    use App\Models\ApplicantProfile;
    use App\Models\ExamApplication;
    use App\Support\NepaliDate;

    $tz = config('app.business_timezone');
    $profile = $user->applicantProfile;
    $photo = $profile?->getFirstMedia(ApplicantProfile::PHOTO);
    $roleName = $user->mainRole()?->name;
    $isApplicant = $roleName === RoleEnum::APPLICANT;
    $applications = $user->examApplications;
    $vouchers = $applications->map(fn ($application) => [$application, $application->getFirstMedia(ExamApplication::VOUCHER)])
        ->filter(fn ($pair) => $pair[1] !== null);
    $totalPaid = $applications->where('status', '!=', ExamApplication::REJECTED)->sum(fn ($application) => (float) $application->paid_amount);
    $money = fn ($amount) => __('Rs.') . ' ' . number_format((float) $amount, 2);
    $date = fn ($carbon) => $carbon ? NepaliDate::adToBs($carbon->setTimezone($tz)->toDateString()) . ' ' . __('B.S.') . ' (' . $carbon->setTimezone($tz)->format('Y-m-d') . ')' : '—';
@endphp

@section('content')
    @include('admin.component.breadcrumb', ['title' => __('User details')])

    <div class="d-flex justify-content-between gap-2 mb-3">
        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('user.index') }}" class="btn btn-light">
            <i class="bi bi-arrow-left me-1"></i> {{ __('Back') }}
        </a>
        <a href="{{ route('user.edit', $user) }}" class="btn btn-outline-primary"><i class="bi bi-pencil me-1"></i> {{ __('Edit account') }}</a>
    </div>

    {{-- Account summary --}}
    <div class="card user-view-header">
        <div class="card-body">
            <div class="d-flex flex-column flex-sm-row gap-4 align-items-start">
                <div class="user-view-photo">
                    @if ($photo)
                        <a href="{{ route('lookup.media', $photo) }}" class="d-block w-100 h-100" data-gallery-item data-caption="{{ __('Photo') }}">
                            <img src="{{ route('lookup.media', $photo) }}" alt="{{ __('Photo') }}">
                        </a>
                    @else
                        <span>{{ strtoupper(substr($profile?->name ?: $user->email, 0, 1)) }}</span>
                    @endif
                </div>

                <div class="flex-grow-1 w-100" style="min-width: 0;">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <h4 class="m-0">{{ $profile?->name ?: ($user->username ?: $user->email) }}</h4>
                        @if ($roleName)
                            <span class="badge {{ $isApplicant ? 'bg-primary-subtle text-primary' : 'bg-dark-subtle text-dark' }}">{{ __(ucwords(str_replace('_', ' ', $roleName))) }}</span>
                        @endif
                        <span class="badge {{ $user->status === 'active' ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                            {{ $user->status === 'active' ? __('Active') : __('Inactive') }}
                        </span>
                        @if ($isApplicant && $user->profileLocked())
                            <span class="badge bg-info-subtle text-info" title="{{ __('The documents of an application have been verified, so these details can no longer be changed. Contact the council if something needs correcting.') }}">
                                <i class="bi bi-lock-fill"></i> {{ __('Details locked') }}
                            </span>
                        @endif
                    </div>
                    @if ($profile?->name_np) <div class="text-muted mb-1">{{ $profile->name_np }}</div> @endif
                    <div class="text-muted mb-3"><i class="bi bi-envelope me-1"></i>{{ $user->email }}
                        @if ($profile?->phone) · <i class="bi bi-telephone me-1"></i>{{ $profile->phone }} @endif
                    </div>

                    <div class="row g-3">
                        @include('admin.pages.applications.partials.field', ['label' => __('Joined'), 'value' => $date($user->created_at)])
                        @include('admin.pages.applications.partials.field', ['label' => __('Email verified'), 'value' => $user->email_verified_at ? $date($user->email_verified_at) : __('No')])
                        @include('admin.pages.applications.partials.field', ['label' => __('Citizenship number'), 'value' => $profile?->citizenship_number])
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if ($isApplicant)
        {{-- At a glance --}}
        <div class="row g-3 mb-3">
            @foreach ([
                [__('Application form'), count(array_filter($progress)) . '/3', 'bi-ui-checks', 'primary',
                    collect(['personal' => __('Personal details'), 'qualifications' => __('Qualifications'), 'trainings' => __('Trainings')])
                        ->map(fn ($label, $key) => ($progress[$key] ? '✓ ' : '✗ ') . $label)->implode(' · ')],
                [__('Applications'), $applications->count(), 'bi-inbox', 'info', $applications->first() ? __('Latest') . ': ' . $applications->first()->statusLabel() : null],
                [__('Amount paid'), $money($totalPaid), 'bi-cash-coin', 'success', __('excluding rejected')],
                [__('Vouchers uploaded'), $vouchers->count(), 'bi-receipt', 'warning', null],
            ] as [$label, $value, $icon, $tone, $note])
                <div class="col-sm-6 col-xl-3">
                    <div class="card h-100 mb-0">
                        <div class="card-body">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="text-muted small">{{ $label }}</span>
                                <span class="user-stat-icon bg-{{ $tone }}-subtle text-{{ $tone }}"><i class="bi {{ $icon }}"></i></span>
                            </div>
                            <div class="fs-4 fw-semibold lh-1">{{ $value }}</div>
                            @if ($note) <div class="text-muted small mt-1">{{ $note }}</div> @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Applications --}}
        <div class="card">
            <div class="card-body">
                <h5 class="application-view-title"><i class="bi bi-inbox me-1"></i> {{ __('Applications') }}</h5>
                @if ($applications->isEmpty())
                    <p class="text-muted mb-0">{{ __('This applicant has not applied for any exam yet.') }}</p>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>{{ __('Application no.') }}</th>
                                    <th>{{ __('Exam') }}</th>
                                    <th>{{ __('Applied on') }}</th>
                                    <th>{{ __('Fee') }} / {{ __('Paid') }}</th>
                                    <th>{{ __('Status') }}</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($applications as $application)
                                    <tr>
                                        <td class="fw-semibold text-nowrap">
                                            {{ $application->application_number }}
                                            @if ($application->roll_number) <div class="small text-muted fw-normal">{{ __('Roll no.') }} {{ $application->rollNumberLabel() }}</div> @endif
                                        </td>
                                        <td>
                                            {{ $application->exam->localized('title') }}
                                            <div class="small text-muted">{{ $application->exam->service->localized('name') }}</div>
                                        </td>
                                        <td class="small text-nowrap">{{ $date($application->created_at) }}</td>
                                        <td class="text-nowrap">
                                            {{ $application->fee_amount !== null ? $money($application->fee_amount) : __('Free') }}
                                            @if ($application->is_double_fee) <span class="badge bg-warning-subtle text-warning">{{ __('Double fee') }}</span> @endif
                                            @if ($application->paid_amount !== null)
                                                <div class="small {{ (float) $application->paid_amount < (float) $application->fee_amount ? 'text-danger' : 'text-muted' }}">{{ __('Paid') }}: {{ number_format((float) $application->paid_amount, 2) }}</div>
                                            @endif
                                        </td>
                                        <td>
                                            @include('admin.pages.applications.partials.status')
                                            @if ($application->status === ExamApplication::REJECTED && $application->remarks)
                                                <div class="small text-danger mt-1" style="max-width: 220px;">{{ $application->remarks }}</div>
                                            @endif
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <a href="{{ route('exams.applications.show', [$application->exam_id, $application]) }}" class="btn btn-sm btn-primary"><i class="bi bi-eye"></i> {{ __('View') }}</a>
                                            @if ($application->hasAdmitCard())
                                                <a href="{{ route('exams.applications.admit-card', [$application->exam_id, $application]) }}" class="btn btn-sm btn-light" target="_blank" title="{{ __('Admit card') }}"><i class="bi bi-person-badge"></i></a>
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

        {{-- Every payment voucher, newest first --}}
        <div class="card">
            <div class="card-body">
                <h5 class="application-view-title"><i class="bi bi-receipt me-1"></i> {{ __('Payment vouchers') }}</h5>
                @if ($vouchers->isEmpty())
                    <p class="text-muted mb-0">{{ __('No vouchers uploaded.') }}</p>
                @else
                    <div class="row g-3">
                        @foreach ($vouchers as [$application, $voucher])
                            @php
                                $isImage = str_starts_with((string) $voucher->mime_type, 'image/');
                                $caption = __('Bank voucher') . ' · ' . $application->application_number;
                                $short = $application->paid_amount !== null && $application->fee_amount !== null && (float) $application->paid_amount < (float) $application->fee_amount;
                            @endphp
                            <div class="col-sm-6 col-lg-4 col-xxl-3">
                                <div class="voucher-card h-100">
                                    <a href="{{ route('lookup.media', $voucher) }}" target="_blank" rel="noopener" class="voucher-image"
                                        @if ($isImage) data-gallery-item data-caption="{{ $caption }}" @endif>
                                        @if ($isImage)
                                            <img src="{{ route('lookup.media', $voucher) }}" alt="{{ $caption }}" loading="lazy">
                                        @else
                                            <span class="text-center small"><i class="bi bi-file-earmark-pdf text-danger fs-1 d-block"></i>{{ $voucher->file_name }}</span>
                                        @endif
                                    </a>
                                    <div class="p-2 small">
                                        <div class="d-flex justify-content-between gap-2">
                                            <strong>{{ $application->paid_amount !== null ? $money($application->paid_amount) : '—' }}</strong>
                                            @include('admin.pages.applications.partials.status')
                                        </div>
                                        <div class="text-muted">{{ $application->application_number }} · {{ $application->exam->localized('title') }}</div>
                                        <div class="text-muted">{{ __('Uploaded') }}: {{ $voucher->created_at?->setTimezone($tz)->format('Y-m-d H:i') }}</div>
                                        @if ($short)
                                            <div class="text-danger"><i class="bi bi-exclamation-triangle"></i> {{ __('Less than the fee of :fee', ['fee' => $money($application->fee_amount)]) }}</div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        {{-- Application form: personal details, qualifications, trainings --}}
        @include('admin.pages.applications.partials.profile', ['user' => $user])
    @else
        <div class="card">
            <div class="card-body text-muted">
                <i class="bi bi-info-circle me-1"></i> {{ __('This account is not an applicant, so it has no application form or applications.') }}
            </div>
        </div>
        @include('admin.pages.applications.partials.image-viewer')
    @endif
@endsection

@push('styles')
    <style>
        .user-view-header { border-top: 3px solid #003893; }
        .user-view-photo {
            width: 110px; height: 135px; flex: none; border-radius: 10px; overflow: hidden; background: #003893; color: #fff;
            display: flex; align-items: center; justify-content: center; font-size: 2.5rem; font-weight: 600;
        }
        .user-view-photo img { width: 100%; height: 100%; object-fit: cover; }
        .user-stat-icon { display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 9px; }
        .voucher-card { border: 1px solid #e3e8f4; border-radius: 10px; overflow: hidden; background: #fff; }
        .voucher-image { display: flex; align-items: center; justify-content: center; height: 170px; background: #f6f8fc; text-decoration: none; }
        .voucher-image img { max-width: 100%; max-height: 100%; object-fit: contain; }
    </style>
@endpush
