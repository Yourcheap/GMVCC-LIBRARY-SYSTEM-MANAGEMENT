<?php

namespace App\Providers;

use Illuminate\Support\Facades\Schema;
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
        /*
         * Prevent "Specified key was too long" errors on older
         * MySQL/MariaDB installations commonly used with XAMPP.
         */
        Schema::defaultStringLength(191);
    }
}
