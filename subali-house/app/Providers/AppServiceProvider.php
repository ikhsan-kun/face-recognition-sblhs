<?php

namespace App\Providers;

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
        // Register custom middleware aliases
        $this->app->make(\Illuminate\Routing\Router::class)->aliasMiddleware('admin', \App\Http\Middleware\AdminMiddleware::class);
    }
}
