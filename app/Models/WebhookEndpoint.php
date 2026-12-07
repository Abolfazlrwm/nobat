<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WebhookEndpoint extends Model
{
    public const EVENT_APPOINTMENT_CREATED = 'appointment.created';

    public const EVENT_APPOINTMENT_STATUS_CHANGED = 'appointment.status_changed';

    public const EVENT_APPOINTMENT_RESCHEDULED = 'appointment.rescheduled';

    public const EVENT_PAYMENT_CONFIRMED = 'payment.confirmed';

    /** Sent on demand from the dashboard to test an endpoint; not subscribable. */
    public const EVENT_PING = 'webhook.ping';

    public const EVENTS = [
        self::EVENT_APPOINTMENT_CREATED,
        self::EVENT_APPOINTMENT_STATUS_CHANGED,
        self::EVENT_APPOINTMENT_RESCHEDULED,
        self::EVENT_PAYMENT_CONFIRMED,
    ];

    protected $fillable = [
        'business_id',
        'url',
        'secret',
        'events',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'events' => 'array',
            'is_active' => 'boolean',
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
     * @return HasMany<WebhookDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    public function subscribesTo(string $event): bool
    {
        return in_array($event, $this->events ?? [], true);
    }

    /**
     * @param  Builder<WebhookEndpoint>  $query
     * @return Builder<WebhookEndpoint>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
