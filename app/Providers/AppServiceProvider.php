<?php

namespace knet\Providers;

use Illuminate\Support\ServiceProvider;
use Laravel\Dusk\DuskServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        // Dietro un reverse proxy TLS (nginx-proxy-manager) gli URL generati
        // devono essere https. Lo deduciamo da APP_URL: se è https, forziamo
        // lo schema. Senza proxy e con APP_URL http, nulla cambia.
        if (stripos((string) config('app.url'), 'https://') === 0) {
            \URL::forceScheme('https');
        }
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        if ($this->app->environment('local', 'testing')) {
            $this->app->register(DuskServiceProvider::class);
        }
    }
}
