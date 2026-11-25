<?php

namespace App\Http\Controllers\Applicant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Applicant\PersonalDetailsRequest;
use App\Http\Requests\Applicant\QualificationsRequest;
use App\Http\Requests\Applicant\TrainingsRequest;
use App\Models\ApplicantProfile;
use App\Models\ApplicantQualification;
use App\Models\ApplicantTraining;
use App\Models\District;
use App\Models\Municipality;
use App\Models\User;
use App\Models\Ward;
use App\Support\NepaliDate;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Three-step applicant form: personal details -> qualifications -> trainings.
 * Each step saves on its own, so the applicant can stop and come back later.
 */
class ApplicationController extends Controller
{
    public function personal()
    {
        $user = $this->user();
        $profile = $user->applicantProfile ?? new ApplicantProfile(['email' => $user->email]);

        $districtId = old('district_id', $profile->district_id);
        $municipalityId = old('municipality_id', $profile->municipality_id);
        $corrDistrictId = old('correspondence_district_id', $profile->correspondence_district_id);
        $corrMunicipalityId = old('correspondence_municipality_id', $profile->correspondence_municipality_id);

        return view('admin.pages.applicant.personal', [
            'step' => 'personal',
            'progress' => $user->applicationProgress(),
            'locked' => $user->profileLocked(),
            'profile' => $profile,
            'genders' => PersonalDetailsRequest::GENDERS,
            'districts' => District::orderBy('name_en')->get(['id', 'name_en', 'name_np']),
            // Pre-filled so the selects render the saved choice without waiting for JavaScript
            'municipalities' => $this->municipalitiesOf($districtId),
            'wards' => $this->wardsOf($municipalityId),
            'corrMunicipalities' => $this->municipalitiesOf($corrDistrictId),
            'corrWards' => $this->wardsOf($corrMunicipalityId),
        ]);
    }

    public function savePersonal(PersonalDetailsRequest $request)
    {
        $profile = ApplicantProfile::updateOrCreate(
            ['user_id' => $this->user()->id],
            $request->profileData(),
        );

        foreach ([ApplicantProfile::PHOTO, ApplicantProfile::CITIZENSHIP_FRONT, ApplicantProfile::CITIZENSHIP_BACK] as $collection) {
            if ($request->hasFile($collection)) {
                // Single-file collections, so a new upload replaces the old one
                $profile->addMediaFromRequest($collection)->toMediaCollection($collection);
            }
        }

        return redirect()->route('applicant.qualifications')
            ->with('success', __('Personal details saved.'));
    }

    public function qualifications()
    {
        $user = $this->user();
        if ($redirect = $this->personalDetailsFirst($user)) {
            return $redirect;
        }
        $saved = $user->qualifications()->with('media')->get();

        return view('admin.pages.applicant.qualifications', [
            'step' => 'qualifications',
            'progress' => $user->applicationProgress(),
            'locked' => $user->profileLocked(),
            'rows' => $this->qualificationRows($saved),
            'saved' => $saved->keyBy('id'),
        ]);
    }

    public function saveQualifications(QualificationsRequest $request)
    {
        $user = $this->user();
        if ($redirect = $this->personalDetailsFirst($user)) {
            return $redirect;
        }
        $fields = ['university_name', 'passed_year', 'level', 'division', 'percentage'];

        $this->syncRows($user->qualifications(), $request, 'qualifications', $fields,
            function (ApplicantQualification $qualification, array $row, int|string $index) use ($request) {
                // Transcript and character certificate: single files, a new upload replaces the old one
                foreach (array_keys(ApplicantQualification::REQUIRED_DOCUMENTS) as $collection) {
                    if ($request->hasFile("qualifications.$index.$collection")) {
                        $qualification->addMediaFromRequest("qualifications.$index.$collection")->toMediaCollection($collection);
                    }
                }

                $qualification->media()
                    ->where('collection_name', ApplicantQualification::DOCUMENTS)
                    ->whereIn('id', $row['remove_documents'] ?? [])
                    ->get()
                    ->each->delete();

                foreach ($request->file("qualifications.$index.documents", []) as $file) {
                    $qualification->addMedia($file)->toMediaCollection(ApplicantQualification::DOCUMENTS);
                }
            },
            fn (int|string $index) => $request->hasFile("qualifications.$index"),
            // A required row's level is always filled in, so it alone doesn't make a row worth saving
            blankIgnoring: ['level'],
        );

        // "Save" keeps the applicant on this page to carry on later
        if ($request->isDraft()) {
            return redirect()->route('applicant.qualifications')
                ->with('success', __('Qualifications saved. You can continue later.'));
        }

        return redirect()->route('applicant.trainings')
            ->with('success', __('Qualifications saved.'));
    }

    public function trainings()
    {
        $user = $this->user();
        if ($redirect = $this->personalDetailsFirst($user) ?? $this->qualificationsFirst($user)) {
            return $redirect;
        }
        $saved = $user->trainings()->with('media')->get();

        return view('admin.pages.applicant.trainings', [
            'step' => 'trainings',
            'progress' => $user->applicationProgress(),
            'locked' => $user->profileLocked(),
            'rows' => $this->trainingRows($saved),
            'saved' => $saved->keyBy('id'),
        ]);
    }

    public function saveTrainings(TrainingsRequest $request)
    {
        $user = $this->user();
        if ($redirect = $this->personalDetailsFirst($user) ?? $this->qualificationsFirst($user)) {
            return $redirect;
        }
        $fields = ['training_name', 'certificate_number', 'organization', 'issue_date_ad', 'issue_date_bs'];

        $this->syncRows($user->trainings(), $request, 'trainings', $fields,
            function (ApplicantTraining $training, array $row, int|string $index) use ($request) {
                // Certificate and (for the council entry) the ID card sides; a new upload replaces the old one
                foreach (array_keys(ApplicantTraining::COUNCIL_DOCUMENTS) as $collection) {
                    if ($request->hasFile("trainings.$index.$collection")) {
                        $training->addMediaFromRequest("trainings.$index.$collection")->toMediaCollection($collection);
                    }
                }
                if (! $request->hasFile("trainings.$index.certificate") && ! empty($row['remove_certificate'])) {
                    $training->clearMediaCollection(ApplicantTraining::CERTIFICATE);
                }
            },
            fn (int|string $index) => $request->hasFile("trainings.$index"),
            function (array $data) {
                [$data['issue_date_ad'], $data['issue_date_bs']] =
                    NepaliDate::reconcile($data['issue_date_ad'] ?? null, $data['issue_date_bs'] ?? null);

                return $data;
            },
        );

        // "Save and apply for exam" goes straight to the exams open for applications
        if ($request->input('action') === 'apply') {
            return redirect()->route('applicant.exams')
                ->with('success', __('Your application details have been saved. Choose an exam to apply for.'));
        }

        return redirect()->route('dashboard')
            ->with('success', __('Your application details have been saved.'));
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }

    /**
     * The later steps open only once the required personal details are complete.
     * Locked profiles can still be viewed (read-only), whatever their state.
     */
    private function personalDetailsFirst(User $user): ?RedirectResponse
    {
        if ($user->applicationProgress()['personal'] || $user->profileLocked()) {
            return null;
        }

        return redirect()->route('applicant.personal')
            ->with('error', __('Complete the required personal details (marked *) before moving to the next step.'));
    }

    /** Trainings open once SLC, +2 and Bachelor (with their documents) are saved. */
    private function qualificationsFirst(User $user): ?RedirectResponse
    {
        if ($user->applicationProgress()['qualifications'] || $user->profileLocked()) {
            return null;
        }

        return redirect()->route('applicant.qualifications')
            ->with('error', __('Add your SLC / SEE, +2 and Bachelor qualifications with their transcript and character certificate first.'));
    }

    /**
     * Training rows: the submitted input after a failed validation; otherwise the council entry
     * (from its saved record if there is one) followed by the other saved trainings.
     */
    private function trainingRows(Collection $saved): array
    {
        if (is_array(old('trainings'))) {
            return old('trainings');
        }

        $fields = ['training_name', 'certificate_number', 'organization', 'issue_date_ad', 'issue_date_bs'];
        $council = $saved->first(fn (ApplicantTraining $t) => $t->isCouncil());

        $rows = [ApplicantTraining::COUNCIL_SLOT => $council
            ? ['id' => $council->id] + $council->only($fields)
            : ['id' => null, 'training_name' => ApplicantTraining::COUNCIL_NAME]];

        foreach ($saved->reject(fn ($t) => $t->is($council))->values() as $i => $training) {
            $rows[$i] = ['id' => $training->id] + $training->only($fields);
        }

        return $rows;
    }

    /**
     * Qualification rows: the submitted input after a failed validation; otherwise the
     * SLC, +2 and Bachelor slots (filled from saved records where there is one) followed
     * by any other saved qualifications.
     */
    private function qualificationRows(Collection $saved): array
    {
        if (is_array(old('qualifications'))) {
            return old('qualifications');
        }

        $fields = ['university_name', 'passed_year', 'level', 'division', 'percentage'];
        $remaining = $saved->keyBy('id');
        $rows = [];

        foreach (ApplicantQualification::REQUIRED_LEVELS as $slot => $level) {
            $match = $remaining->first(fn (ApplicantQualification $q) => $q->isLevel($level));
            $rows[$slot] = $match
                ? ['id' => $match->id] + $match->only($fields)
                : ['id' => null, 'level' => $level];
            if ($match) {
                $remaining->forget($match->id);
            }
        }

        foreach ($remaining->values() as $i => $qualification) {
            $rows[$i] = ['id' => $qualification->id] + $qualification->only($fields);
        }

        return $rows;
    }

    private function municipalitiesOf($districtId): Collection
    {
        return $districtId
            ? Municipality::where('district_id', $districtId)->orderBy('name_en')->get(['id', 'name_en', 'name_np'])
            : collect();
    }

    private function wardsOf($municipalityId): Collection
    {
        return $municipalityId
            ? Ward::where('municipality_id', $municipalityId)->orderBy('ward_number')->get(['id', 'ward_number'])
            : collect();
    }

    /**
     * Saves the submitted rows of a repeatable section: updates rows that carry one of the
     * user's ids, creates new ones, and deletes saved rows that were removed from the form.
     * Blank new rows (no text, no file) are skipped.
     */
    private function syncRows(
        HasMany $relation,
        FormRequest $request,
        string $key,
        array $fields,
        callable $afterSave,
        callable $hasUpload,
        ?callable $prepare = null,
        array $blankIgnoring = [],
    ): void {
        $existing = $relation->get()->keyBy('id');
        $kept = [];

        foreach ((array) $request->validated($key, []) as $index => $row) {
            $data = Arr::only($row, $fields);
            if ($prepare) {
                $data = $prepare($data);
            }

            $model = isset($row['id']) ? $existing->get((int) $row['id']) : null;

            if (! $model) {
                if (! array_filter(Arr::except($data, $blankIgnoring), 'filled') && ! $hasUpload($index)) {
                    continue;
                }
                $model = $relation->make();
            }

            $model->fill($data)->save();
            $afterSave($model, $row, $index);
            $kept[] = $model->id;
        }

        // Deleting the model also deletes its uploaded files
        $existing->except($kept)->each->delete();
    }
}
