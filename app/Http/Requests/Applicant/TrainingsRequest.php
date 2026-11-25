<?php

namespace App\Http\Requests\Applicant;

use App\Http\Requests\Applicant\Concerns\ValidatesApplicantInput;
use App\Models\ApplicantTraining;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The Nepal Bar Council / Nepal Notary Council row (key 'council') is required, with its
 * certificate and both sides of the updated Bar Council ID card. Other trainings (numeric keys)
 * are optional.
 */
class TrainingsRequest extends FormRequest
{
    use ValidatesApplicantInput;

    public function authorize(): bool
    {
        return true;
    }

    /** The council row always carries its fixed name, whatever was submitted. */
    protected function prepareForValidation(): void
    {
        $rows = $this->input('trainings');
        if (is_array($rows) && isset($rows[ApplicantTraining::COUNCIL_SLOT]) && is_array($rows[ApplicantTraining::COUNCIL_SLOT])) {
            $rows[ApplicantTraining::COUNCIL_SLOT]['training_name'] = ApplicantTraining::COUNCIL_NAME;
            unset($rows[ApplicantTraining::COUNCIL_SLOT]['remove_certificate']);
            $this->merge(['trainings' => $rows]);
        }
    }

    public function rules(): array
    {
        $text = ['nullable', 'string', 'max:255'];
        $council = 'trainings.' . ApplicantTraining::COUNCIL_SLOT;
        $saved = $this->savedCouncil();

        $rules = [
            'action' => ['nullable', 'in:save,apply'],
            'trainings' => ['required', 'array', 'max:20'],
            'trainings.*.id' => ['nullable', 'integer'],
            'trainings.*.training_name' => $text,
            'trainings.*.certificate_number' => $text,
            'trainings.*.organization' => $text,
            'trainings.*.issue_date_ad' => ['nullable', 'date_format:Y-m-d'],
            'trainings.*.issue_date_bs' => ['nullable', 'string', 'max:10'],
            'trainings.*.certificate' => $this->documentRules(),
            'trainings.*.remove_certificate' => ['nullable', 'boolean'],

            $council => ['required', 'array'],
            "$council.organization" => ['required', Rule::in(ApplicantTraining::COUNCILS)],
            "$council.certificate_number" => ['required', 'string', 'max:255'],
        ];

        // Certificate and ID card sides: required until one has been saved
        foreach (array_keys(ApplicantTraining::COUNCIL_DOCUMENTS) as $collection) {
            $rules["$council.$collection"] = $this->documentRules(! $saved?->getFirstMedia($collection));
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'trainings.*.*.required' => __('This field is required.'),
            'trainings.*.required' => __('This field is required.'),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            foreach (array_keys((array) $this->input('trainings', [])) as $i) {
                $this->validateDatePair($validator, "trainings.$i.issue_date_ad", "trainings.$i.issue_date_bs");
            }
        }];
    }

    /** The saved council record the form refers to (only one of the user's own). */
    private function savedCouncil(): ?ApplicantTraining
    {
        $id = $this->input('trainings.' . ApplicantTraining::COUNCIL_SLOT . '.id');

        return $id ? $this->user()?->trainings()->with('media')->find((int) $id) : null;
    }
}
