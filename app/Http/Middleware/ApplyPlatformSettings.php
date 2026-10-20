<?php

namespace App\Http\Middleware;

use App\Services\PlatformSettings;
use Closure;
use Illuminate\Http\Request;

/** Applies the platform settings that are runtime configuration (session lifetime). Runs before the session starts. */
class ApplyPlatformSettings
{
    public function handle(Request $request, Closure $next)
    {
        config(['session.lifetime' => (int) app(PlatformSettings::class)->get('session_lifetime_minutes', 120)]);

        return $next($request);
    }
}
