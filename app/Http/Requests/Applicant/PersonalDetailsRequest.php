<?php

namespace App\Http\Requests\Applicant;

use App\Http\Requests\Applicant\Concerns\ValidatesApplicantInput;
use App\Models\ApplicantProfile;
use App\Support\NepaliDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PersonalDetailsRequest extends FormRequest
{
    use ValidatesApplicantInput;

    public const GENDERS = ['male', 'female', 'other'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $text = ['nullable', 'string', 'max:255'];
        $required = ['required', 'string', 'max:255'];

        return [
            'name' => $required,
            'name_np' => $required,
            ...$this->addressRules(required: true),

            // One of the two is enough; the other is converted from it
            'dob_ad' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            'dob_bs' => ['required_without:dob_ad', 'nullable', 'string', 'max:10'],

            'citizenship_number' => $required,
            'citizenship_issue_district_id' => ['required', 'integer', Rule::exists('districts', 'id')],

            'occupation' => $required,
            'gender' => ['required', Rule::in(self::GENDERS)],
            'religion' => $text,
            'mother_tongue' => $text,
            'caste' => $text,
            'huliya' => ['nullable', 'string', 'max:1000'],

            'mother_name' => $required,
            'mother_name_np' => $required,
            'father_name' => $required,
            'father_name_np' => $required,
            'grandfather_name' => $required,
            'grandfather_name_np' => $required,

            ...$this->addressRules('correspondence_'),
            'fax' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],

            // Uploads are required only until one has been saved
            'photo' => [$this->hasSaved(ApplicantProfile::PHOTO) ? 'nullable' : 'required',
                'image', 'mimes:jpg,jpeg,png,webp', 'max:' . self::MAX_UPLOAD_KB],
            'citizenship_front' => $this->documentRules(! $this->hasSaved(ApplicantProfile::CITIZENSHIP_FRONT)),
            'citizenship_back' => $this->documentRules(! $this->hasSaved(ApplicantProfile::CITIZENSHIP_BACK)),
        ];
    }

    public function messages(): array
    {
        return [
            'dob_bs.required_without' => __('Enter the date of birth in B.S. or A.D.'),
            '*.required' => __('This field is required.'),
        ];
    }

    private ?ApplicantProfile $savedProfile = null;

    private function hasSaved(string $collection): bool
    {
        $this->savedProfile ??= $this->user()?->applicantProfile()->with('media')->first();

        return (bool) $this->savedProfile?->getFirstMedia($collection);
    }

    public function after(): array
    {
        return [fn (Validator $validator) => $this->validateDatePair($validator, 'dob_ad', 'dob_bs')];
    }

    /** Validated fields ready to save, with the missing side of the birth date filled in. */
    public function profileData(): array
    {
        $data = collect($this->validated())
            ->except(['photo', 'citizenship_front', 'citizenship_back'])
            ->all();

        [$data['dob_ad'], $data['dob_bs']] = NepaliDate::reconcile($data['dob_ad'] ?? null, $data['dob_bs'] ?? null);

        return $data;
    }
}
