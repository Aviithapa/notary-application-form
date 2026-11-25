<?php

namespace App\Models;


use App\Infrastructure\Traits\HasFilter;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable 
{
    use HasFactory, Notifiable, HasFilter;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'username',
        'email',
        'password',
        'remember_token',
        'token',
        'reference',
        'status'
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'token',
        'reference',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
    ];



    public function roles()
    {
        return $this->belongsToMany(Role::class);
    }

    /**
     * Displays the single role of user from many-many relationship.
     * Reads the loaded `roles` relation, so repeated calls in a request cost one query.
     */
    public function mainRole(): ?Role
    {
        return $this->roles->first();
    }

    public function isAdmin()
    {
        return self::join('role_user', 'users.id', '=', 'role_user.user_id')
            ->join('roles', 'role_user.role_id', '=', 'roles.id')
            ->select('roles.*')
            ->where('users.id', $this->id)->first(); // Assuming 'admin' is the admin role
    }



    public function active()
    {
        if ($this->status === 'active') {
            return true;
        } else {
            return false;
        }
    }

    public function applicantProfile()
    {
        return $this->hasOne(ApplicantProfile::class);
    }

    public function qualifications()
    {
        return $this->hasMany(ApplicantQualification::class);
    }

    public function trainings()
    {
        return $this->hasMany(ApplicantTraining::class);
    }

    public function examApplications()
    {
        return $this->hasMany(ExamApplication::class);
    }

    public function latestExamApplication()
    {
        return $this->hasOne(ExamApplication::class)->latestOfMany();
    }

    /** Loads the applicant form (profile with places and files, qualifications, trainings) for display. */
    public function loadApplicationForm(): static
    {
        return $this->load([
            'applicantProfile' => fn ($query) => $query->with([
                'media', 'district', 'municipality', 'ward', 'citizenshipIssueDistrict',
                'correspondenceDistrict', 'correspondenceMunicipality', 'correspondenceWard',
            ]),
            'qualifications.media',
            'trainings.media',
        ]);
    }

    /**
     * The applicant form (personal details, qualifications, trainings) is locked once any exam
     * application has moved past pending/rejected, so the reviewed details cannot change.
     */
    public function profileLocked(): bool
    {
        return $this->examApplications()
            ->whereNotIn('status', ExamApplication::PROFILE_EDITABLE_STATUSES)
            ->exists();
    }

    /** Which applicant form steps already have saved data. */
    public function applicationProgress(): array
    {
        return [
            // Personal details only count once every required field and upload is in place
            'personal' => (bool) $this->applicantProfile()->with('media')->first()?->isComplete(),
            // SLC, +2 and Bachelor, each with its transcript and character certificate
            'qualifications' => ApplicantQualification::setIsComplete($this->qualifications()->with('media')->get()),
            // The Nepal Bar Council / Nepal Notary Council entry with its certificate and ID card
            'trainings' => $this->trainings()->with('media')->get()->contains->isCompleteCouncil(),
        ];
    }

    public function taskAssignments()
    {
        return $this->hasMany(TaskAssignment::class, 'assigned_to');
    }
}
