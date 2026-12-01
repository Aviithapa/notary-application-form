<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedFields;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class ApplicantProfile extends Model implements HasMedia
{
    use HasLocalizedFields, InteractsWithMedia;

    public const PHOTO = 'photo';
    public const CITIZENSHIP_FRONT = 'citizenship_front';
    public const CITIZENSHIP_BACK = 'citizenship_back';

    /** Fields that must be filled before the applicant can move past the personal details step. */
    public const REQUIRED_FIELDS = [
        'name', 'name_np', 'gender', 'occupation', 'dob_ad', 'dob_bs',
        'district_id', 'municipality_id', 'ward_id',
        'citizenship_number', 'citizenship_issue_district_id',
        'mother_name', 'mother_name_np', 'father_name', 'father_name_np', 'grandfather_name', 'grandfather_name_np', 'phone',
    ];

    /** Uploads that must exist for the personal details to count as complete. */
    public const REQUIRED_MEDIA = [self::PHOTO, self::CITIZENSHIP_FRONT, self::CITIZENSHIP_BACK];

    protected $fillable = [
        'user_id',
        'name',
        'name_np',
        'district_id',
        'municipality_id',
        'ward_id',
        'tole',
        'dob_ad',
        'dob_bs',
        'citizenship_number',
        'citizenship_issue_district_id',
        'occupation',
        'gender',
        'religion',
        'mother_tongue',
        'caste',
        'huliya',
        'mother_name',
        'mother_name_np',
        'father_name',
        'father_name_np',
        'grandfather_name',
        'grandfather_name_np',
        'correspondence_district_id',
        'correspondence_municipality_id',
        'correspondence_ward_id',
        'correspondence_tole',
        'fax',
        'phone',
        'email',
    ];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::PHOTO)->singleFile();
        $this->addMediaCollection(self::CITIZENSHIP_FRONT)->singleFile();
        $this->addMediaCollection(self::CITIZENSHIP_BACK)->singleFile();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function district()
    {
        return $this->belongsTo(District::class);
    }

    public function municipality()
    {
        return $this->belongsTo(Municipality::class);
    }

    public function ward()
    {
        return $this->belongsTo(Ward::class);
    }

    public function citizenshipIssueDistrict()
    {
        return $this->belongsTo(District::class, 'citizenship_issue_district_id');
    }

    public function correspondenceDistrict()
    {
        return $this->belongsTo(District::class, 'correspondence_district_id');
    }

    public function correspondenceMunicipality()
    {
        return $this->belongsTo(Municipality::class, 'correspondence_municipality_id');
    }

    public function correspondenceWard()
    {
        return $this->belongsTo(Ward::class, 'correspondence_ward_id');
    }

    /** True once every required field is filled and the photo and both citizenship sides are uploaded. */
    public function isComplete(): bool
    {
        foreach (self::REQUIRED_FIELDS as $field) {
            if (blank($this->{$field})) {
                return false;
            }
        }

        $collections = $this->media->pluck('collection_name');

        return collect(self::REQUIRED_MEDIA)->every(fn (string $collection) => $collections->contains($collection));
    }
}
