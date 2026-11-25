<?php

namespace Tests\Concerns;

use App\Models\ApplicantProfile;
use App\Models\User;
use App\Models\Ward;
use Illuminate\Http\UploadedFile;

/** Builds applicant profiles with every required personal detail. Needs a faked media disk. */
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
}
