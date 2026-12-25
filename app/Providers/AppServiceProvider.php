<?php

namespace App\Providers;

use App\Models\User;
use App\Shared\Services\BusinessContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(BusinessContext::class, fn () => new BusinessContext());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('super-admin', fn (User $user) => $user->is_super_admin);
    }
}
