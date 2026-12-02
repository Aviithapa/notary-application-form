@extends('admin.layout.app')

{{-- User management: search and filter accounts, see how far applicants are, open their details. --}}
@php
    use App\Enums\RoleEnum;

    $formFilters = [
        'complete' => __('Form complete'),
        'incomplete' => __('Form started'),
        'not_started' => __('Form not started'),
    ];
    $steps = [
        'personal' => [__('Personal details'), 'bi-person-vcard'],
        'qualifications' => [__('Qualifications'), 'bi-mortarboard'],
        'trainings' => [__('Trainings'), 'bi-award'],
    ];
@endphp

@section('content')
    @include('admin.component.breadcrumb', ['title' => __('User Management')])

    <div class="card">
        <div class="card-body">
            <form action="{{ route('user.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-lg-5">
                    <label class="form-label small text-muted mb-1" for="search">{{ __('Search') }}</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                        <input type="search" class="form-control" id="search" name="search" value="{{ $search }}"
                            placeholder="{{ __('Name, email, citizenship number or phone') }}">
                    </div>
                </div>
                <div class="col-sm-6 col-lg-2">
                    <label class="form-label small text-muted mb-1" for="role">{{ __('Role') }}</label>
                    <select class="form-select" id="role" name="role">
                        <option value="">{{ __('All roles') }}</option>
                        @foreach ($roles as $item)
                            <option value="{{ $item->name }}" @selected($role === $item->name)>
                                {{ __(ucwords(str_replace('_', ' ', $item->name))) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label small text-muted mb-1" for="form">{{ __('Application form') }}</label>
                    <select class="form-select" id="form" name="form">
                        <option value="">{{ __('Any') }}</option>
                        @foreach ($formFilters as $key => $label)
                            <option value="{{ $key }}" @selected($form === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1"
                        style="background-color: #003893; border-color: #003893;">{{ __('Filter') }}</button>
                    @if ($search || $role || $form)
                        <a href="{{ route('user.index') }}" class="btn btn-light" title="{{ __('Clear') }}"><i
                                class="bi bi-x-lg"></i></a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-3">
                <h5 class="m-0">{{ trans_choice(':count user|:count users', $users->total()) }}</h5>
                <a href="{{ route('user.create') }}" class="btn btn-sm btn-success"><i class="bi bi-plus-lg"></i>
                    {{ __('Create New User') }}</a>
            </div>

            @if ($users->isEmpty())
                <div class="text-center text-muted py-5">{{ __('No users match these filters.') }}</div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>{{ __('User') }}</th>
                                <th>{{ __('Role') }}</th>
                                <th>{{ __('Application form') }}</th>
                                <th>{{ __('Applications') }}</th>
                                <th>{{ __('Joined') }}</th>
                                <th class="text-end">{{ __('Actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($users as $item)
                                @php
                                    $profile = $item->applicantProfile;
                                    $photo = $profile?->getFirstMedia(\App\Models\ApplicantProfile::PHOTO);
                                    $roleName = $item->mainRole()?->name;
                                    $isApplicant = $roleName === RoleEnum::APPLICANT;
                                    $done = [
                                        'personal' => (bool) $profile,
                                        'qualifications' => $item->qualifications_count > 0,
                                        'trainings' => $item->trainings_count > 0,
                                    ];
                                    $application = $item->latestExamApplication;
                                @endphp
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            @if ($photo)
                                                <img src="{{ route('lookup.media', $photo) }}" alt=""
                                                    class="user-avatar" loading="lazy">
                                            @else
                                                <span
                                                    class="user-avatar user-avatar--initial">{{ strtoupper(substr($profile?->name ?: $item->email, 0, 1)) }}</span>
                                            @endif
                                            <div class="min-w-0">
                                                <div class="fw-semibold">
                                                    {{ $profile?->localized('name') ?: ($item->username ?: '—') }}</div>
                                                <div class="text-muted small text-break">{{ $item->email }}</div>
                                                <div class="text-muted small text-break">{{ $item?->reference }}</div>

                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        @if ($roleName)
                                            <span
                                                class="badge {{ $isApplicant ? 'bg-primary-subtle text-primary' : 'bg-dark-subtle text-dark' }}">{{ __(ucwords(str_replace('_', ' ', $roleName))) }}</span>
                                        @else
                                            <span class="text-muted small">{{ __('No role') }}</span>
                                        @endif
                                        <div
                                            class="small mt-1 {{ $item->status === 'active' ? 'text-success' : 'text-muted' }}">
                                            <i class="bi bi-circle-fill"
                                                style="font-size: .5rem; vertical-align: middle;"></i>
                                            {{ $item->status === 'active' ? __('Active') : __('Inactive') }}
                                        </div>
                                    </td>
                                    <td>
                                        @if ($isApplicant)
                                            <div class="d-flex gap-1" aria-label="{{ __('Application form') }}">
                                                @foreach ($steps as $key => [$label, $icon])
                                                    <span class="form-step {{ $done[$key] ? 'is-done' : '' }}"
                                                        title="{{ $label }}: {{ $done[$key] ? __('Saved') : __('Not started') }}">
                                                        <i class="bi {{ $icon }}"></i>
                                                    </span>
                                                @endforeach
                                            </div>
                                            <div class="small text-muted mt-1">{{ count(array_filter($done)) }}/3</div>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($item->exam_applications_count)
                                            <span class="fw-semibold">{{ $item->exam_applications_count }}</span>
                                            <div class="mt-1">@include('admin.pages.applications.partials.status', [
                                                'application' => $application,
                                            ])</div>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td class="small text-nowrap">
                                        {{ $item->created_at?->setTimezone(config('app.business_timezone'))->format('Y-m-d') }}
                                        <div class="text-muted">{{ $item->created_at?->diffForHumans() }}</div>
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <a href="{{ route('user.show', $item) }}" class="btn btn-sm btn-primary"><i
                                                class="bi bi-eye"></i> {{ __('View') }}</a>
                                        <a href="{{ route('user.edit', $item) }}" class="btn btn-sm btn-light"
                                            title="{{ __('Edit') }}"><i class="bi bi-pencil"></i></a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="p-3">{{ $users->links('pagination::bootstrap-5') }}</div>
            @endif
        </div>
    </div>
@endsection

@push('styles')
    <style>
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            flex: none;
        }

        .user-avatar--initial {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #003893;
            color: #fff;
            font-weight: 600;
        }

        .min-w-0 {
            min-width: 0;
        }

        .form-step {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 28px;
            height: 28px;
            border-radius: 8px;
            background: #f1f3f8;
            color: #b3bccd;
        }

        .form-step.is-done {
            background: rgba(71, 173, 119, .15);
            color: #2f8f5b;
        }
    </style>
@endpush
