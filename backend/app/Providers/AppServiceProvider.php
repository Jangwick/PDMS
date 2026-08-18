<?php

namespace App\Providers;

use App\Models\PersonalAccessToken;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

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
        // Use our custom PersonalAccessToken model that caches
        // token and user lookups to avoid remote DB queries
        // on every authenticated request.
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
    }
}
