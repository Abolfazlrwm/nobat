<?php

use App\Http\Controllers\Dashboard\AnalyticsController;
use App\Http\Controllers\Dashboard\ApiTokenController;
use App\Http\Controllers\Dashboard\AppointmentController;
use App\Http\Controllers\Dashboard\AppointmentStatusController;
use App\Http\Controllers\Dashboard\CalendarController;
use App\Http\Controllers\Dashboard\CustomerController;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Dashboard\ReportController;
use App\Http\Controllers\Dashboard\ReviewController as DashboardReviewController;
use App\Http\Controllers\Dashboard\WaitlistController as DashboardWaitlistController;
use App\Http\Controllers\Dashboard\WebhookController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Management\BusinessAdminController;
use App\Http\Controllers\Management\BusinessProfileController;
use App\Http\Controllers\Management\DiscountController as ManagementDiscountController;
use App\Http\Controllers\Management\GalleryController;
use App\Http\Controllers\Management\ServiceController;
use App\Http\Controllers\Management\StaffController;
use App\Http\Controllers\Management\WorkingHourController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\My\AppointmentsController;
use App\Http\Controllers\PublicApi\BookingController;
use App\Http\Controllers\PublicApi\BusinessController;
use App\Http\Controllers\PublicApi\DiscountController;
use App\Http\Controllers\PublicApi\DocsController;
use App\Http\Controllers\PublicApi\HomeController;
use App\Http\Controllers\PublicApi\InvoiceController;
use App\Http\Controllers\PublicApi\PaymentController;
use App\Http\Controllers\PublicApi\ReviewController;
use App\Http\Controllers\PublicApi\SeoController;
use App\Http\Controllers\PublicApi\SlotController;
use App\Http\Controllers\PublicApi\WaitlistController;
use App\Models\Business;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public booking area
|--------------------------------------------------------------------------
*/

Route::get('/', [HomeController::class, 'index'])->name('home');

// Machine-readable diagnostics for uptime monitors — proves the product is
// alive (database, storage, scheduler heartbeat), not just PHP. Render's
// healthCheckPath points here too.
Route::get('health', HealthController::class)->name('health');

// Crawler entry points — the static public/robots.txt was retired so the
// sitemap pointer always carries the live APP_URL.
Route::get('robots.txt', [SeoController::class, 'robots'])->name('robots');
Route::get('sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');

// API contract — one OpenAPI structure, two faces: a rendered reference
// page for humans and the raw JSON for client generators.
Route::get('docs', [DocsController::class, 'page'])->name('docs.page');
Route::get('docs/openapi.json', [DocsController::class, 'spec'])->name('docs.spec');

Route::post('locale', [LocaleController::class, 'switch'])->name('locale.switch');

// Legal documents — a real product carries its own privacy policy and terms.
Route::get('privacy', [LegalController::class, 'privacy'])->name('legal.privacy');
Route::get('terms', [LegalController::class, 'terms'])->name('legal.terms');

Route::get('b/{business:slug}', [BusinessController::class, 'show'])->name('businesses.show');

Route::get('media/gallery/{photo}', [MediaController::class, 'show'])
    ->name('media.photo')
    ->middleware('throttle:media');

Route::get('b/{business:slug}/slots', [SlotController::class, 'index'])
    ->name('businesses.slots')
    ->middleware('throttle:slots');

Route::post('b/{business:slug}/bookings', [BookingController::class, 'store'])
    ->name('bookings.store')
    ->middleware('throttle:booking');

Route::get('bookings/{code}', [BookingController::class, 'show'])
    ->name('bookings.show')
    ->middleware('throttle:booking-show');

Route::get('bookings/{code}/ics', [BookingController::class, 'ics'])
    ->name('bookings.ics')
    ->middleware('throttle:booking-ics');

Route::post('bookings/{code}/cancel', [BookingController::class, 'guestCancel'])
    ->name('bookings.guest_cancel')
    ->middleware('throttle:guest-cancel');

Route::patch('bookings/{code}/reschedule', [BookingController::class, 'reschedule'])
    ->name('bookings.reschedule')
    ->middleware('throttle:reschedule');

Route::post('b/{business:slug}/reviews', [ReviewController::class, 'store'])
    ->name('reviews.store')
    ->middleware('throttle:review');

Route::get('b/{business:slug}/discount', [DiscountController::class, 'check'])
    ->name('businesses.discount')
    ->middleware('throttle:discount-check');

Route::post('b/{business:slug}/waitlist', [WaitlistController::class, 'store'])
    ->name('waitlist.store')
    ->middleware('throttle:waitlist');

/*
|--------------------------------------------------------------------------
| Online payment
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| My bookings — the signed-in customer's own history
|--------------------------------------------------------------------------
*/

Route::get('my/appointments', [AppointmentsController::class, 'index'])
    ->middleware('auth')
    ->name('my.appointments');

// The callback re-checks every forged Authority against the database and,
// for in-flight payments, against the live gateway — keep brute-forced
// authority codes from turning into a query/gateway amplifier.
Route::get('payments/callback', [PaymentController::class, 'callback'])
    ->name('payments.callback')
    ->middleware('throttle:payment-callback');

Route::get('payments/{appointment:code}/pay', [PaymentController::class, 'initiate'])
    ->name('payments.initiate')
    ->middleware('throttle:payment-initiate');

Route::get('invoices/{invoice:number}', [InvoiceController::class, 'show'])->name('invoices.show');

Route::get('invoices/{invoice:number}/pdf', [InvoiceController::class, 'pdf'])
    ->name('invoices.pdf')
    ->middleware('throttle:invoice-pdf');

/*
|--------------------------------------------------------------------------
| Dashboard (managers, staff and super-admins)
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('calendar', [CalendarController::class, 'index'])->name('calendar.index');

    Route::patch('appointments/{appointment}/proposal', [AppointmentController::class, 'propose'])->name('appointments.propose');
    Route::get('appointments', [AppointmentController::class, 'index'])->name('appointments.index');
    Route::patch('appointments/{appointment}/status', [AppointmentStatusController::class, 'update'])
        ->name('appointments.status');

    Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('customers/{phone}', [CustomerController::class, 'show'])
        ->where('phone', '[0-9]{10,15}')
        ->name('customers.show');

    Route::get('analytics', [AnalyticsController::class, 'index'])->name('analytics.index');

    Route::get('api-tokens', [ApiTokenController::class, 'index'])->name('api-tokens.index');
    Route::post('api-tokens', [ApiTokenController::class, 'store'])->name('api-tokens.store');
    Route::delete('api-tokens/{apiToken}', [ApiTokenController::class, 'destroy'])->name('api-tokens.destroy');

    Route::get('webhooks', [WebhookController::class, 'index'])->name('webhooks.index');
    Route::post('webhooks', [WebhookController::class, 'store'])->name('webhooks.store');
    Route::patch('webhooks/{webhookEndpoint}/toggle', [WebhookController::class, 'toggle'])->name('webhooks.toggle');
    Route::post('webhooks/{webhookEndpoint}/ping', [WebhookController::class, 'ping'])
        ->name('webhooks.ping')
        ->middleware('throttle:webhook-ping');
    Route::delete('webhooks/{webhookEndpoint}', [WebhookController::class, 'destroy'])->name('webhooks.destroy');
    Route::post('webhooks/deliveries/{webhookDelivery}/redeliver', [WebhookController::class, 'redeliver'])->name('webhooks.redeliver');

    Route::get('reviews', [DashboardReviewController::class, 'index'])->name('reviews.index');
    Route::patch('reviews/{review}/approve', [DashboardReviewController::class, 'approve'])->name('reviews.approve');
    Route::patch('reviews/{review}/reply', [DashboardReviewController::class, 'reply'])->name('reviews.reply');
    Route::delete('reviews/{review}', [DashboardReviewController::class, 'destroy'])->name('reviews.destroy');

    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/export', [ReportController::class, 'export'])->name('reports.export');

    Route::get('waitlist', [DashboardWaitlistController::class, 'index'])->name('waitlist.index');
    Route::patch('waitlist/{waitlistEntry}/notify', [DashboardWaitlistController::class, 'notify'])->name('waitlist.notify');
    Route::patch('waitlist/{waitlistEntry}/cancel', [DashboardWaitlistController::class, 'cancel'])->name('waitlist.cancel');
    Route::delete('waitlist/{waitlistEntry}', [DashboardWaitlistController::class, 'destroy'])->name('waitlist.destroy');

    Route::get('discounts', [ManagementDiscountController::class, 'index'])->name('discounts.index');
    Route::post('discounts', [ManagementDiscountController::class, 'store'])->name('discounts.store');
    Route::put('discounts/{discountCode}', [ManagementDiscountController::class, 'update'])->name('discounts.update');
    Route::patch('discounts/{discountCode}/toggle', [ManagementDiscountController::class, 'toggle'])->name('discounts.toggle');
    Route::delete('discounts/{discountCode}', [ManagementDiscountController::class, 'destroy'])->name('discounts.destroy');

    Route::get('business-profile', [BusinessProfileController::class, 'edit'])->name('business-profile.edit');
    Route::patch('business-profile', [BusinessProfileController::class, 'update'])->name('business-profile.update');

    Route::get('services', [ServiceController::class, 'index'])->name('services.index');
    Route::post('services', [ServiceController::class, 'store'])->name('services.store');
    Route::put('services/{service}', [ServiceController::class, 'update'])->name('services.update');
    Route::delete('services/{service}', [ServiceController::class, 'destroy'])->name('services.destroy');

    Route::get('staff', [StaffController::class, 'index'])->name('staff.index');
    Route::post('staff', [StaffController::class, 'store'])->name('staff.store');
    Route::put('staff/{staff}', [StaffController::class, 'update'])->name('staff.update');
    Route::delete('staff/{staff}', [StaffController::class, 'destroy'])->name('staff.destroy');

    Route::get('gallery', [GalleryController::class, 'index'])->name('gallery.index');
    Route::post('gallery', [GalleryController::class, 'store'])->name('gallery.store');
    Route::patch('gallery/reorder', [GalleryController::class, 'reorder'])->name('gallery.reorder');
    Route::put('gallery/{photo}', [GalleryController::class, 'update'])->name('gallery.update');
    Route::patch('gallery/{photo}/cover', [GalleryController::class, 'cover'])->name('gallery.cover');
    Route::delete('gallery/{photo}', [GalleryController::class, 'destroy'])->name('gallery.destroy');

    Route::get('working-hours', [WorkingHourController::class, 'index'])->name('working-hours.index');
    Route::post('working-hours', [WorkingHourController::class, 'store'])->name('working-hours.store');
    Route::delete('working-hours/{workingHour}', [WorkingHourController::class, 'destroy'])
        ->name('working-hours.destroy');

    Route::get('businesses', [BusinessAdminController::class, 'index'])
        ->name('businesses.index')
        ->middleware('can:administer,'.Business::class);
    Route::patch('businesses/{business}/toggle', [BusinessAdminController::class, 'toggle'])
        ->name('businesses.toggle')
        ->middleware('can:administer,'.Business::class);
    Route::patch('businesses/{business}/category', [BusinessAdminController::class, 'setCategory'])
        ->name('businesses.category')
        ->middleware('can:administer,'.Business::class);
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
