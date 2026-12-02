<?php

namespace App\Providers;

use App\Services\SeguimientoService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SeguimientoService::class);
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();
        Route::resourceVerbs(['create' => 'nuevo', 'edit' => 'editar']);
        Carbon::setLocale(config('app.locale'));
        CarbonImmutable::setLocale(config('app.locale'));
    }
}
