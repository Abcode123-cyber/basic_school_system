<?php

namespace App\Http\Middleware;

use App\Support\Audit;
use Closure;
use Illuminate\Http\Request;

/** Route guard: `pcan:schools.edit`. Refusals are recorded in the platform audit log. */
class PlatformPermission
{
    public function handle(Request $request, Closure $next, string $permission)
    {
        $user = $request->user();
        if (! $user?->platformCan($permission)) {
            if ($user) {
                Audit::platform('platform.access_denied', null, null, "Denied {$permission}: {$request->method()} /{$request->path()}", ['permission' => $permission], null, 'denied');
            }
            abort(403, 'Your platform role does not include this action.');
        }

        return $next($request);
    }
}
