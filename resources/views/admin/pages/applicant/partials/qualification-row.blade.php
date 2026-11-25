{{--
    One qualification. Needs $i (row key: 'slc' / 'plus_two' / 'bachelor' for the required rows,
    a number for extra rows, '__INDEX__' in the template), $row (field values), $model (saved record or null).
    Required rows have a fixed level and cannot be removed.
--}}
@php
    use App\Models\ApplicantQualification;

    $name = fn (string $field) => "qualifications[$i][$field]";
    $key = fn (string $field) => "qualifications.$i.$field";
    $fixedLevel = ApplicantQualification::REQUIRED_LEVELS[$i] ?? null;
    $others = $model ? $model->getMedia(ApplicantQualification::DOCUMENTS) : collect();
@endphp

<div @class(['card border', 'applicant-row' => ! $fixedLevel, 'border-primary-subtle' => $fixedLevel]) data-row>
    <div class="card-header bg-light d-flex align-items-center justify-content-between py-2">
        @if ($fixedLevel)
            <h6 class="m-0">
                {{ __($fixedLevel) }}
                <span class="badge bg-danger-subtle text-danger ms-1">{{ __('Required') }}</span>
            </h6>
        @else
            <h6 class="m-0">{{ __('Other qualification') }} <span class="applicant-row-number"></span></h6>
            <button type="button" class="btn btn-sm btn-outline-danger" data-remove-row>
                <i class="bi bi-trash"></i> <span class="d-none d-sm-inline">{{ __('Remove') }}</span>
            </button>
        @endif
    </div>
    <div class="card-body">
        @if (! empty($row['id']))
            <input type="hidden" name="{{ $name('id') }}" value="{{ $row['id'] }}">
        @endif

        <div class="row g-3">
            @include('admin.pages.applicant.partials.input', ['name' => $name('university_name'), 'key' => $key('university_name'), 'id' => "q{$i}_university", 'label' => __('University / Board'), 'value' => $row['university_name'] ?? null, 'required' => true])

            @if ($fixedLevel)
                <input type="hidden" name="{{ $name('level') }}" value="{{ $fixedLevel }}">
                <div class="col-md-6">
                    <label class="form-label">{{ __('Level passed') }}</label>
                    <input type="text" class="form-control" value="{{ __($fixedLevel) }}" readonly tabindex="-1">
                </div>
            @else
                @include('admin.pages.applicant.partials.input', ['name' => $name('level'), 'key' => $key('level'), 'id' => "q{$i}_level", 'label' => __('Level passed'), 'value' => $row['level'] ?? null, 'list' => 'qualification-levels', 'required' => true])
            @endif

            @include('admin.pages.applicant.partials.input', ['name' => $name('passed_year'), 'key' => $key('passed_year'), 'id' => "q{$i}_year", 'label' => __('Passed year'), 'value' => $row['passed_year'] ?? null, 'col' => 'col-sm-4', 'placeholder' => __('e.g. 2075'), 'required' => true])

            <div class="col-sm-4">
                <label class="form-label is-required" for="q{{ $i }}_division">{{ __('Division / Grade') }}</label>
                <select class="form-select @error($key('division')) is-invalid @enderror" id="q{{ $i }}_division" name="{{ $name('division') }}" aria-required="true">
                    <option value="">{{ __('Select') }}</option>
                    @foreach (['Distinction', 'First', 'Second', 'Third', 'Pass', 'Grade (GPA)'] as $division)
                        <option value="{{ $division }}" @selected(($row['division'] ?? null) === $division)>{{ __($division) }}</option>
                    @endforeach
                </select>
                @error($key('division')) <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            @include('admin.pages.applicant.partials.input', ['name' => $name('percentage'), 'key' => $key('percentage'), 'id' => "q{$i}_percentage", 'label' => __('Percentage / GPA'), 'value' => $row['percentage'] ?? null, 'col' => 'col-sm-4', 'placeholder' => __('e.g. 72.5 or 3.6'), 'required' => true])

            {{-- Transcript and character certificate: always required --}}
            @foreach (ApplicantQualification::REQUIRED_DOCUMENTS as $collection => $label)
                @php $file = $model?->getFirstMedia($collection); @endphp
                <div class="col-md-6">
                    <label class="form-label is-required" for="q{{ $i }}_{{ $collection }}">{{ __($label) }}</label>
                    @if ($file)
                        <div class="mb-2">@include('admin.pages.applicant.partials.media-link', ['media' => $file])</div>
                    @endif
                    <input type="file" class="form-control @error($key($collection)) is-invalid @enderror" id="q{{ $i }}_{{ $collection }}"
                        name="{{ $name($collection) }}" accept="image/jpeg,image/png,image/webp,application/pdf" aria-required="true">
                    @error($key($collection)) <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <div class="form-text">
                        {{ __('JPG, PNG, WEBP or PDF, up to 2 MB.') }}
                        @if ($file) {{ __('Uploading a new file replaces the current one.') }} @endif
                    </div>
                </div>
            @endforeach

            <div class="col-12">
                <label class="form-label" for="q{{ $i }}_documents">{{ __('Other documents (optional)') }}</label>

                @if ($others->isNotEmpty())
                    <div class="d-flex flex-wrap gap-3 mb-2">
                        @foreach ($others as $document)
                            <div class="border rounded p-2 d-flex flex-column align-items-start gap-1">
                                @include('admin.pages.applicant.partials.media-link', ['media' => $document])
                                <label class="form-check-label small text-danger">
                                    <input type="checkbox" class="form-check-input me-1" name="{{ $name('remove_documents') }}[]" value="{{ $document->id }}">
                                    {{ __('Remove') }}
                                </label>
                            </div>
                        @endforeach
                    </div>
                @endif

                <input type="file" class="form-control @error($key('documents') . '.*') is-invalid @enderror" id="q{{ $i }}_documents"
                    name="{{ $name('documents') }}[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf">
                @foreach ($errors->get($key('documents') . '.*') as $messages)
                    <div class="invalid-feedback d-block">{{ $messages[0] }}</div>
                @endforeach
                <div class="form-text">{{ __('E.g. equivalence or provisional certificate. You can select several files, up to 2 MB each.') }}</div>
            </div>
        </div>
    </div>
</div>
