<?php

namespace App\Providers;

use App\Models\PlatformAnnouncement;
use App\Models\User;
use App\Services\PlatformSettings;
use App\Support\CurrentSchool;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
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
        Gate::define('platform', fn (User $user) => $user->isPlatformStaff());

        // Platform-wide values every page can show (cached; safe before the settings table exists).
        View::composer('*', function ($view) {
            static $shared = null;
            if ($shared === null) {
                $settings = app(PlatformSettings::class);
                $shared = ['platformName' => $settings->get('platform_name'), 'maintenanceNotice' => $settings->get('maintenance_notice')];
            }
            $view->with($shared);
        });
        View::composer('layouts.app', function ($view) {
            $school = app(CurrentSchool::class)->school;
            $view->with('announcements', $school ? PlatformAnnouncement::liveFor($school->id)->orderByRaw("case severity when 'critical' then 0 when 'warning' then 1 else 2 end")->limit(3)->get() : collect());
        });
    }
}
