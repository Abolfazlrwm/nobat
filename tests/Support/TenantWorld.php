<?php

namespace Tests\Support;

use App\Models\Appointment;
use App\Models\Business;
use App\Models\DiscountCode;
use App\Models\WebhookDelivery;
use App\Support\Network\HostResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Two complete businesses and the isolation contract they are tested against.
 *
 * The contract says how every controller route stays inside one business
 * and lists the reads, writes and forged form fields the tests replay.
 */
final class TenantWorld
{
    /** Marker on every record of business A, the business each test acts for. */
    public const OWN_MARKER = 'alphamark';

    /** Marker on every record of business B. No response may ever contain it. */
    public const LEAK_MARKER = 'bravocanary';

    /** Customer phone of business B. No response may ever contain it either. */
    public const LEAK_PHONE = '09187770001';

    /**
     * How every controller route stays inside one business.
     *
     * RouteInventoryTest fails on a route that is missing here, so a new
     * endpoint cannot ship without a decision and a test. The categories:
     *
     * public         no record ids: a slug, a secret code or a signed link
     * public-scoped  public, but takes ids of a business's records (PublicIsolationTest)
     * account        acts on the signed-in account only, never on a record id
     * admin          platform administration, closed to managers (WriteIsolationTest)
     * read           page, export or API list (ReadIsolationTest)
     * write          changes the record named in its URL (WriteIsolationTest)
     * create         form that could carry another business's ids (WriteIsolationTest)
     */
    public const ROUTES = [
        // Public: the directory, a business page, the booking flow by secret code, payment, invoices and sign-in.
        'home' => 'public',
        'health' => 'public',
        'robots' => 'public',
        'sitemap' => 'public',
        'docs.page' => 'public',
        'docs.spec' => 'public',
        'locale.switch' => 'public',
        'legal.privacy' => 'public',
        'legal.terms' => 'public',
        'businesses.show' => 'public',
        'media.photo' => 'public',
        'bookings.show' => 'public',
        'bookings.ics' => 'public',
        'bookings.guest_cancel' => 'public',
        'bookings.reschedule' => 'public',
        'payments.callback' => 'public',
        'payments.initiate' => 'public',
        'invoices.show' => 'public',
        'invoices.pdf' => 'public',
        'register' => 'public',
        'POST register' => 'public',
        'login' => 'public',
        'POST login' => 'public',
        'otp.login' => 'public',
        'otp.request' => 'public',
        'otp.verify' => 'public',
        'password.request' => 'public',
        'password.email' => 'public',
        'password.reset' => 'public',
        'password.store' => 'public',
        'api.tokens.store' => 'public',
        // Public, but the request carries ids of a business's services, staff, codes or bookings.
        'businesses.slots' => 'public-scoped',
        'businesses.discount' => 'public-scoped',
        'bookings.store' => 'public-scoped',
        'waitlist.store' => 'public-scoped',
        'reviews.store' => 'public-scoped',
        // The signed-in account itself: profile, password, e-mail verification, own API tokens, sign-out.
        'api-tokens.store' => 'account',
        'profile.update' => 'account',
        'profile.destroy' => 'account',
        'password.update' => 'account',
        'verification.notice' => 'account',
        'verification.verify' => 'account',
        'verification.send' => 'account',
        'password.confirm' => 'account',
        'POST confirm-password' => 'account',
        'logout' => 'account',
        // Platform administration.
        'businesses.index' => 'admin',
        // Pages, exports and API lists.
        'dashboard' => 'read',
        'calendar.index' => 'read',
        'appointments.index' => 'read',
        'customers.index' => 'read',
        'customers.show' => 'read',
        'analytics.index' => 'read',
        'reports.index' => 'read',
        'reports.export' => 'read',
        'reviews.index' => 'read',
        'waitlist.index' => 'read',
        'discounts.index' => 'read',
        'services.index' => 'read',
        'staff.index' => 'read',
        'gallery.index' => 'read',
        'working-hours.index' => 'read',
        'business-profile.edit' => 'read',
        'webhooks.index' => 'read',
        'api-tokens.index' => 'read',
        'profile.edit' => 'read',
        'password.edit' => 'read',
        'profile.export' => 'read',
        'my.appointments' => 'read',
        'api.me.show' => 'read',
        'api.businesses.index' => 'read',
        'api.appointments.index' => 'read',
        // Changes to the record named in the URL.
        'appointments.propose' => 'write',
        'appointments.status' => 'write',
        'reviews.approve' => 'write',
        'reviews.reply' => 'write',
        'reviews.destroy' => 'write',
        'waitlist.notify' => 'write',
        'waitlist.cancel' => 'write',
        'waitlist.destroy' => 'write',
        'discounts.update' => 'write',
        'discounts.toggle' => 'write',
        'discounts.destroy' => 'write',
        'services.update' => 'write',
        'services.destroy' => 'write',
        'staff.update' => 'write',
        'staff.destroy' => 'write',
        'gallery.update' => 'write',
        'gallery.cover' => 'write',
        'gallery.destroy' => 'write',
        'working-hours.destroy' => 'write',
        'webhooks.toggle' => 'write',
        'webhooks.ping' => 'write',
        'webhooks.destroy' => 'write',
        'webhooks.redeliver' => 'write',
        'api-tokens.destroy' => 'write',
        'api.tokens.destroy' => 'write',
        'businesses.toggle' => 'write',
        'businesses.category' => 'write',
        // Forms that save records of the manager's business and could carry another business's ids.
        'business-profile.update' => 'create',
        'services.store' => 'create',
        'staff.store' => 'create',
        'discounts.store' => 'create',
        'working-hours.store' => 'create',
        'gallery.store' => 'create',
        'gallery.reorder' => 'create',
        'webhooks.store' => 'create',
    ];

    /**
     * Every read route as replayed by ReadIsolationTest: the route, who opens
     * it, extra query values, and whether the page must show business A data.
     */
    public const READS = [
        'dashboard' => ['dashboard', 'manager', [], true],
        'calendar' => ['calendar.index', 'manager', [], true],
        'appointments' => ['appointments.index', 'manager', [], true],
        'customers' => ['customers.index', 'manager', [], true],
        'customer profile' => ['customers.show', 'manager', [], true],
        'analytics' => ['analytics.index', 'manager', [], false],
        'reports' => ['reports.index', 'manager', [], false],
        'csv report' => ['reports.export', 'manager', [], true],
        'excel report' => ['reports.export', 'manager', ['format' => 'excel'], true],
        'reviews' => ['reviews.index', 'manager', [], true],
        'waitlist' => ['waitlist.index', 'manager', [], true],
        'discounts' => ['discounts.index', 'manager', [], true],
        'services' => ['services.index', 'manager', [], true],
        'staff' => ['staff.index', 'manager', [], true],
        'gallery' => ['gallery.index', 'manager', [], true],
        'working hours' => ['working-hours.index', 'manager', [], false],
        'business profile' => ['business-profile.edit', 'manager', [], true],
        'webhooks' => ['webhooks.index', 'manager', [], true],
        'api tokens' => ['api-tokens.index', 'manager', [], true],
        'profile' => ['profile.edit', 'manager', [], false],
        'password' => ['password.edit', 'manager', [], false],
        'personal data export' => ['profile.export', 'manager', [], true],
        'staff dashboard' => ['dashboard', 'staff', [], true],
        'staff calendar' => ['calendar.index', 'staff', [], true],
        'staff appointments' => ['appointments.index', 'staff', [], true],
        'customer bookings' => ['my.appointments', 'customer', [], true],
        'api profile' => ['api.me.show', 'api', [], false],
        'api businesses' => ['api.businesses.index', 'api', [], true],
        'api appointments' => ['api.appointments.index', 'api', [], true],
    ];

    /**
     * Every write route as replayed by WriteIsolationTest on a record of
     * business B: HTTP method, route parameter, and a payload that passes
     * validation, so that only authorization can refuse the request.
     */
    public const WRITES = [
        'appointments.propose' => ['patch', 'appointment', ['proposed_at' => null]],
        'appointments.status' => ['patch', 'appointment', ['status' => Appointment::STATUS_CONFIRMED]],
        'reviews.approve' => ['patch', 'review', []],
        'reviews.reply' => ['patch', 'review', ['reply' => 'alphamark reply']],
        'reviews.destroy' => ['delete', 'review', []],
        'waitlist.notify' => ['patch', 'waitlistEntry', []],
        'waitlist.cancel' => ['patch', 'waitlistEntry', []],
        'waitlist.destroy' => ['delete', 'waitlistEntry', []],
        'discounts.update' => ['put', 'discountCode', ['code' => 'ALPHAMARK20', 'type' => DiscountCode::TYPE_PERCENT, 'value' => 20, 'is_active' => true]],
        'discounts.toggle' => ['patch', 'discountCode', []],
        'discounts.destroy' => ['delete', 'discountCode', []],
        'services.update' => ['put', 'service', ['name' => 'alphamark service', 'duration_minutes' => 45, 'price' => 1000, 'is_active' => true]],
        'services.destroy' => ['delete', 'service', []],
        'staff.update' => ['put', 'staff', ['name' => 'alphamark staff', 'is_active' => true]],
        'staff.destroy' => ['delete', 'staff', []],
        'gallery.update' => ['put', 'photo', ['caption' => 'alphamark caption']],
        'gallery.cover' => ['patch', 'photo', []],
        'gallery.destroy' => ['delete', 'photo', []],
        'working-hours.destroy' => ['delete', 'workingHour', []],
        'webhooks.toggle' => ['patch', 'webhookEndpoint', []],
        'webhooks.ping' => ['post', 'webhookEndpoint', []],
        'webhooks.destroy' => ['delete', 'webhookEndpoint', []],
        'webhooks.redeliver' => ['post', 'webhookDelivery', []],
        'api-tokens.destroy' => ['delete', 'apiToken', []],
        'api.tokens.destroy' => ['delete', 'apiToken', []],
        'businesses.toggle' => ['patch', 'business', []],
        'businesses.category' => ['patch', 'business', ['category' => Business::CATEGORY_MEDICAL]],
    ];

    /** Every create form, sent by WriteIsolationTest with the id of business B forged in. */
    public const CREATES = [
        'business-profile.update',
        'services.store',
        'staff.store',
        'discounts.store',
        'working-hours.store',
        'gallery.store',
        'gallery.reorder',
        'webhooks.store',
    ];

    /** Every public route that takes ids of a business's records, replayed by PublicIsolationTest. */
    public const PUBLIC_SCOPED = [
        'businesses.slots',
        'businesses.discount',
        'bookings.store',
        'waitlist.store',
        'reviews.store',
    ];

    private function __construct(
        public readonly Tenant $mine,
        public readonly Tenant $other,
    ) {}

    /**
     * Business A (mine), the business each test acts for, and business B (other).
     */
    public static function build(): self
    {
        return new self(
            mine: Tenant::create(self::OWN_MARKER, '09121110001', markAccounts: false),
            other: Tenant::create(self::LEAK_MARKER, self::LEAK_PHONE, markAccounts: true),
        );
    }

    /**
     * The full body of a response: a page, JSON, a streamed CSV or a stored XLSX archive.
     */
    public static function body(TestResponse $response): string
    {
        $base = $response->baseResponse;

        if ($base instanceof StreamedResponse) {
            return (string) $response->streamedContent();
        }

        if ($base instanceof BinaryFileResponse) {
            return (string) file_get_contents($base->getFile()->getPathname());
        }

        return (string) $response->getContent();
    }

    /**
     * Fails with the surrounding text when a body contains anything of business B.
     */
    public static function assertNoLeak(string $body, string $context): void
    {
        $haystack = strtolower($body);

        foreach ([self::LEAK_MARKER, self::LEAK_PHONE] as $needle) {
            $position = strpos($haystack, $needle);

            if ($position !== false) {
                Assert::fail($context.' leaked data of business B: '.substr($body, max(0, $position - 120), 240));
            }
        }
    }

    /**
     * Fails when a page shows nothing of business A: then its leak check would prove nothing.
     */
    public static function assertShowsOwnData(string $body, string $context): void
    {
        Assert::assertTrue(
            str_contains(strtolower($body), self::OWN_MARKER),
            $context.' showed no data of business A, so its leak check would prove nothing.',
        );
    }

    /**
     * Every row a business owns, as raw column values, to prove a request left it untouched.
     *
     * @return array<string, mixed>
     */
    public static function footprint(Business $business): array
    {
        $business = Business::query()->findOrFail($business->id);

        return [
            'business' => $business->getAttributes(),
            'services' => self::rows($business->services()),
            'staff' => self::rows($business->staff()),
            'working_hours' => self::rows($business->workingHours()),
            'appointments' => self::rows($business->appointments()),
            'reviews' => self::rows($business->reviews()),
            'waitlist_entries' => self::rows($business->waitlistEntries()),
            'discount_codes' => self::rows($business->discountCodes()),
            'webhook_endpoints' => self::rows($business->webhookEndpoints()),
            'webhook_deliveries' => self::rows(WebhookDelivery::query()->whereIn('webhook_endpoint_id', $business->webhookEndpoints()->pluck('id'))),
            'photos' => self::rows($business->photos()),
            'api_tokens' => self::rows($business->owner->apiTokens()),
        ];
    }

    /**
     * The classified routes of one category, sorted.
     *
     * @return list<string>
     */
    public static function routesIn(string $category): array
    {
        return collect(self::ROUTES)
            ->filter(fn (string $kind): bool => $kind === $category)
            ->keys()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Resolves every webhook host to a public address, as the webhook form requires.
     */
    public static function fakePublicDns(): void
    {
        app()->instance(HostResolver::class, new class implements HostResolver
        {
            public function resolve(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
    }

    /**
     * A real JPEG from the demo seed, so an upload passes the image rules without GD.
     */
    public static function photoUpload(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            'photo.jpg',
            (string) file_get_contents(database_path('seeders/photos/pars-clinic/reception.jpg')),
        );
    }

    private static function rows(HasMany|Builder $query): array
    {
        return $query->orderBy('id')->get()->map(fn (Model $model): array => $model->getAttributes())->all();
    }
}
