<?php

namespace Tests\Support;

use App\Models\ApiToken;
use App\Models\Appointment;
use App\Models\Business;
use App\Models\BusinessPhoto;
use App\Models\DiscountCode;
use App\Models\Review;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Models\WorkingHour;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * One business with a record of every kind its people can see or change.
 *
 * Names, codes and URLs carry the tenant's marker, so a response that
 * contains the marker of another tenant proves that data crossed businesses.
 */
final class Tenant
{
    private function __construct(
        public readonly string $marker,
        public readonly string $customerPhone,
        public readonly User $owner,
        public readonly User $staffUser,
        public readonly User $customer,
        public readonly Business $business,
        public readonly Service $service,
        public readonly Staff $staff,
        public readonly WorkingHour $workingHour,
        public readonly Appointment $completed,
        public readonly Appointment $confirmed,
        public readonly Appointment $pending,
        public readonly Review $review,
        public readonly WaitlistEntry $waitlistEntry,
        public readonly DiscountCode $discountCode,
        public readonly WebhookEndpoint $webhookEndpoint,
        public readonly WebhookDelivery $webhookDelivery,
        public readonly BusinessPhoto $photo,
        public readonly ApiToken $apiToken,
        public readonly string $plainApiToken,
    ) {}

    /**
     * Builds the business, its owner, staff member and customer, and one record of every kind.
     *
     * Account names and e-mails carry the marker only when $markAccounts is
     * true: the acting user's own name is in the shared props of every page
     * and would make the "shows its own data" check pass on any page.
     */
    public static function create(string $marker, string $customerPhone, bool $markAccounts): self
    {
        $label = strtoupper($marker);
        $identity = fn (string $role): array => $markAccounts
            ? ['name' => $label.' '.$role, 'email' => strtolower($role).'@'.$marker.'.test']
            : [];

        $owner = self::account(User::ROLE_MANAGER, $identity('Owner'));
        $staffUser = self::account(User::ROLE_STAFF, $identity('Staff'));
        $customer = self::account(User::ROLE_CUSTOMER, $identity('Customer') + ['phone' => $customerPhone]);

        $business = $owner->ownedBusinesses()->create([
            'name' => $label.' Clinic',
            'slug' => $marker.'-'.Str::lower(Str::random(6)),
            'phone' => '0210000'.random_int(1000, 9999),
            'is_active' => true,
        ]);

        $service = $business->services()->create([
            'name' => $label.' Service',
            'duration_minutes' => 30,
            'price' => 400_000,
            'is_active' => true,
        ]);

        $staff = $business->staff()->create([
            'user_id' => $staffUser->id,
            'name' => $label.' Staff',
            'is_active' => true,
        ]);

        $workingHour = $business->workingHours()->create([
            'staff_id' => null,
            'weekday' => WorkingHour::SATURDAY,
            'starts_at' => '09:00',
            'ends_at' => '17:00',
        ]);

        // Yesterday, today and tomorrow fall inside every default window of
        // the dashboard, the calendar, the reports, analytics and exports.
        $today = CarbonImmutable::today();
        $appointment = fn (CarbonImmutable $day, string $status): Appointment => $business->appointments()->create([
            'code' => (string) Str::ulid(),
            'service_id' => $service->id,
            'staff_id' => $staff->id,
            'user_id' => $customer->id,
            'customer_name' => $label.' Customer',
            'customer_phone' => $customerPhone,
            'starts_at' => $day->setTime(10, 0),
            'ends_at' => $day->setTime(10, 30),
            'status' => $status,
        ]);

        $completed = $appointment($today->subDay(), Appointment::STATUS_COMPLETED);
        $confirmed = $appointment($today, Appointment::STATUS_CONFIRMED);
        $pending = $appointment($today->addDay(), Appointment::STATUS_PENDING);

        $review = $business->reviews()->create([
            'appointment_id' => $completed->id,
            'customer_name' => $label.' Reviewer',
            'rating' => 5,
            'comment' => $label.' review',
            'is_approved' => false,
        ]);

        $waitlistEntry = $business->waitlistEntries()->create([
            'service_id' => $service->id,
            'staff_id' => $staff->id,
            'desired_date' => $today->addDays(2)->format('Y-m-d'),
            'customer_name' => $label.' Waiting',
            'customer_phone' => $customerPhone,
            'status' => WaitlistEntry::STATUS_WAITING,
        ]);

        $discountCode = $business->discountCodes()->create([
            'code' => $label.'10',
            'type' => DiscountCode::TYPE_PERCENT,
            'value' => 10,
            'is_active' => true,
        ]);

        $webhookEndpoint = $business->webhookEndpoints()->create([
            'url' => 'https://hooks.example.test/'.$marker,
            'secret' => 'whsec_'.Str::random(24),
            'events' => [WebhookEndpoint::EVENT_APPOINTMENT_CREATED],
        ]);

        $webhookDelivery = $webhookEndpoint->deliveries()->create([
            'event' => WebhookEndpoint::EVENT_APPOINTMENT_CREATED,
            'payload' => ['event' => WebhookEndpoint::EVENT_APPOINTMENT_CREATED, 'data' => ['customer_name' => $label.' Customer']],
            'status' => WebhookDelivery::STATUS_FAILED,
            'attempts' => WebhookDelivery::MAX_ATTEMPTS,
        ]);

        $photo = $business->photos()->create([
            'path' => 'gallery/'.$business->slug.'/'.$marker.'.jpg',
            'caption' => $label.' photo',
            'is_cover' => true,
            'sort_order' => 1,
        ]);

        $plainApiToken = Str::random(60);
        $apiToken = $owner->apiTokens()->create([
            'name' => $label.' token',
            'token_hash' => hash('sha256', $plainApiToken),
        ]);

        return new self(
            marker: $marker,
            customerPhone: $customerPhone,
            owner: $owner,
            staffUser: $staffUser,
            customer: $customer,
            business: $business,
            service: $service,
            staff: $staff,
            workingHour: $workingHour,
            completed: $completed,
            confirmed: $confirmed,
            pending: $pending,
            review: $review,
            waitlistEntry: $waitlistEntry,
            discountCode: $discountCode,
            webhookEndpoint: $webhookEndpoint,
            webhookDelivery: $webhookDelivery,
            photo: $photo,
            apiToken: $apiToken,
            plainApiToken: $plainApiToken,
        );
    }

    /**
     * The record a write route targets, by the name of its route parameter.
     */
    public function record(string $parameter): Model
    {
        return match ($parameter) {
            'apiToken' => $this->apiToken,
            'appointment' => $this->pending,
            'business' => $this->business,
            'discountCode' => $this->discountCode,
            'photo' => $this->photo,
            'review' => $this->review,
            'service' => $this->service,
            'staff' => $this->staff,
            'waitlistEntry' => $this->waitlistEntry,
            'webhookDelivery' => $this->webhookDelivery,
            'webhookEndpoint' => $this->webhookEndpoint,
            'workingHour' => $this->workingHour,
            default => throw new InvalidArgumentException('The tenant has no record for the route parameter '.$parameter.'.'),
        };
    }

    private static function account(string $role, array $attributes): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole($role);

        return $user;
    }
}
