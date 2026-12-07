<?php

namespace App\Providers;

use App\Services\Booking\SlotGenerator;
use App\Services\Payment\PaymentManager;
use App\Services\Sms\SmsManager;
use App\Support\Network\HostResolver;
use App\Support\Network\SystemHostResolver;
use App\View\Creators\SeoMetaCreator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SlotGenerator::class, function () {
            return new SlotGenerator(
                leadTimeMinutes: (int) config('nobat.booking.lead_time_minutes', 30),
                maxAdvanceDays: (int) config('nobat.booking.max_advance_days', 14),
            );
        });

        $this->app->bind(HostResolver::class, SystemHostResolver::class);
        $this->app->singleton(SmsManager::class);
        $this->app->singleton(PaymentManager::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Surface accidental N+1s loudly in development and tests instead
        // of letting them sail through as silent extra queries; production
        // keeps lazy loading so a rare miss degrades, never crashes.
        Model::preventLazyLoading(! $this->app->isProduction());

        // The demo/production deployment always sits behind a TLS terminator;
        // never emit http:// links from it (mixed content = blank page).
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Per-page SEO meta for the Inertia shell: resolves at render time,
        // i.e. after SetLocale has picked the visitor's language.
        View::creator('app', SeoMetaCreator::class);
    }
}
