<?php

namespace Tests\Feature;

use App\Enums\ReviewStage;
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

class AccountRoleTest extends TestCase
{
    use CreatesApplicantProfile, DatabaseTransactions;

    private User $account;
    private User $admin;
    private $exam;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('media-library.disk_name'));
        Role::firstOrCreate(['name' => RoleEnum::ACCOUNT], ['display_name' => 'Account']);
        $this->account = $this->userWithRole(RoleEnum::ACCOUNT);
        $this->admin = $this->userWithRole(RoleEnum::ADMIN);
        $this->exam = Service::create([
            'name' => 'Licence', 'name_np' => 'इजाजतपत्र', 'purpose' => 'new_license', 'icon' => 'bi-award',
            'is_fee_based' => true, 'fee_amount' => 2500, 'requires_exam' => true, 'is_active' => true,
        ])->exams()->create(['title' => 'Notary exam', 'status' => 'published']);
    }

    private function userWithRole(string $role): User
    {
        $user = User::create(['email' => $role . uniqid() . '@example.com', 'password' => bcrypt('secret123'), 'status' => 'active']);
        $user->roles()->attach(Role::where('name', $role)->value('id'));

        return $user;
    }

    private function application(?string $status = ExamApplication::APPROVED): ExamApplication
    {
        $applicant = $this->userWithRole(RoleEnum::APPLICANT);
        $this->completeProfile($applicant);
        $application = $applicant->examApplications()->create(['exam_id' => $this->exam->id, 'fee_amount' => 2500, 'paid_amount' => 2500]);
        $application->addMedia(UploadedFile::fake()->image('voucher.jpg'))->toMediaCollection(ExamApplication::VOUCHER);
        if ($status) {
            $application->changeStatus($status, 'x', $this->admin);
        }

        return $application;
    }

    private function listed(string $tab, ExamApplication $application): bool
    {
        return ExamApplication::reviewTab(ReviewStage::ACCOUNT, $tab)->whereKey($application->id)->exists();
    }

    public function test_account_user_logs_in_and_only_has_dashboard_and_applications(): void
    {
        $this->post('/login', ['email' => $this->account->email, 'password' => 'secret123'])->assertRedirect(route('dashboard'));

        $this->actingAs($this->account)->get(route('dashboard'))->assertOk()
            ->assertSee(__('Waiting for voucher verification'))
            ->assertSee(route('account.applications.index', ['tab' => 'rejected']), false)
            ->assertDontSee(__('User Management'))->assertDontSee(route('applicant.personal'), false);
        $this->get(route('change.password'))->assertOk();

        foreach (['user.index', 'services.index', 'exams.index', 'applications.index', 'applicant.personal'] as $route) {
            $this->get(route($route))->assertRedirect('/dashboard');
        }
        $application = $this->application();
        $this->patch(route('exams.applications.status', [$this->exam, $application]), ['status' => ExamApplication::ACCOUNT_APPROVED])->assertRedirect('/dashboard');
        $this->assertSame(ExamApplication::APPROVED, $application->fresh()->status);
    }

    public function test_others_cannot_use_the_account_pages(): void
    {
        foreach ([RoleEnum::APPLICANT, RoleEnum::ADMIN] as $role) {
            $this->actingAs($this->userWithRole($role))->get(route('account.applications.index'))->assertRedirect(route('dashboard'));
        }
    }

    public function test_account_approves_and_rejects_approved_applications(): void
    {
        $good = $this->application();
        $bad = $this->application();
        $this->actingAs($this->account);

        $this->get(route('account.applications.index', ['search' => $good->application_number]))->assertOk()->assertSee($good->application_number)->assertDontSee($bad->application_number);
        $this->get(route('account.applications.show', $good))->assertOk()
            ->assertSee(route('account.applications.decide', $good), false)
            ->assertDontSee(__('Mark ready for admit card'));

        $this->patch(route('account.applications.decide', $good), ['status' => ExamApplication::ACCOUNT_APPROVED])
            ->assertSessionHas('success')->assertRedirect(route('account.applications.index'));
        $this->patch(route('account.applications.decide', $bad), ['status' => ExamApplication::REJECTED])->assertSessionHasErrors('remarks');
        $this->patch(route('account.applications.decide', $bad), ['status' => ExamApplication::REJECTED, 'remarks' => 'Voucher not in bank statement'])->assertSessionHas('success');

        $this->assertSame([ExamApplication::ACCOUNT_APPROVED, ExamApplication::REJECTED], [$good->fresh()->status, $bad->fresh()->status]);
        $this->get(route('dashboard')); // shows the flash toast, which names the application
        $this->get(route('account.applications.index', ['tab' => 'approved']))->assertOk()->assertSee($good->application_number)->assertDontSee($bad->application_number);
        $this->get(route('account.applications.index', ['tab' => 'rejected']))->assertOk()
            ->assertSee($bad->application_number)->assertSee('Voucher not in bank statement')->assertDontSee($good->application_number);
        $this->get(route('dashboard'))->assertOk()->assertSee($good->application_number);

        // A decision is final for account, and other statuses are refused
        $this->patch(route('account.applications.decide', $good), ['status' => ExamApplication::REJECTED, 'remarks' => 'changed mind'])->assertSessionHas('error');
        $this->patch(route('account.applications.decide', $good), ['status' => ExamApplication::READY_FOR_ADMIT_CARD])->assertSessionHasErrors('status');
        $this->assertSame(ExamApplication::ACCOUNT_APPROVED, $good->fresh()->status);

        // Later steps by the admin keep it in the approved list
        $good->fresh()->changeStatus(ExamApplication::READY_FOR_ADMIT_CARD, null, $this->admin);
        $this->assertTrue($this->listed('approved', $good));
        // Resubmitted and approved again: back to review, no longer in rejected
        $again = $bad->fresh();
        $again->changeStatus(ExamApplication::PENDING, null, $bad->user);
        $this->assertTrue($this->listed('rejected', $bad));
        $again->changeStatus(ExamApplication::APPROVED, null, $this->admin);
        $this->assertTrue($this->listed('review', $bad));
        $this->assertFalse($this->listed('rejected', $bad));
        $again->changeStatus(ExamApplication::ACCOUNT_APPROVED, null, $this->account);
        $this->assertTrue($this->listed('approved', $bad));
        $this->assertFalse($this->listed('rejected', $bad));
    }

    public function test_account_cannot_see_applications_that_have_not_reached_it(): void
    {
        $pending = $this->application(null);
        $rejectedByAdmin = $this->application(ExamApplication::REJECTED);
        $approved = $this->application();
        $this->actingAs($this->account);

        foreach ([$pending, $rejectedByAdmin] as $hidden) {
            $this->get(route('account.applications.show', $hidden))->assertNotFound();
            $this->patch(route('account.applications.decide', $hidden), ['status' => ExamApplication::ACCOUNT_APPROVED])->assertNotFound();
            $this->get(route('lookup.media', $hidden->getFirstMedia(ExamApplication::VOUCHER)))->assertForbidden();
            $this->get(route('lookup.media', $hidden->user->applicantProfile->getFirstMedia('photo')))->assertForbidden();
            foreach (ReviewStage::TABS as $tab) {
                $this->assertFalse($this->listed($tab, $hidden));
            }
        }
        $this->get(route('lookup.media', $approved->getFirstMedia(ExamApplication::VOUCHER)))->assertOk();
        $this->get(route('lookup.media', $approved->user->applicantProfile->getFirstMedia('photo')))->assertOk();
    }

    public function test_admit_card_waits_for_account_approval(): void
    {
        $application = $this->application();
        $this->assertFalse($application->canMoveTo(ExamApplication::READY_FOR_ADMIT_CARD));
        $application->changeStatus(ExamApplication::ACCOUNT_APPROVED, null, $this->account);
        $this->assertTrue($application->canMoveTo(ExamApplication::READY_FOR_ADMIT_CARD));
    }

    public function test_admin_creates_an_account_user_who_can_log_in_and_edits_keep_the_password(): void
    {
        $email = 'acc' . uniqid() . '@example.com';
        $this->actingAs($this->admin)->get(route('user.create'))->assertOk()->assertSee('value="account"', false);
        $this->post(route('user.store'), ['username' => 'Accounts Desk', 'email' => $email, 'role' => 'account', 'status' => 'active', 'password' => 'secret123'])
            ->assertSessionHasNoErrors()->assertRedirect(route('user.index'));
        $user = User::where('email', $email)->firstOrFail();
        $this->get(route('user.edit', $user))->assertOk()->assertSee('value="Accounts Desk"', false)->assertDontSee($user->password, false);
        $this->put(route('user.update', $user), ['username' => 'Accounts', 'email' => $email, 'role' => 'account', 'status' => 'active', 'password' => ''])
            ->assertSessionHasNoErrors()->assertRedirect(route('user.index'));

        auth()->logout();
        $this->post('/login', ['email' => $email, 'password' => 'secret123'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }
}
