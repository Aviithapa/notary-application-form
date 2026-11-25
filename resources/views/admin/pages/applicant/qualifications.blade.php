@extends('admin.layout.app')

@section('content')
    @include('admin.pages.applicant.partials.steps')

    <form action="{{ route('applicant.qualifications.save') }}" method="POST" enctype="multipart/form-data" novalidate>
        @csrf
        {{-- Read-only once an application has been approved; the server refuses saves too --}}
        <fieldset @disabled($locked) class="applicant-fieldset">

        <div class="card">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 applicant-section-title">
                    <h5 class="m-0"><i class="bi bi-mortarboard me-1"></i> {{ __('Academic qualifications') }}</h5>
                </div>
                <p class="text-muted small">
                    <span class="text-danger fw-semibold">*</span>
                    {{ __('SLC / SEE, +2 and Bachelor are required. Every qualification needs its transcript and character certificate.') }}
                </p>

                {{-- SLC, +2 and Bachelor: always shown, cannot be removed --}}
                <div class="d-flex flex-column gap-3">
                    @foreach ($rows as $i => $row)
                        @continue(! array_key_exists($i, \App\Models\ApplicantQualification::REQUIRED_LEVELS))
                        @include('admin.pages.applicant.partials.qualification-row', [
                            'i' => $i,
                            'row' => $row,
                            'model' => isset($row['id']) ? $saved->get((int) $row['id']) : null,
                        ])
                    @endforeach
                </div>

                {{-- Master, LLB, LLM and so on --}}
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-4 mb-2">
                    <h6 class="m-0">{{ __('Other qualifications') }}</h6>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-add-row="qualification-template" data-rows="qualification-rows">
                        <i class="bi bi-plus-lg"></i> {{ __('Add qualification') }}
                    </button>
                </div>
                <p class="text-muted small mb-2">{{ __('Add any higher qualification, such as LLB, Master or LLM.') }}</p>

                <div class="d-flex flex-column gap-3 applicant-rows" id="qualification-rows">
                    @foreach ($rows as $i => $row)
                        @continue(array_key_exists($i, \App\Models\ApplicantQualification::REQUIRED_LEVELS))
                        @include('admin.pages.applicant.partials.qualification-row', [
                            'i' => $i,
                            'row' => $row,
                            'model' => isset($row['id']) ? $saved->get((int) $row['id']) : null,
                        ])
                    @endforeach
                </div>
            </div>
        </div>

        <datalist id="qualification-levels">
            @foreach (['Bachelor of Laws (LLB)', 'Master', 'Master of Laws (LLM)', 'M.Phil', 'PhD'] as $level)
                <option value="{{ __($level) }}"></option>
            @endforeach
        </datalist>

        <template id="qualification-template">
            @include('admin.pages.applicant.partials.qualification-row', ['i' => '__INDEX__', 'row' => [], 'model' => null])
        </template>

        </fieldset>

        <div class="applicant-actions d-flex justify-content-between gap-2">
            <a href="{{ route('applicant.personal') }}" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i> {{ __('Back') }}</a>
            @if ($locked)
                <a href="{{ route('applicant.trainings') }}" class="btn btn-primary" style="background-color: #003893; border-color: #003893;">
                    {{ __('Next') }} <i class="bi bi-arrow-right ms-1"></i>
                </a>
            @else
                <div class="d-flex flex-wrap justify-content-end gap-2">
                    {{-- Saves what is entered so far and stays here; required fields can be finished later --}}
                    <button type="submit" name="action" value="save" class="btn btn-outline-primary" title="{{ __('Save what you have entered and stay on this page') }}">
                        <i class="bi bi-floppy me-1"></i> {{ __('Save') }}
                    </button>
                    <button type="submit" name="action" value="continue" class="btn btn-primary" style="background-color: #003893; border-color: #003893;">
                        {{ __('Save and continue') }} <i class="bi bi-arrow-right ms-1"></i>
                    </button>
                </div>
            @endif
        </div>
    </form>
@endsection

@include('admin.pages.applicant.partials.scripts')
