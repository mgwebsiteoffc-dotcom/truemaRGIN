<?php

namespace App\Providers;

use App\Support\ApiPricing;
use App\Support\Competitors\PriceSources;
use App\Support\Competitors\QuickCommerceApiSource;
use App\Support\Competitors\SampleSource;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Live competitor prices need a paid API key. Without one every brand sees sample prices.
        $this->app->bind(PriceSources::class, function () {
            // The admin switch controls new API purchases, not existing dashboard access.
            $key = app(ApiPricing::class)->apiKey(false);

            return new PriceSources(new SampleSource, $key === '' ? null : new QuickCommerceApiSource($key));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
