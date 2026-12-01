<?php

namespace Tests\Concerns;

use App\Models\ApplicantProfile;
use App\Models\ApplicantQualification;
use App\Models\ApplicantTraining;
use App\Models\User;
use App\Models\Ward;
use Illuminate\Http\UploadedFile;

/** Builds applicant profiles and qualifications with everything required. Needs a faked media disk. */
trait CreatesApplicantProfile
{
    /** Required personal-detail fields, as the personal details form submits them. */
    protected function requiredPersonalDetails(array $overrides = []): array
    {
        $ward = Ward::with('municipality')->firstOrFail();

        return array_merge([
            'name' => 'Ram Bahadur',
            'name_np' => 'राम बहादुर',
            'gender' => 'male',
            'occupation' => 'Advocate',
            'dob_ad' => '1990-05-15',
            'dob_bs' => '2047-02-01',
            'district_id' => $ward->municipality->district_id,
            'municipality_id' => $ward->municipality_id,
            'ward_id' => $ward->id,
            'citizenship_number' => '12-01-70-01234',
            'citizenship_issue_district_id' => $ward->municipality->district_id,
            'mother_name' => 'Sita Devi',
            'mother_name_np' => 'सीता देवी',
            'father_name' => 'Hari Bahadur',
            'father_name_np' => 'हरि बहादुर',
            'grandfather_name' => 'Krishna Bahadur',
            'grandfather_name_np' => 'कृष्ण बहादुर',
            'phone' => '9800000000',
        ], $overrides);
    }

    protected function completeProfile(User $user, array $attributes = []): ApplicantProfile
    {
        $profile = $user->applicantProfile()->create($this->requiredPersonalDetails($attributes));

        foreach (ApplicantProfile::REQUIRED_MEDIA as $collection) {
            $profile->addMedia(UploadedFile::fake()->image("$collection.jpg"))->toMediaCollection($collection);
        }

        return $profile;
    }

    /** SLC, +2 and Bachelor (plus any $extraLevels), each with a transcript and character certificate. */
    protected function completeQualifications(User $user, array $extraLevels = []): void
    {
        foreach ([...array_values(ApplicantQualification::REQUIRED_LEVELS), ...$extraLevels] as $i => $level) {
            $qualification = $user->qualifications()->create([
                'level' => $level, 'university_name' => 'Tribhuvan University',
                'passed_year' => (string) (2060 + $i * 2), 'division' => 'First', 'percentage' => '70',
            ]);
            foreach (array_keys(ApplicantQualification::REQUIRED_DOCUMENTS) as $collection) {
                $qualification->addMedia(UploadedFile::fake()->image("$collection.jpg"))->toMediaCollection($collection);
            }
        }
    }

    /** A complete qualifications submission for the slots: 'slc', 'plus_two', 'bachelor'. */
    protected function requiredQualificationRows(bool $withFiles = true): array
    {
        $rows = [];
        foreach (array_keys(ApplicantQualification::REQUIRED_LEVELS) as $i => $slot) {
            $rows[$slot] = ['university_name' => 'Board ' . $slot, 'passed_year' => (string) (2060 + $i * 2), 'division' => 'First', 'percentage' => '70'];
            if ($withFiles) {
                $rows[$slot]['transcript'] = UploadedFile::fake()->image('transcript.jpg');
                $rows[$slot]['character'] = UploadedFile::fake()->create('character.pdf', 50, 'application/pdf');
            }
        }

        return $rows;
    }

    /** The required Nepal Bar Council / Nepal Notary Council entry with its certificate and ID card. */
    protected function completeCouncilTraining(User $user): ApplicantTraining
    {
        $training = $user->trainings()->create([
            'training_name' => ApplicantTraining::COUNCIL_NAME, 'organization' => 'Nepal Bar Council', 'certificate_number' => 'NBC-1234',
        ]);
        foreach (array_keys(ApplicantTraining::COUNCIL_DOCUMENTS) as $collection) {
            $training->addMedia(UploadedFile::fake()->image("$collection.jpg"))->toMediaCollection($collection);
        }

        return $training;
    }

    /** A complete application form: personal details, SLC/+2/Bachelor and the council entry. */
    protected function completeApplicationForm(User $user, array $profile = [], array $extraLevels = []): void
    {
        $this->completeProfile($user, $profile);
        $this->completeQualifications($user, $extraLevels);
        $this->completeCouncilTraining($user);
    }
}
