<?php

namespace Tests\Feature;

use App\Enums\RoleEnum;
use App\Models\ExamApplication;
use App\Models\Role;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesApplicantProfile;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use CreatesApplicantProfile, DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('media-library.disk_name'));
        $this->admin = $this->userWithRole(RoleEnum::ADMIN);
    }

    private function userWithRole(string $role, array $attributes = []): User
    {
        $user = User::create($attributes + ['email' => $role . uniqid() . '@example.com', 'password' => bcrypt('x'), 'status' => 'active']);
        $user->roles()->attach(Role::where('name', $role)->value('id'));

        return $user;
    }

    /** An applicant with a full form and one application with an uploaded voucher. */
    private function applicantWithApplication(): array
    {
        $applicant = $this->userWithRole(RoleEnum::APPLICANT);
        $this->completeProfile($applicant, ['name' => 'Sunita Tamang', 'name_np' => 'सुनिता तामाङ', 'citizenship_number' => '45-01-77-0099']);
        $applicant->qualifications()->create(['university_name' => 'Kathmandu University', 'level' => 'LLM']);
        $applicant->trainings()->create(['training_name' => 'Deed drafting']);

        $exam = Service::create([
            'name' => 'Licence', 'name_np' => 'इजाजतपत्र', 'purpose' => 'new_license', 'icon' => 'bi-award',
            'is_fee_based' => true, 'fee_amount' => 2500, 'requires_exam' => true, 'is_active' => true,
        ])->exams()->create(['title' => 'Notary exam', 'status' => 'published']);
        $application = $applicant->examApplications()->create(['exam_id' => $exam->id, 'fee_amount' => 2500, 'paid_amount' => 2000]);
        $application->addMedia(UploadedFile::fake()->image('voucher.jpg'))->toMediaCollection(ExamApplication::VOUCHER);

        return [$applicant, $application];
    }

    public function test_only_admins_can_manage_users(): void
    {
        $applicant = $this->userWithRole(RoleEnum::APPLICANT);
        $this->actingAs($applicant);

        $this->get(route('user.index'))->assertRedirect('/dashboard');
        $this->get(route('user.show', $this->admin))->assertRedirect('/dashboard');
        $this->get(route('user.edit', $applicant))->assertRedirect('/dashboard');
        $this->put(route('user.update', $applicant), ['username' => 'x', 'email' => $applicant->email, 'role' => RoleEnum::ADMIN])
            ->assertRedirect('/dashboard');
        $this->assertSame(RoleEnum::APPLICANT, $applicant->fresh()->mainRole()->name);
    }

    public function test_list_shows_form_progress_and_can_be_searched_and_filtered(): void
    {
        [$applicant, $application] = $this->applicantWithApplication();
        $empty = $this->userWithRole(RoleEnum::APPLICANT, ['email' => 'not.started' . uniqid() . '@example.com']);
        $this->actingAs($this->admin);

        $this->get(route('user.index'))->assertOk()
            ->assertSee('Sunita Tamang')->assertSee(route('user.show', $applicant), false)
            ->assertSee(__('Applicant'))->assertDontSee('>1</td>', false); // role name, not "1"

        // Search reaches the profile: Nepali name and citizenship number
        $this->get(route('user.index', ['search' => 'सुनिता']))->assertSee($applicant->email)->assertDontSee($empty->email);
        $this->get(route('user.index', ['search' => '45-01-77']))->assertSee($applicant->email);

        // Form filters
        $this->get(route('user.index', ['form' => 'complete']))->assertSee($applicant->email)->assertDontSee($empty->email);
        $this->get(route('user.index', ['form' => 'not_started']))->assertSee($empty->email)->assertDontSee($applicant->email);
        $this->get(route('user.index', ['role' => RoleEnum::ADMIN]))->assertSee($this->admin->email)->assertDontSee($applicant->email);
    }

    public function test_view_shows_form_applications_and_every_voucher(): void
    {
        [$applicant, $application] = $this->applicantWithApplication();
        $voucher = $application->getFirstMedia(ExamApplication::VOUCHER);

        $this->actingAs($this->admin)->get(route('user.show', $applicant))->assertOk()
            // account and form
            ->assertSee('Sunita Tamang')->assertSee('सुनिता तामाङ')->assertSee('45-01-77-0099')
            ->assertSee('Kathmandu University')->assertSee('Deed drafting')
            // applications
            ->assertSee($application->application_number)
            ->assertSee(route('exams.applications.show', [$application->exam_id, $application]), false)
            // vouchers, flagged when short of the fee, opening in the gallery
            ->assertSee(__('Payment vouchers'))
            ->assertSee(route('lookup.media', $voucher), false)
            ->assertSee('data-gallery-item', false)
            ->assertSee(__('Less than the fee of :fee', ['fee' => __('Rs.') . ' 2,500.00']));
    }

    public function test_view_for_staff_account(): void
    {
        $this->actingAs($this->admin)->get(route('user.show', $this->admin))->assertOk()
            ->assertSee(__('This account is not an applicant, so it has no application form or applications.'));
    }
}
