<?php

namespace App\Models;

use App\Enums\ReviewStage;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * An applicant's application to an exam (application call). Status workflow:
 * each is named for where the application now stands, so its stored value (kept for existing data) reads differently:
 *   pending               Document verification            (admin checks the documents)
 *   approved              Voucher verification             (account checks the payment)
 *   account_approved      Application approved             (sachiv reviews)
 *   ready_for_admit_card  Ready for admit card generation  (admin generates it)
 *   admit_card_generated  Admit card generated -> passed / failed
 * with rejected possible before the admit card. For a service without an exam it stops at
 * application approved (see NO_EXAM_STATUSES). Every change is logged in statusLogs.
 */
class ExamApplication extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const VOUCHER = 'voucher';
    public const SIGNATURE = 'signature';
    public const THUMB_LEFT = 'thumb_left';
    public const THUMB_RIGHT = 'thumb_right';

    /** Signature and thumbprints, collection => English label. */
    public const IDENTITY_MARKS = [
        self::SIGNATURE => 'Signature',
        self::THUMB_LEFT => 'Left thumbprint',
        self::THUMB_RIGHT => 'Right thumbprint',
    ];

    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const ACCOUNT_APPROVED = 'account_approved';
    public const READY_FOR_ADMIT_CARD = 'ready_for_admit_card';
    public const ADMIT_CARD_GENERATED = 'admit_card_generated';
    public const PASSED = 'passed';
    public const FAILED = 'failed';
    public const REJECTED = 'rejected';

    /** Status => [English label, badge classes], in workflow order. */
    public const STATUSES = [
        self::PENDING => ['Document verification', 'bg-warning-subtle text-warning'],
        self::APPROVED => ['Voucher verification', 'bg-info-subtle text-info'],
        self::ACCOUNT_APPROVED => ['Application approved', 'bg-success-subtle text-success'],
        self::READY_FOR_ADMIT_CARD => ['Ready for admit card generation', 'bg-primary-subtle text-primary'],
        self::ADMIT_CARD_GENERATED => ['Admit card generated', 'bg-dark-subtle text-dark'],
        self::PASSED => ['Passed', 'bg-success-subtle text-success'],
        self::FAILED => ['Failed', 'bg-danger-subtle text-danger'],
        self::REJECTED => ['Rejected', 'bg-danger text-white'],
    ];

    /** Status => statuses an admin can move it to. */
    public const TRANSITIONS = [
        self::PENDING => [self::APPROVED, self::REJECTED],
        self::APPROVED => [self::ACCOUNT_APPROVED, self::REJECTED],
        self::ACCOUNT_APPROVED => [self::READY_FOR_ADMIT_CARD, self::REJECTED],
        self::READY_FOR_ADMIT_CARD => [self::ADMIT_CARD_GENERATED, self::REJECTED],
        self::ADMIT_CARD_GENERATED => [self::PASSED, self::FAILED],
        // Corrections after results are published, and reopening a rejected application
        self::PASSED => [self::FAILED],
        self::FAILED => [self::PASSED],
        self::REJECTED => [self::PENDING],
    ];

    /** A service without an exam only needs a decision: no admit card, no result. */
    public const NO_EXAM_STATUSES = [self::PENDING, self::APPROVED, self::ACCOUNT_APPROVED, self::REJECTED];

    /** While every application is in one of these, the applicant may still edit their form. */
    public const PROFILE_EDITABLE_STATUSES = [self::PENDING, self::REJECTED];

    /** Statuses in which the admit card exists and can be printed. */
    public const ADMIT_CARD_STATUSES = [self::ADMIT_CARD_GENERATED, self::PASSED, self::FAILED];

    protected $attributes = ['status' => self::PENDING];

    protected $fillable = [
        'exam_id',
        'user_id',
        'application_number',
        'fee_amount',
        'is_double_fee',
        'paid_amount',
        'status',
        'remarks',
    ];

    protected $casts = [
        'fee_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'is_double_fee' => 'boolean',
        'admit_card_generated_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Readable reference once the id is known, e.g. NPC-2026-000042
        static::created(function (ExamApplication $application) {
            $application->forceFill([
                'application_number' => sprintf('NPC-%s-%06d', $application->created_at->format('Y'), $application->id),
            ])->saveQuietly();

            // First entry of the history: the applicant submitting it
            $application->statusLogs()->create([
                'from_status' => null,
                'to_status' => $application->status,
                'changed_by' => $application->user_id,
            ]);
        });
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::VOUCHER)->singleFile();
        foreach (array_keys(self::IDENTITY_MARKS) as $collection) {
            $this->addMediaCollection($collection)->singleFile();
        }
    }

    /** Loads everything the "view application" page shows: exam, uploads and the applicant's form. */
    public function loadFullDetails(): static
    {
        $this->load(['exam.service', 'media', 'user']);
        $this->user->loadApplicationForm();

        return $this;
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status][0] ?? $this->status);
    }

    public function statusClass(): string
    {
        return self::STATUSES[$this->status][1] ?? 'bg-light text-dark';
    }

    /**
     * Statuses used by a service's workflow (all of them when no service is given).
     *
     * @return string[]
     */
    public static function statusesFor(?Service $service): array
    {
        return $service === null || $service->requires_exam ? array_keys(self::STATUSES) : self::NO_EXAM_STATUSES;
    }

    /** @return string[] statuses this application can move to next, within its service's workflow */
    public function nextStatuses(): array
    {
        return array_values(array_intersect(
            self::TRANSITIONS[$this->status] ?? [],
            self::statusesFor($this->exam->service),
        ));
    }

    public function canMoveTo(string $status): bool
    {
        return in_array($status, $this->nextStatuses(), true);
    }

    public function hasAdmitCard(): bool
    {
        return in_array($this->status, self::ADMIT_CARD_STATUSES, true);
    }

    /**
     * The applicant may fix and resubmit a rejected application while the exam is still taking
     * applications. Otherwise only an admin can reopen it.
     */
    public function canResubmit(): bool
    {
        return $this->status === self::REJECTED
            && $this->exam->service->is_active
            && $this->exam->isAcceptingApplications();
    }

    /** Roll number as printed on the admit card, e.g. 00042. */
    public function rollNumberLabel(): ?string
    {
        return $this->roll_number ? str_pad((string) $this->roll_number, 5, '0', STR_PAD_LEFT) : null;
    }

    /**
     * Moves the application to $status and logs it. Generating the admit card assigns the next
     * roll number for the exam. Rejection needs remarks (the reason shown to the applicant).
     *
     * @throws DomainException when the move is not allowed from the current status
     */
    public function changeStatus(string $status, ?string $remarks, ?User $by): void
    {
        if (! $this->canMoveTo($status)) {
            throw new DomainException(__('Cannot change status from :from to :to.', [
                'from' => $this->statusLabel(),
                'to' => __(self::STATUSES[$status][0] ?? $status),
            ]));
        }
        if ($status === self::REJECTED && blank($remarks)) {
            throw new DomainException(__('Give a reason for rejecting the application.'));
        }

        DB::transaction(function () use ($status, $remarks, $by) {
            $from = $this->status;

            if ($status === self::ADMIT_CARD_GENERATED && ! $this->roll_number) {
                // Lock the exam row so two admins generating cards at once get different numbers
                Exam::whereKey($this->exam_id)->lockForUpdate()->first();
                $this->roll_number = (int) static::where('exam_id', $this->exam_id)->max('roll_number') + 1;
                $this->admit_card_generated_at = now();
            }

            $this->status = $status;
            $this->remarks = $remarks;
            $this->save();

            $this->statusLogs()->create([
                'from_status' => $from,
                'to_status' => $status,
                'remarks' => $remarks,
                'changed_by' => $by?->id,
            ]);
        });
    }

    public function statusLogs()
    {
        return $this->hasMany(ExamApplicationStatusLog::class)->latest('id');
    }

    public function latestStatusLog()
    {
        return $this->hasOne(ExamApplicationStatusLog::class)->latestOfMany();
    }

    /** Who has to act next, or null once the result is out or a no-exam application is approved. */
    public function currentlyWith(): ?string
    {
        return match (true) {
            in_array($this->status, [self::PENDING, self::READY_FOR_ADMIT_CARD, self::ADMIT_CARD_GENERATED], true) => __('Admin'),
            $this->status === self::APPROVED => __('Account section'),
            $this->status === self::ACCOUNT_APPROVED && $this->exam->service->requires_exam => __('Sachiv'),
            $this->status === self::REJECTED => __('Applicant'),
            default => null,
        };
    }

    public function latestAccountDecision()
    {
        return $this->latestDecisionOf(ReviewStage::ACCOUNT);
    }

    public function latestSachivDecision()
    {
        return $this->latestDecisionOf(ReviewStage::SACHIV);
    }

    /** The latest status change that decided this application at the given stage. */
    private function latestDecisionOf(ReviewStage $stage)
    {
        return $this->hasOne(ExamApplicationStatusLog::class)->ofMany(['id' => 'max'], fn ($query) => $query
            ->where('from_status', $stage->waitingStatus())
            ->whereIn('to_status', $stage->decisions()));
    }

    /** Matches application number, email or the applicant's name; a blank search matches all. */
    public function scopeSearch($query, string $search)
    {
        $like = "%$search%";

        return $query->when($search !== '', fn ($query) => $query->where(fn ($q) => $q->where('application_number', 'like', $like)
            ->orWhereHas('user', fn ($user) => $user->where('email', 'like', $like)
                ->orWhereHas('applicantProfile', fn ($profile) => $profile->where('name', 'like', $like)->orWhere('name_np', 'like', $like)))));
    }

    /**
     * A review stage's lists: 'review' is waiting for a decision; 'approved' / 'rejected' were
     * decided at that stage, whatever happened to them afterwards.
     */
    public function scopeReviewTab($query, ReviewStage $stage, string $tab)
    {
        $query->visibleAt($stage);

        if ($tab === 'review') {
            return $query->where('status', $stage->waitingStatus());
        }

        return $query->where('status', '!=', $stage->waitingStatus())->whereHas($stage->decisionRelation(), fn ($log) => $log
            ->where('to_status', $tab === 'approved' ? $stage->approvesTo() : self::REJECTED));
    }

    /** Waiting for, or already decided at, the stage: only these are visible to its staff. */
    public function scopeVisibleAt($query, ReviewStage $stage)
    {
        return $query
            ->when($stage->examServicesOnly(), fn ($q) => $q->whereHas('exam.service', fn ($service) => $service->where('requires_exam', true)))
            ->where(fn ($q) => $q->where('status', $stage->waitingStatus())->orWhereHas($stage->decisionRelation()));
    }

    public function isVisibleAt(ReviewStage $stage): bool
    {
        return static::whereKey($this->id)->visibleAt($stage)->exists();
    }

    public function exam()
    {
        return $this->belongsTo(Exam::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
