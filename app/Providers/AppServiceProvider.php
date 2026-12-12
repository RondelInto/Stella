<?php

namespace App\Providers;

use App\Models\User;
use App\Services\HeaderAlerts;
use App\Support\Breadcrumbs;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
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
        $this->registerPermissionGates();

        // Pagination links styled with Bootstrap 5 instead of Tailwind.
        Paginator::useBootstrapFive();

        // Global header (components/app-header): breadcrumb trail and the alerts under the bell.
        View::composer('components.app-header', function ($view) {
            $view->with([
                'crumbs' => Breadcrumbs::forCurrentRoute(),
                'alerts' => Auth::check() ? app(HeaderAlerts::class)->for(Auth::user()) : collect(),
            ]);
        });
    }

    /**
     * Turn every permission in config/permissions.php into a Laravel Gate.
     * Example: config 'manage-users' => ['admin'] becomes Gate 'manage-users'.
     * Deactivated users never pass any gate.
     */
    private function registerPermissionGates(): void
    {
        foreach (array_keys(config('permissions', [])) as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }
    }
}
