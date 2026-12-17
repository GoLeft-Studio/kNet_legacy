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
        if (!$this->app->environment('local', 'testing')){
            if (stripos((string) config('app.url'), 'https://') === 0) {
                \URL::forceScheme('https');
            }
        }
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // Dusk è una dipendenza di SVILUPPO (`require-dev`): l'immagine Docker
        // è costruita con `composer install --no-dev`, quindi la classe non
        // esiste. Senza il controllo, con APP_ENV=local il boot muore con
        // "Class 'Laravel\Dusk\DuskServiceProvider' not found" (vedi
        // docker-compose.dev.yml, che monta il codice ma il vendor --no-dev).
        if ($this->app->environment('local', 'testing') && class_exists(DuskServiceProvider::class)) {
            $this->app->register(DuskServiceProvider::class);
        }
    }
}
