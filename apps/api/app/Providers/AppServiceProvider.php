<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Os pedidos chegam todos do serviço Astro (mesmo IP), por isso o limite é por restaurante.
        RateLimiter::for('public-api', function (Request $request) {
            return Limit::perMinute(1200)->by('site:'.$request->route('host'));
        });
    }
}
