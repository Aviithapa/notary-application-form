<?php

namespace App\Http\Requests\Applicant;

use App\Http\Requests\Applicant\Concerns\ValidatesApplicantInput;
use App\Models\ApplicantQualification;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;

/**
 * SLC, +2 and Bachelor rows (keys 'slc', 'plus_two', 'bachelor') are always required;
 * extra rows (numeric keys) are required in full once anything is entered in them.
 * Every qualification needs a transcript and a character certificate.
 * A draft save (the "Save" button) skips the required checks; see isDraft().
 */
class QualificationsRequest extends FormRequest
{
    use ValidatesApplicantInput;

    private ?Collection $saved = null;

    public function authorize(): bool
    {
        return true;
    }

    /** The required rows always carry their fixed level, whatever was submitted. */
    protected function prepareForValidation(): void
    {
        $rows = $this->input('qualifications');
        if (! is_array($rows)) {
            return;
        }

        foreach (ApplicantQualification::REQUIRED_LEVELS as $slot => $level) {
            if (isset($rows[$slot]) && is_array($rows[$slot])) {
                $rows[$slot]['level'] = $level;
            }
        }

        $this->merge(['qualifications' => $rows]);
    }

    /**
     * "Save" (action=save) stores whatever has been entered and stays on the page, so nothing is
     * required yet; formats and file sizes are still checked. "Save and continue" checks everything.
     */
    public function isDraft(): bool
    {
        return $this->input('action') === 'save';
    }

    public function rules(): array
    {
        $rules = [
            'action' => ['nullable', 'in:save,continue'],
            'qualifications' => [$this->isDraft() ? 'nullable' : 'required', 'array', 'max:20'],
        ];

        if (! $this->isDraft()) {
            foreach (array_keys(ApplicantQualification::REQUIRED_LEVELS) as $slot) {
                $rules["qualifications.$slot"] = ['required', 'array'];
            }
        }

        foreach ((array) $this->input('qualifications', []) as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            $required = ! $this->isDraft() && ($this->isRequiredSlot($index) || $this->isFilled($index, $row));
            $presence = $required ? 'required' : 'nullable';
            $saved = isset($row['id']) ? $this->saved()->get((int) $row['id']) : null;
            $key = "qualifications.$index";

            $rules += [
                "$key.id" => ['nullable', 'integer'],
                "$key.university_name" => [$presence, 'string', 'max:255'],
                "$key.level" => [$presence, 'string', 'max:255'],
                "$key.passed_year" => [$presence, 'string', 'max:10'],
                "$key.division" => [$presence, 'string', 'max:255'],
                "$key.percentage" => [$presence, 'string', 'max:20'],
                "$key.documents" => ['nullable', 'array', 'max:10'],
                "$key.documents.*" => $this->documentRules(),
                "$key.remove_documents" => ['nullable', 'array'],
                "$key.remove_documents.*" => ['integer'],
            ];

            // Transcript and character certificate: required until one has been saved
            foreach (array_keys(ApplicantQualification::REQUIRED_DOCUMENTS) as $collection) {
                $rules["$key.$collection"] = $this->documentRules($required && ! $saved?->getFirstMedia($collection));
            }
        }

        return $rules;
    }

    public function messages(): array
    {
        // Per-row fields are nested (qualifications.<row>.<field>), so '*.required' would not reach them
        return [
            'qualifications.*.*.required' => __('This field is required.'),
            'qualifications.*.required' => __('This qualification is required.'),
        ];
    }

    private function isRequiredSlot(int|string $index): bool
    {
        return array_key_exists($index, ApplicantQualification::REQUIRED_LEVELS);
    }

    /** An extra row counts as filled once any text or file is entered. */
    private function isFilled(int|string $index, array $row): bool
    {
        $text = array_filter(array_map(
            fn ($value) => is_string($value) ? trim($value) : null,
            array_intersect_key($row, array_flip(ApplicantQualification::REQUIRED_FIELDS)),
        ), 'filled');

        return $text !== [] || ! empty($row['id']) || $this->hasFile("qualifications.$index");
    }

    /** The user's saved qualifications with their files, keyed by id. */
    private function saved(): Collection
    {
        return $this->saved ??= $this->user()?->qualifications()->with('media')->get()->keyBy('id') ?? collect();
    }
}
