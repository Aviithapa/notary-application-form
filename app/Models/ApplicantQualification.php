<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class ApplicantQualification extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const TRANSCRIPT = 'transcript';
    public const CHARACTER = 'character';
    /** Any other supporting files (optional). */
    public const DOCUMENTS = 'documents';

    /** Every qualification needs both of these. */
    public const REQUIRED_DOCUMENTS = [
        self::TRANSCRIPT => 'Transcript',
        self::CHARACTER => 'Character certificate',
    ];

    /**
     * Qualifications every applicant must enter (form slot => level stored on the record).
     * Further qualifications can be added on top of these.
     */
    public const REQUIRED_LEVELS = [
        'slc' => 'SLC / SEE',
        'plus_two' => 'Intermediate / +2',
        'bachelor' => 'Bachelor',
    ];

    /** Fields that must be filled on every qualification. */
    public const REQUIRED_FIELDS = ['university_name', 'level', 'passed_year', 'division', 'percentage'];

    protected $fillable = [
        'user_id',
        'university_name',
        'passed_year',
        'level',
        'division',
        'percentage',
    ];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::TRANSCRIPT)->singleFile();
        $this->addMediaCollection(self::CHARACTER)->singleFile();
        $this->addMediaCollection(self::DOCUMENTS);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** True if this record fills the given required level (also matches the Nepali label). */
    public function isLevel(string $level): bool
    {
        return in_array($this->level, [$level, __($level, [], 'np')], true);
    }

    public function isComplete(): bool
    {
        foreach (self::REQUIRED_FIELDS as $field) {
            if (blank($this->{$field})) {
                return false;
            }
        }

        $collections = $this->media->pluck('collection_name');

        return collect(array_keys(self::REQUIRED_DOCUMENTS))->every(fn (string $c) => $collections->contains($c));
    }

    /** Transcript, character certificate, then any other documents. */
    public function allDocuments(): Collection
    {
        return collect([self::TRANSCRIPT, self::CHARACTER, self::DOCUMENTS])
            ->flatMap(fn (string $collection) => $this->getMedia($collection));
    }

    /** SLC, +2 and Bachelor are all present, and every qualification is complete. */
    public static function setIsComplete(Collection $qualifications): bool
    {
        return collect(self::REQUIRED_LEVELS)->every(fn (string $level) => $qualifications->contains->isLevel($level))
            && $qualifications->every->isComplete();
    }
}
