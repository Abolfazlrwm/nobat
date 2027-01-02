<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property list<int>|null $staff_ids
 */
class Service extends Model
{
    protected $fillable = [
        'business_id',
        'name',
        'duration_minutes',
        'price',
        'is_active',
        'sort_order',
        'staff_ids',
    ];

    // Null keeps existing services open to the team. An empty list never broadens access.
    public function allowsStaff(Staff $staff): bool
    {
        return $this->business_id === $staff->business_id && $staff->is_active
            && ($this->staff_ids === null || in_array($staff->id, $this->staff_ids, true));
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'staff_ids' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Business, $this>
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
