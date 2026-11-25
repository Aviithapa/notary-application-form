<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class ApplicantTraining extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const CERTIFICATE = 'certificate';
    public const ID_CARD_FRONT = 'id_card_front';
    public const ID_CARD_BACK = 'id_card_back';

    /**
     * Every applicant must enter their Nepal Bar Council / Nepal Notary Council certificate
     * (form slot 'council'), with the updated Bar Council ID card. Other trainings are optional.
     */
    public const COUNCIL_SLOT = 'council';
    public const COUNCIL_NAME = 'Nepal Bar Council / Nepal Notary Council';
    public const COUNCILS = ['Nepal Bar Council', 'Nepal Notary Council'];

    /** Files the council entry needs (collection => label). */
    public const COUNCIL_DOCUMENTS = [
        self::CERTIFICATE => 'Nepal Bar Council / Nepal Notary Council certificate',
        self::ID_CARD_FRONT => 'Nepal Bar Council updated ID card (front)',
        self::ID_CARD_BACK => 'Nepal Bar Council updated ID card (back)',
    ];

    protected $fillable = [
        'user_id',
        'training_name',
        'certificate_number',
        'organization',
        'issue_date_ad',
        'issue_date_bs',
    ];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::CERTIFICATE)->singleFile();
        $this->addMediaCollection(self::ID_CARD_FRONT)->singleFile();
        $this->addMediaCollection(self::ID_CARD_BACK)->singleFile();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function isCouncil(): bool
    {
        return $this->training_name === self::COUNCIL_NAME;
    }

    /** The council entry has its council, certificate number, certificate and both ID card sides. */
    public function isCompleteCouncil(): bool
    {
        if (! $this->isCouncil() || blank($this->organization) || blank($this->certificate_number)) {
            return false;
        }

        $collections = $this->media->pluck('collection_name');

        return collect(array_keys(self::COUNCIL_DOCUMENTS))->every(fn (string $c) => $collections->contains($c));
    }

    /** Certificate first, then the ID card sides. */
    public function allDocuments(): \Illuminate\Support\Collection
    {
        return collect(array_keys(self::COUNCIL_DOCUMENTS))->flatMap(fn (string $c) => $this->getMedia($c));
    }
}
