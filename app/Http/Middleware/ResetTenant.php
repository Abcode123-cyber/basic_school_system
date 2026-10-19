<?php

namespace App\Http\Middleware;

use App\Support\CurrentSchool;
use Closure;
use Illuminate\Http\Request;

class ResetTenant
{
    public function handle(Request $request, Closure $next)
    {
        app(CurrentSchool::class)->clear();

        return $next($request);
    }
}
