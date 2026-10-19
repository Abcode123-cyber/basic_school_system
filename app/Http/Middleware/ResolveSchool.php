<?php

namespace App\Http\Middleware;

use App\Models\School;
use App\Models\SchoolMembership;
use App\Support\CurrentSchool;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * Resolves the school from /schools/{slug}, then requires the signed-in user to hold an
 * active membership in it. Unknown schools and non-members get 404 so slugs cannot be probed.
 */
class ResolveSchool
{
    public function __construct(protected CurrentSchool $current) {}

    public function handle(Request $request, Closure $next)
    {
        $this->current->clear();
        $user = $request->user();
        $slug = $request->route('school');
        $slug = $slug instanceof School ? $slug->slug : (string) $slug;

        $school = School::withoutGlobalScopes()->where('slug', $slug)->first();
        abort_if(! $school || ! $user, 404);

        $membership = SchoolMembership::where('school_id', $school->id)->where('user_id', $user->id)->first();
        abort_if(! $membership, 404);

        if ($membership->status !== 'active' || $user->status !== 'active') {
            abort(403, 'Your access to this school is not active. Contact the school administrator.');
        }
        if ($school->status !== 'active') {
            abort(403, 'This school workspace is currently suspended.');
        }

        $permissions = $membership->permissionKeys();
        $this->current->set($school, $membership, $permissions);
        // Controllers receive route parameters positionally; the tenant is read from CurrentSchool instead.
        $request->route()->forgetParameter('school');
        URL::defaults(['school' => $school->slug]);
        view()->share('school', $school);
        view()->share('membership', $membership);

        return $next($request);
    }
}
