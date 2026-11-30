<?php

namespace Tests\Feature;

use App\Enums\ReviewStage;
use App\Enums\RoleEnum;
use App\Models\ExamApplication;
use App\Models\Role;
use App\Models\Service;
use App\Models\User;
use App\Support\ReviewDashboard;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SachivRoleTest extends TestCase
{
    use DatabaseTransactions;

    private User $sachiv;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('media-library.disk_name'));
        foreach ([RoleEnum::ACCOUNT, RoleEnum::SACHIV] as $role) {
            Role::firstOrCreate(['name' => $role], ['display_name' => ucfirst($role)]);
        }
        $this->sachiv = $this->userWithRole(RoleEnum::SACHIV);
        $this->admin = $this->userWithRole(RoleEnum::ADMIN);
    }

    private function userWithRole(string $role): User
    {
        $user = User::create(['email' => $role . uniqid() . '@example.com', 'password' => bcrypt('secret123'), 'status' => 'active']);
        $user->roles()->attach(Role::where('name', $role)->value('id'));

        return $user;
    }

    /** An application moved through the given statuses. */
    private function application(array $statuses, bool $requiresExam = true): ExamApplication
    {
        $exam = Service::create([
            'name' => 'Licence', 'name_np' => 'इजाजतपत्र', 'purpose' => 'new_license', 'icon' => 'bi-award',
            'requires_exam' => $requiresExam, 'is_active' => true,
        ])->exams()->create(['title' => 'Notary exam', 'status' => 'published']);
        $application = $this->userWithRole(RoleEnum::APPLICANT)->examApplications()->create(['exam_id' => $exam->id, 'fee_amount' => 2500, 'paid_amount' => 2500]);
        $application->addMedia(UploadedFile::fake()->image('voucher.jpg'))->toMediaCollection(ExamApplication::VOUCHER);
        foreach ($statuses as $status) {
            $application->changeStatus($status, 'x', $this->admin);
        }

        return $application;
    }

    public function test_sachiv_logs_in_and_only_has_dashboard_and_applications(): void
    {
        $this->post('/login', ['email' => $this->sachiv->email, 'password' => 'secret123'])->assertRedirect(route('dashboard'));
        $this->actingAs($this->sachiv)->get(route('dashboard'))->assertOk()
            ->assertSee(__('Waiting for your review'))->assertDontSee(__('Verified amount'))
            ->assertSee(route('sachiv.applications.index', ['tab' => 'approved']), false);
        $this->get(route('change.password'))->assertOk();
        foreach (['user.index', 'services.index', 'applications.index', 'account.applications.index', 'applicant.personal'] as $route) {
            $this->get(route($route))->assertRedirect('/dashboard');
        }
        $this->actingAs($this->userWithRole(RoleEnum::ACCOUNT))->get(route('sachiv.applications.index'))->assertRedirect('/dashboard');
        $this->actingAs($this->admin)->get(route('sachiv.applications.index'))->assertRedirect('/dashboard');
    }

    public function test_sachiv_marks_ready_for_admit_card_or_rejects(): void
    {
        $path = [ExamApplication::APPROVED, ExamApplication::ACCOUNT_APPROVED];
        $good = $this->application($path);
        $bad = $this->application($path);
        $this->actingAs($this->sachiv);

        $this->get(route('sachiv.applications.index'))->assertOk()->assertSee($good->application_number)->assertSee($bad->application_number);
        $this->get(route('sachiv.applications.show', $good))->assertOk()
            ->assertSee(route('sachiv.applications.decide', $good), false)->assertSee(__('Mark ready for admit card'));
        $this->get(route('lookup.media', $good->getFirstMedia(ExamApplication::VOUCHER)))->assertOk();

        $this->patch(route('sachiv.applications.decide', $good), ['status' => ExamApplication::READY_FOR_ADMIT_CARD])->assertSessionHas('success');
        $this->patch(route('sachiv.applications.decide', $bad), ['status' => ExamApplication::REJECTED])->assertSessionHasErrors('remarks');
        $this->patch(route('sachiv.applications.decide', $bad), ['status' => ExamApplication::REJECTED, 'remarks' => 'Licence expired'])->assertSessionHas('success');
        $this->assertSame([ExamApplication::READY_FOR_ADMIT_CARD, ExamApplication::REJECTED], [$good->fresh()->status, $bad->fresh()->status]);

        $this->get(route('dashboard'))->assertOk()->assertSee($good->application_number); // also uses up the toast
        $this->get(route('sachiv.applications.index', ['tab' => 'approved']))->assertOk()->assertSee($good->application_number)->assertDontSee($bad->application_number);
        $this->get(route('sachiv.applications.index', ['tab' => 'rejected']))->assertOk()->assertSee($bad->application_number)->assertSee('Licence expired')->assertDontSee($good->application_number);

        // Decided once, and no other statuses
        $this->patch(route('sachiv.applications.decide', $good), ['status' => ExamApplication::REJECTED, 'remarks' => 'x'])->assertSessionHas('error');
        $this->patch(route('sachiv.applications.decide', $good), ['status' => ExamApplication::ADMIT_CARD_GENERATED])->assertSessionHasErrors('status');

        // Account still lists both under what it approved; the sachiv's rejection is not account's
        foreach ([$good, $bad] as $application) {
            $this->assertTrue(ExamApplication::reviewTab(ReviewStage::ACCOUNT, 'approved')->whereKey($application->id)->exists());
            $this->assertFalse(ExamApplication::reviewTab(ReviewStage::ACCOUNT, 'rejected')->whereKey($application->id)->exists());
        }
    }

    public function test_exam_record_shows_every_applicant_and_their_stage(): void
    {
        $done = $this->application([ExamApplication::APPROVED, ExamApplication::ACCOUNT_APPROVED]);
        $exam = $done->exam;
        $new = $this->userWithRole(RoleEnum::APPLICANT)->examApplications()->create(['exam_id' => $exam->id]);
        $voucher = $this->userWithRole(RoleEnum::APPLICANT)->examApplications()->create(['exam_id' => $exam->id]);
        $voucher->changeStatus(ExamApplication::APPROVED, null, $this->admin);
        $other = $this->application([]);
        $noExam = $this->application([], false);

        $row = (new ReviewDashboard(ReviewStage::SACHIV))->examRecord()->find($exam->id);
        $this->assertSame([3, 1, 1, 1, 0], [$row->applications_count, $row->pending_count, $row->approved_count, $row->account_approved_count, $row->rejected_count]);

        $url = route('sachiv.exams.show', $exam);
        $this->actingAs($this->sachiv)->get(route('dashboard'))->assertOk()->assertSee(__('Exam-wise applicants'))
            ->assertSee($url . '?status=pending', false)->assertDontSee(route('sachiv.exams.show', $noExam->exam) . '"', false);

        // Everyone on the exam, but only applications that reached the sachiv can be opened
        $this->get($url)->assertOk()
            ->assertSee($done->application_number)->assertSee($new->application_number)->assertSee($voucher->application_number)
            ->assertDontSee($other->application_number)
            ->assertSee(__('Account section'))
            ->assertSee(route('sachiv.applications.show', $done), false)
            ->assertDontSee(route('sachiv.applications.show', $new) . '"', false);
        $this->get("$url?status=approved")->assertOk()->assertSee($voucher->application_number)->assertDontSee($new->application_number);
        $this->get("$url?search=" . urlencode($new->user->email))->assertOk()->assertSee($new->application_number)->assertDontSee($done->application_number);
        $this->get(route('sachiv.exams.show', $noExam->exam))->assertNotFound();

        $account = $this->userWithRole(RoleEnum::ACCOUNT);
        $this->actingAs($account)->get($url)->assertRedirect('/dashboard');
        $this->get(route('dashboard'))->assertOk()->assertDontSee(__('Exam-wise applicants'));
    }

    public function test_sachiv_only_sees_applications_approved_by_account(): void
    {
        $this->actingAs($this->sachiv);
        $hidden = [
            $this->application([]),
            $this->application([ExamApplication::APPROVED]),
            $this->application([ExamApplication::APPROVED, ExamApplication::REJECTED]),
            // No exam, no admit card: finished at account
            $this->application([ExamApplication::APPROVED, ExamApplication::ACCOUNT_APPROVED], false),
        ];
        foreach ($hidden as $application) {
            $this->get(route('sachiv.applications.show', $application))->assertNotFound();
            $this->patch(route('sachiv.applications.decide', $application), ['status' => ExamApplication::READY_FOR_ADMIT_CARD])->assertNotFound();
            $this->get(route('lookup.media', $application->getFirstMedia(ExamApplication::VOUCHER)))->assertForbidden();
            foreach (ReviewStage::TABS as $tab) {
                $this->assertFalse(ExamApplication::reviewTab(ReviewStage::SACHIV, $tab)->whereKey($application->id)->exists());
            }
        }
    }
}
