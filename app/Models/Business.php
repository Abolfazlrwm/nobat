<?php

namespace App\Models;

use App\Rules\IranianPhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class Business extends Model
{
    public const CATEGORY_MEDICAL = 'medical';

    public const CATEGORY_BEAUTY = 'beauty';

    public const CATEGORY_SPORT = 'sport';

    public const CATEGORY_EDUCATION = 'education';

    public const CATEGORY_SERVICES = 'services';

    public const CATEGORY_OTHER = 'other';

    public const CATEGORIES = [
        self::CATEGORY_MEDICAL,
        self::CATEGORY_BEAUTY,
        self::CATEGORY_SPORT,
        self::CATEGORY_EDUCATION,
        self::CATEGORY_SERVICES,
        self::CATEGORY_OTHER,
    ];

    /** Cache key of the public directory (HomeController). */
    public const DIRECTORY_CACHE_KEY = 'nobat.directory';

    /** Cache key of the sitemap's business list (SeoController). */
    public const SITEMAP_CACHE_KEY = 'nobat.sitemap';

    protected $fillable = [
        'owner_id',
        'name',
        'slug',
        'description',
        'category',
        'phone',
        'address',
        'is_active',
        'payment_required',
        'payment_deadline_minutes',
        'brand_color',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'payment_required' => 'boolean',
        ];
    }

    /**
     * The directory and the sitemap are cached copies of business rows, so
     * whatever saves or deletes a business makes them stale: the operator's
     * command, the super admin's toggles and the owner's own profile form.
     */
    protected static function booted(): void
    {
        $forgetPublicLists = function (): void {
            Cache::forget(self::DIRECTORY_CACHE_KEY);
            Cache::forget(self::SITEMAP_CACHE_KEY);
        };

        static::saved($forgetPublicLists);
        static::deleted($forgetPublicLists);
    }

    /**
     * Rules for the details customers see on the booking page and in the
     * directory. The owner edits them in the panel and the operator enters
     * them when creating a business, so both validate them the same way.
     *
     * @return array<string, list<mixed>>
     */
    public static function detailRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', new IranianPhoneNumber],
            'address' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * Category label translated through the "business_categories.*" lang
     * keys, falling back to the raw value.
     */
    public function localizedCategoryLabel(): string
    {
        if ($this->category === null) {
            return '';
        }

        $key = "business_categories.{$this->category}";

        if (trans()->has($key)) {
            return __($key);
        }

        return $this->category;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return HasMany<Service, $this>
     */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    /**
     * @return HasMany<Service, $this>
     */
    public function activeServices(): HasMany
    {
        return $this->hasMany(Service::class)->where('is_active', true)->orderBy('sort_order');
    }

    /**
     * @return HasMany<Staff, $this>
     */
    public function staff(): HasMany
    {
        return $this->hasMany(Staff::class);
    }

    /**
     * @return HasMany<Staff, $this>
     */
    public function activeStaff(): HasMany
    {
        return $this->hasMany(Staff::class)->where('is_active', true);
    }

    /**
     * @return HasMany<WorkingHour, $this>
     */
    public function workingHours(): HasMany
    {
        return $this->hasMany(WorkingHour::class);
    }

    /**
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * @return HasMany<Review, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /**
     * @return HasMany<Review, $this>
     */
    public function approvedReviews(): HasMany
    {
        return $this->hasMany(Review::class)
            ->where('is_approved', true)
            ->orderByDesc('created_at');
    }

    /**
     * @return HasMany<DiscountCode, $this>
     */
    public function discountCodes(): HasMany
    {
        return $this->hasMany(DiscountCode::class);
    }

    /**
     * @return HasMany<WaitlistEntry, $this>
     */
    public function waitlistEntries(): HasMany
    {
        return $this->hasMany(WaitlistEntry::class);
    }

    /**
     * @return HasMany<WebhookEndpoint, $this>
     */
    public function webhookEndpoints(): HasMany
    {
        return $this->hasMany(WebhookEndpoint::class);
    }

    /**
     * @return HasMany<BusinessPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(BusinessPhoto::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Only business-wide hours are public; personal shifts are not opening hours.
     *
     * @return list<array{weekday: int, start: string, end: string}>
     */
    public function publicHours(): array
    {
        return $this->workingHours()->whereNull('staff_id')
            ->orderBy('weekday')->orderBy('starts_at')->get()
            ->map(fn (WorkingHour $hour) => [
                'weekday' => (int) $hour->weekday,
                'start' => $hour->starts_at->format('H:i'),
                'end' => $hour->ends_at->format('H:i'),
            ])->values()->all();
    }

    public function coverPhoto(): ?BusinessPhoto
    {
        return $this->photos()->where('is_cover', true)->first() ?? $this->photos()->first();
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function isManagedBy(User $user): bool
    {
        return $this->owner_id === $user->id;
    }
}
