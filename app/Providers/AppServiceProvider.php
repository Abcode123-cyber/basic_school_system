<?php

namespace App\Providers;

use App\Models\User;
use App\Support\CurrentSchool;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CurrentSchool::class);
    }

    public function boot(): void
    {
        Schema::defaultStringLength(191);
        Paginator::defaultView('partials.pagination');

        // Every permission is a gate answered from the active school's membership.
        // Outside a school context (no tenant resolved) every permission is denied.
        foreach (array_keys(config('permissions.catalog')) as $permission) {
            Gate::define($permission, fn (User $user) => $user->status === 'active' && app(CurrentSchool::class)->has($permission));
        }
        Gate::define('platform', fn (User $user) => $user->is_platform_admin && $user->status === 'active');
    }
}
