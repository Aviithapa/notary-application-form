@extends('admin.layout.app')

@section('content')
    @include('admin.pages.applicant.partials.steps')

    <form action="{{ route('applicant.trainings.save') }}" method="POST" enctype="multipart/form-data" novalidate>
        @csrf
        {{-- Read-only once an application has been approved; the server refuses saves too --}}
        <fieldset @disabled($locked) class="applicant-fieldset">

        <div class="card">
            <div class="card-body">
                <h5 class="applicant-section-title"><i class="bi bi-award me-1"></i> {{ __('Trainings') }}</h5>
                <p class="text-muted small">
                    <span class="text-danger fw-semibold">*</span>
                    {{ __('The Nepal Bar Council / Nepal Notary Council certificate and both sides of the updated Bar Council ID card are required. Other trainings are optional.') }}
                </p>

                {{-- Nepal Bar Council / Nepal Notary Council: always shown, cannot be removed --}}
                @include('admin.pages.applicant.partials.training-row', [
                    'i' => \App\Models\ApplicantTraining::COUNCIL_SLOT,
                    'row' => $rows[\App\Models\ApplicantTraining::COUNCIL_SLOT] ?? [],
                    'model' => isset($rows[\App\Models\ApplicantTraining::COUNCIL_SLOT]['id']) ? $saved->get((int) $rows[\App\Models\ApplicantTraining::COUNCIL_SLOT]['id']) : null,
                ])

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-4 mb-2">
                    <h6 class="m-0">{{ __('Other trainings') }}</h6>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-add-row="training-template" data-rows="training-rows">
                        <i class="bi bi-plus-lg"></i> {{ __('Add training') }}
                    </button>
                </div>
                <p class="text-muted small mb-2">{{ __('Add any other trainings you have completed (optional).') }}</p>

                <div class="d-flex flex-column gap-3 applicant-rows" id="training-rows">
                    @foreach ($rows as $i => $row)
                        @continue($i === \App\Models\ApplicantTraining::COUNCIL_SLOT)
                        @include('admin.pages.applicant.partials.training-row', [
                            'i' => $i,
                            'row' => $row,
                            'model' => isset($row['id']) ? $saved->get((int) $row['id']) : null,
                        ])
                    @endforeach
                </div>
            </div>
        </div>

        <template id="training-template">
            @include('admin.pages.applicant.partials.training-row', ['i' => '__INDEX__', 'row' => [], 'model' => null])
        </template>

        </fieldset>

        <div class="applicant-actions d-flex justify-content-between gap-2">
            <a href="{{ route('applicant.qualifications') }}" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i> {{ __('Back') }}</a>
            @if ($locked)
                <a href="{{ route('applicant.applications') }}" class="btn btn-primary" style="background-color: #003893; border-color: #003893;">
                    {{ __('My applications') }} <i class="bi bi-arrow-right ms-1"></i>
                </a>
            @else
                <div class="d-flex flex-wrap justify-content-end gap-2">
                    <button type="submit" name="action" value="save" class="btn btn-outline-success">
                        <i class="bi bi-check2-circle me-1"></i> {{ __('Save application') }}
                    </button>
                    {{-- Saves, then opens the list of exams that are taking applications --}}
                    <button type="submit" name="action" value="apply" class="btn btn-primary" style="background-color: #003893; border-color: #003893;">
                        {{ __('Save and apply for exam') }} <i class="bi bi-arrow-right ms-1"></i>
                    </button>
                </div>
            @endif
        </div>
    </form>
@endsection

@include('admin.pages.applicant.partials.scripts')
