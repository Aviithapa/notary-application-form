<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedFields;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Service extends Model implements HasMedia
{
    use HasLocalizedFields, InteractsWithMedia;

    /** Payment QR / bank details image applicants pay with (falls back to config('payment')). */
    public const PAYMENT_QR = 'payment_qr';

    /** Purpose key => English label (translated in the views). */
    public const PURPOSES = [
        'new_license' => 'New notary licence',
        'renewal' => 'Licence renewal',
        'examination' => 'Examination',
        'training' => 'Training',
        'certificate' => 'Certificate / recommendation',
        'other' => 'Other',
    ];

    /** Icons the admin can pick for a service card (Bootstrap Icons). */
    public const ICONS = [
        'bi-briefcase', 'bi-award', 'bi-arrow-repeat', 'bi-pencil-square', 'bi-journal-text',
        'bi-patch-check', 'bi-file-earmark-text', 'bi-mortarboard', 'bi-bank', 'bi-person-badge',
    ];

    protected $fillable = [
        'name',
        'name_np',
        'description',
        'description_np',
        'purpose',
        'icon',
        'is_fee_based',
        'fee_amount',
        'payment_details',
        'payment_details_np',
        'requires_exam',
        'requires_application_form',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_fee_based' => 'boolean',
        'fee_amount' => 'decimal:2',
        'requires_exam' => 'boolean',
        'requires_application_form' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::PAYMENT_QR)->singleFile();
    }

    /** URL of the QR image to pay this service's fee: its own upload, or the council default. */
    public function paymentQrUrl(): string
    {
        $media = $this->getFirstMedia(self::PAYMENT_QR);

        return $media ? route('lookup.media', $media) : asset(config('payment.qr_image'));
    }

    /**
     * Payment instructions as lines: the service's own (in the current language when given),
     * otherwise the council's default bank account.
     *
     * @return string[]
     */
    public function paymentLines(): array
    {
        $own = $this->localized('payment_details');
        if (filled($own)) {
            return array_values(array_filter(array_map('trim', preg_split('/\R/', $own))));
        }

        return [
            __('Bank') . ': ' . config('payment.bank'),
            __('Account name') . ': ' . config('payment.account_name'),
            __('Account number') . ': ' . config('payment.account_number'),
        ];
    }

    public function exams()
    {
        return $this->hasMany(Exam::class);
    }

    public function applications()
    {
        return $this->hasManyThrough(ExamApplication::class, Exam::class);
    }

    public function purposeLabel(): string
    {
        return __(self::PURPOSES[$this->purpose] ?? $this->purpose);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }
}
