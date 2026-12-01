<?php

namespace Tests\Feature;

use App\Enums\RoleEnum;
use App\Models\ApplicantProfile;
use App\Models\ApplicantQualification;
use App\Models\ApplicantTraining;
use App\Models\Municipality;
use App\Models\Role;
use App\Models\User;
use App\Models\Ward;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesApplicantProfile;
use Tests\TestCase;

class ApplicantApplicationTest extends TestCase
{
    use CreatesApplicantProfile, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('media-library.disk_name'));
    }

    private function applicant(): User
    {
        $user = User::create([
            'email' => 'applicant' . uniqid() . '@example.com',
            'password' => bcrypt('secret123'),
            'status' => 'active',
        ]);
        $user->roles()->attach(Role::where('name', RoleEnum::APPLICANT)->value('id'));

        return $user;
    }

    /** A ward with its municipality and district, from the seeded location data. */
    private function location(): Ward
    {
        return Ward::with('municipality')->firstOrFail();
    }

    public function test_step_pages_render(): void
    {
        $user = $this->applicant();
        $this->actingAs($user);
        $this->get(route('dashboard'))->assertOk()->assertSee(__('Start application'));

        $this->completeProfile($user);
        $this->get(route('applicant.personal'))->assertOk()->assertSee(__('Date of birth'));
        $this->get(route('applicant.qualifications'))->assertOk()->assertSee(__('Add qualification'))
            ->assertSee('name="qualifications[slc][transcript]"', false)
            ->assertSee('name="qualifications[plus_two][character]"', false)
            ->assertSee('name="qualifications[bachelor][level]" value="Bachelor"', false);
        // Trainings open only once SLC, +2 and Bachelor are complete
        $this->get(route('applicant.trainings'))->assertRedirect(route('applicant.qualifications'));
        $this->completeQualifications($user);
        $this->get(route('applicant.trainings'))->assertOk()->assertSee(__('Add training'));
    }

    public function test_non_applicants_are_sent_to_the_dashboard(): void
    {
        $user = User::create(['email' => 'norole' . uniqid() . '@example.com', 'password' => bcrypt('x'), 'status' => 'active']);

        $this->actingAs($user)->get(route('applicant.personal'))->assertRedirect(route('dashboard'));
    }

    public function test_personal_details_save_with_bs_birth_date_and_files(): void
    {
        $user = $this->applicant();
        $ward = $this->location();

        $this->actingAs($user)->post(route('applicant.personal.save'), $this->requiredPersonalDetails([
            'dob_ad' => null,
            'dob_bs' => '२०४७-०२-०१',
            'tole' => 'Baneshwor',
            'photo' => UploadedFile::fake()->image('photo.jpg'),
            'citizenship_front' => UploadedFile::fake()->create('front.pdf', 100, 'application/pdf'),
            'citizenship_back' => UploadedFile::fake()->image('back.jpg'),
        ]))->assertSessionHasNoErrors()->assertRedirect(route('applicant.qualifications'));

        $profile = $user->applicantProfile()->firstOrFail();
        $this->assertSame('2047-02-01', $profile->dob_bs);
        $this->assertSame('1990-05-15', $profile->dob_ad);
        $this->assertSame($ward->id, $profile->ward_id);
        $this->assertNull($profile->religion);
        $this->assertNotNull($profile->getFirstMedia(ApplicantProfile::PHOTO));
        $this->assertNotNull($profile->getFirstMedia(ApplicantProfile::CITIZENSHIP_FRONT));
        $this->assertTrue($user->applicationProgress()['personal']);

        // Files already saved don't have to be chosen again
        $this->post(route('applicant.personal.save'), $this->requiredPersonalDetails(['occupation' => 'Lawyer']))
            ->assertSessionHasNoErrors()->assertRedirect(route('applicant.qualifications'));
        $this->assertSame('Lawyer', $profile->fresh()->occupation);
    }

    public function test_required_personal_details_block_the_next_steps(): void
    {
        $user = $this->applicant();
        $this->actingAs($user);

        // Required fields are marked with a red *
        $this->get(route('applicant.personal'))->assertOk()
            ->assertSee('form-label is-required', false)
            ->assertSee(__('Required. These must be filled in before you can continue to the next step.'));

        $this->from(route('applicant.personal'))->post(route('applicant.personal.save'), [])
            ->assertRedirect(route('applicant.personal'))
            ->assertSessionHasErrors([
                'name', 'name_np', 'gender', 'occupation', 'dob_bs', 'photo',
                'district_id', 'municipality_id', 'ward_id',
                'citizenship_number', 'citizenship_issue_district_id', 'citizenship_front', 'citizenship_back',
                'mother_name', 'mother_name_np', 'father_name', 'father_name_np', 'grandfather_name', 'grandfather_name_np', 'phone',
            ])
            ->assertSessionDoesntHaveErrors(['religion', 'tole', 'fax', 'correspondence_district_id']);
        $this->assertNull($user->applicantProfile()->first());

        // The later steps send the applicant back until personal details are complete
        $user->applicantProfile()->create(['name' => 'Only a name']);
        foreach (['applicant.qualifications', 'applicant.trainings'] as $route) {
            $this->get(route($route))->assertRedirect(route('applicant.personal'))->assertSessionHas('error');
        }
        $this->post(route('applicant.qualifications.save'), ['qualifications' => [['university_name' => 'TU']]])
            ->assertRedirect(route('applicant.personal'));
        $this->assertSame(0, $user->qualifications()->count());
    }

    public function test_personal_details_reject_mismatched_location_and_dates(): void
    {
        $ward = $this->location();
        $otherMunicipality = Municipality::where('district_id', '!=', $ward->municipality->district_id)->firstOrFail();

        $this->actingAs($this->applicant())->post(route('applicant.personal.save'), [
            'district_id' => $ward->municipality->district_id,
            'municipality_id' => $otherMunicipality->id,
            'dob_ad' => '1990-05-15',
            'dob_bs' => '2047-02-05',
        ])->assertSessionHasErrors(['municipality_id', 'dob_bs']);

        $this->post(route('applicant.personal.save'), ['dob_bs' => '2047-01-32'])
            ->assertSessionHasErrors('dob_bs');
    }

    public function test_slc_plus_two_and_bachelor_are_required_with_transcript_and_character(): void
    {
        $user = $this->applicant();
        $this->completeProfile($user);
        $this->actingAs($user)->from(route('applicant.qualifications'));

        // Nothing submitted: every field and both documents of the three required rows
        $empty = array_fill_keys(array_keys(ApplicantQualification::REQUIRED_LEVELS), ['university_name' => '']);
        $this->post(route('applicant.qualifications.save'), ['qualifications' => $empty])
            ->assertRedirect(route('applicant.qualifications'))
            ->assertSessionHasErrors([
                'qualifications.slc.university_name', 'qualifications.slc.passed_year', 'qualifications.slc.division',
                'qualifications.slc.percentage', 'qualifications.slc.transcript', 'qualifications.slc.character',
                'qualifications.plus_two.transcript', 'qualifications.bachelor.character',
            ]);
        $this->assertSame(__('This field is required.'), session('errors')->first('qualifications.slc.transcript'));
        // A required row cannot be left out of the form
        $rows = $this->requiredQualificationRows();
        unset($rows['bachelor']);
        $this->post(route('applicant.qualifications.save'), ['qualifications' => $rows])
            ->assertSessionHasErrors('qualifications.bachelor');
        // An extra row needs its documents too
        $this->post(route('applicant.qualifications.save'), ['qualifications' => $this->requiredQualificationRows() + [
            5 => ['university_name' => 'TU', 'level' => 'LLB', 'passed_year' => '2072', 'division' => 'First', 'percentage' => '65'],
        ]])->assertSessionHasErrors(['qualifications.5.transcript', 'qualifications.5.character']);
        $this->assertSame(0, $user->qualifications()->count());
    }

    public function test_save_keeps_a_partly_filled_form_and_stays_on_the_page(): void
    {
        $user = $this->applicant();
        $this->completeProfile($user);
        $this->actingAs($user);

        $this->get(route('applicant.qualifications'))->assertOk()
            ->assertSee('name="action" value="save"', false)->assertSee('name="action" value="continue"', false);

        // Only SLC partly filled, with its transcript; +2 and Bachelor left empty
        $this->post(route('applicant.qualifications.save'), ['action' => 'save', 'qualifications' => [
            'slc' => ['university_name' => 'NEB', 'transcript' => UploadedFile::fake()->image('t.jpg')],
            'plus_two' => ['university_name' => ''],
            'bachelor' => ['university_name' => ''],
        ]])->assertSessionHasNoErrors()->assertRedirect(route('applicant.qualifications'));

        $slc = $user->qualifications()->sole();
        $this->assertSame(['NEB', 'SLC / SEE'], [$slc->university_name, $slc->level]);
        $this->assertNotNull($slc->getFirstMedia(ApplicantQualification::TRANSCRIPT));
        $this->assertFalse($user->applicationProgress()['qualifications']);
        $this->get(route('applicant.trainings'))->assertRedirect(route('applicant.qualifications'));

        // File checks still apply to a draft
        $this->post(route('applicant.qualifications.save'), ['action' => 'save', 'qualifications' => [
            'slc' => ['id' => $slc->id, 'character' => UploadedFile::fake()->create('c.exe', 10, 'application/octet-stream')],
        ]])->assertSessionHasErrors('qualifications.slc.character');

        // "Save and continue" checks everything
        $this->post(route('applicant.qualifications.save'), ['action' => 'continue', 'qualifications' => [
            'slc' => ['id' => $slc->id, 'university_name' => 'NEB'],
        ]])->assertSessionHasErrors(['qualifications.slc.character', 'qualifications.plus_two']);
    }

    public function test_qualifications_are_created_updated_and_removed(): void
    {
        $user = $this->applicant();
        $this->completeProfile($user);
        $this->actingAs($user);

        $this->post(route('applicant.qualifications.save'), ['qualifications' => $this->requiredQualificationRows() + [
            0 => ['university_name' => 'Tribhuvan University', 'level' => 'LLB', 'passed_year' => '2070', 'division' => 'First', 'percentage' => '65',
                'transcript' => UploadedFile::fake()->image('t.jpg'), 'character' => UploadedFile::fake()->image('c.jpg'),
                'documents' => [UploadedFile::fake()->create('a.pdf', 50, 'application/pdf'), UploadedFile::fake()->image('b.jpg')]],
            1 => ['university_name' => '', 'level' => ''], // blank extra row is skipped
        ]])->assertSessionHasNoErrors()->assertRedirect(route('applicant.trainings'));

        $this->assertSame(4, $user->qualifications()->count());
        $this->assertTrue($user->applicationProgress()['qualifications']);
        $slc = $user->qualifications()->where('level', 'SLC / SEE')->firstOrFail();
        $this->assertNotNull($slc->getFirstMedia(ApplicantQualification::TRANSCRIPT));
        $this->assertNotNull($slc->getFirstMedia(ApplicantQualification::CHARACTER));
        $llb = $user->qualifications()->where('level', 'LLB')->firstOrFail();
        $documents = $llb->getMedia(ApplicantQualification::DOCUMENTS);
        $this->assertCount(2, $documents);

        // The page puts the saved records back in their slots
        $this->get(route('applicant.qualifications'))->assertOk()
            ->assertSee('name="qualifications[slc][id]" value="' . $slc->id . '"', false)
            ->assertSee('value="Tribhuvan University"', false);

        // Saved files don't need choosing again; the level of a required row can't be changed;
        // drop the LLB row
        $rows = $this->requiredQualificationRows(withFiles: false);
        foreach ($user->qualifications()->get() as $saved) {
            foreach (ApplicantQualification::REQUIRED_LEVELS as $slot => $level) {
                if ($saved->level === $level) {
                    $rows[$slot]['id'] = $saved->id;
                }
            }
        }
        $rows['slc']['level'] = 'PhD';
        $rows['slc']['university_name'] = 'NEB';
        $this->post(route('applicant.qualifications.save'), ['qualifications' => $rows])->assertSessionHasNoErrors();

        $this->assertSame(3, $user->qualifications()->count());
        $this->assertSame(['NEB', 'SLC / SEE'], [$slc->fresh()->university_name, $slc->fresh()->level]);
        $this->assertModelMissing($llb);
    }

    public function test_another_users_qualification_id_cannot_be_edited(): void
    {
        $other = $this->applicant();
        $theirs = $other->qualifications()->create(['university_name' => 'Theirs']);
        $this->completeProfile($me = $this->applicant());

        $this->actingAs($me)->post(route('applicant.qualifications.save'), [
            'qualifications' => [['id' => $theirs->id, 'university_name' => 'Hijacked']],
        ]);

        $this->assertSame('Theirs', $theirs->fresh()->university_name);
    }

    public function test_council_certificate_and_id_card_are_required(): void
    {
        $user = $this->applicant();
        $this->completeProfile($user);
        $this->completeQualifications($user);
        $this->actingAs($user);

        $this->get(route('applicant.trainings'))->assertOk()
            ->assertSee(__('Nepal Bar Council / Nepal Notary Council'))
            ->assertSee('name="trainings[council][id_card_front]"', false)
            ->assertSee('name="trainings[council][id_card_back]"', false);
        $this->assertFalse($user->applicationProgress()['trainings']);

        $this->from(route('applicant.trainings'))
            ->post(route('applicant.trainings.save'), ['trainings' => ['council' => ['certificate_number' => '']]])
            ->assertRedirect(route('applicant.trainings'))
            ->assertSessionHasErrors([
                'trainings.council.organization', 'trainings.council.certificate_number',
                'trainings.council.certificate', 'trainings.council.id_card_front', 'trainings.council.id_card_back',
            ]);
        $this->post(route('applicant.trainings.save'), ['trainings' => [['training_name' => 'Only another training']]])
            ->assertSessionHasErrors('trainings.council');
        $this->assertSame(0, $user->trainings()->count());
    }

    public function test_trainings_save_with_ad_date_and_certificate(): void
    {
        $user = $this->applicant();
        $this->completeProfile($user);
        $this->completeQualifications($user);

        $this->actingAs($user)->post(route('applicant.trainings.save'), [
            'trainings' => [
                'council' => ['organization' => 'Nepal Notary Council', 'certificate_number' => 'NNC-77',
                    'training_name' => 'Tampered name', 'issue_date_bs' => '2080-01-01',
                    'certificate' => UploadedFile::fake()->create('licence.pdf', 100, 'application/pdf'),
                    'id_card_front' => UploadedFile::fake()->image('front.jpg'),
                    'id_card_back' => UploadedFile::fake()->image('back.jpg')],
                0 => ['training_name' => 'Notary orientation', 'organization' => 'NPC', 'certificate_number' => 'C-101',
                    'issue_date_ad' => '2024-04-13', 'certificate' => UploadedFile::fake()->image('cert.png')],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));

        $council = $user->trainings()->where('certificate_number', 'NNC-77')->sole();
        $this->assertSame(ApplicantTraining::COUNCIL_NAME, $council->training_name);
        $this->assertNotNull($council->getFirstMedia(ApplicantTraining::ID_CARD_BACK));
        $this->assertTrue($user->applicationProgress()['trainings']);

        $training = $user->trainings()->where('training_name', 'Notary orientation')->sole();
        $this->assertSame('2081-01-01', $training->issue_date_bs);
        $this->assertNotNull($training->getFirstMedia(ApplicantTraining::CERTIFICATE));

        // Saved council files aren't asked for again; the other training's certificate can be removed
        $this->get(route('applicant.trainings'))->assertOk()
            ->assertSee('name="trainings[council][id]" value="' . $council->id . '"', false);
        $this->post(route('applicant.trainings.save'), ['trainings' => [
            'council' => ['id' => $council->id, 'organization' => 'Nepal Notary Council', 'certificate_number' => 'NNC-77'],
            0 => ['id' => $training->id, 'training_name' => 'Notary orientation', 'remove_certificate' => '1'],
        ]])->assertSessionHasNoErrors();
        $this->assertNull($training->fresh()->getFirstMedia(ApplicantTraining::CERTIFICATE));
        $this->assertNotNull($council->fresh()->getFirstMedia(ApplicantTraining::CERTIFICATE));

        // "Save and apply for exam" goes to the exams list
        $this->get(route('applicant.trainings'))->assertSee('name="action" value="apply"', false);
        $this->post(route('applicant.trainings.save'), ['action' => 'apply', 'trainings' => [
            'council' => ['id' => $council->id, 'organization' => 'Nepal Notary Council', 'certificate_number' => 'NNC-77'],
        ]])->assertSessionHasNoErrors()->assertRedirect(route('applicant.exams'));
    }

    public function test_uploaded_files_are_only_served_to_their_owner(): void
    {
        $owner = $this->applicant();
        $media = $this->completeProfile($owner)->getFirstMedia(ApplicantProfile::PHOTO);

        $this->actingAs($owner)->get(route('lookup.media', $media))->assertOk();
        $this->actingAs($this->applicant())->get(route('lookup.media', $media))->assertForbidden();
    }

    public function test_lookup_endpoints(): void
    {
        $ward = $this->location();
        $this->actingAs($this->applicant());

        $this->getJson(route('lookup.municipalities', $ward->municipality->district_id))
            ->assertOk()->assertJsonFragment(['id' => $ward->municipality_id]);
        $this->getJson(route('lookup.wards', $ward->municipality_id))
            ->assertOk()->assertJsonFragment(['id' => $ward->id, 'name' => (string) $ward->ward_number]);

        $this->getJson(route('lookup.date.convert', ['ad' => '1990-05-15']))->assertExactJson(['ad' => '1990-05-15', 'bs' => '2047-02-01']);
        $this->getJson(route('lookup.date.convert', ['bs' => '2047-02-01']))->assertExactJson(['ad' => '1990-05-15', 'bs' => '2047-02-01']);
        $this->getJson(route('lookup.date.convert', ['bs' => '2047-01-32']))->assertStatus(422);
    }
}
