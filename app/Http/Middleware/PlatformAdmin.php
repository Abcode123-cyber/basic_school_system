<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Any active platform staff member (a user with a valid platform role). Individual permissions are checked per route. */
class PlatformAdmin
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user()?->isPlatformStaff(), 403);
        view()->share('platformUser', $request->user());

        return $next($request);
    }
}
