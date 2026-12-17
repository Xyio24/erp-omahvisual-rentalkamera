<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Monitoring Tim: rincian invoice hanya ditautkan bila pengguna berizin membuka invoice sewa (rentals.* = kasir/akuntan; Owner selalu).
        \Illuminate\Support\Facades\Gate::define('view-rental-detail', fn ($user) => $user->hasRole('kasir', 'akuntan'));

        // Di server, HTTPS ditangani reverse proxy (Nginx Proxy Manager) lalu diteruskan ke sini lewat HTTP.
        // Jika APP_URL memakai https, paksa semua link & aset memakai https.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
    }
}
