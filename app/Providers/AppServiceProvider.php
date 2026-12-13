<?php

namespace App\Providers;

use App\Services\Igdb\IgdbClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(IgdbClient::class, fn () => new IgdbClient(
            clientId: (string) config('services.igdb.client_id'),
            clientSecret: (string) config('services.igdb.client_secret'),
            tokenUrl: (string) config('services.igdb.token_url'),
            baseUrl: (string) config('services.igdb.base_url'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();
    }

    /**
     * Límites de la API: general, búsqueda en IGDB (gasta la cuota de IGDB) y acceso.
     * Los invitados se agrupan por IP; para eso hay que confiar en el proxy de Nuxt (TRUSTED_PROXIES).
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(120)
            ->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('igdb-search', fn (Request $request): Limit => Limit::perMinute(20)
            ->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(5)
            ->by(Str::transliterate(Str::lower($request->string('email')).'|'.$request->ip())));

        RateLimiter::for('register', fn (Request $request): Limit => Limit::perHour(10)
            ->by($request->ip()));
    }
}
