<?php

namespace App\Http\Middleware;

use App\Models\School;
use App\Models\SchoolMembership;
use App\Models\SchoolSlugRedirect;
use App\Models\SupportAccessGrant;
use App\Support\Audit;
use App\Support\CurrentSchool;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Resolves the school from /schools/{slug}, then requires either
 *  (a) an active membership in it and a school whose lifecycle state allows normal use, or
 *  (b) an unexpired, purpose-bound, read-only support grant held by platform staff.
 * Unknown schools and non-members get 404 so slugs cannot be probed.
 */
class ResolveSchool
{
    /** Route-name patterns a read-only support session may never open (files, exports, imports, downloads). */
    private const SUPPORT_BLOCKED = ['*.files', '*.download', 'export.*', 'imports.*', 'access.*', 'settings.edit', 'settings.update', 'audit.*', 'custom-fields.*'];

    public function __construct(protected CurrentSchool $current) {}

    public function handle(Request $request, Closure $next)
    {
        $this->current->clear();
        $user = $request->user();
        $slug = $request->route('school');
        $slug = $slug instanceof School ? $slug->slug : (string) $slug;
        abort_unless($user, 404);

        $school = School::withoutGlobalScopes()->where('slug', $slug)->first();
        if (! $school) {
            // A renamed school keeps working at its old address for people who are allowed in.
            $redirect = SchoolSlugRedirect::where('old_slug', $slug)->first();
            if ($redirect && in_array($request->method(), ['GET', 'HEAD'], true) && $new = School::withoutGlobalScopes()->find($redirect->school_id)) {
                $path = preg_replace('#^schools/'.preg_quote($slug, '#').'#', 'schools/'.$new->slug, $request->path());

                return redirect('/'.$path.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 301);
            }
            abort(404);
        }

        $membership = SchoolMembership::where('school_id', $school->id)->where('user_id', $user->id)->first();
        $supportGrant = null;

        if (! $membership || $membership->status === 'removed') {
            $supportGrant = $this->supportGrant($user, $school);
            abort_unless($supportGrant, 404);
            $this->guardSupportRequest($request, $supportGrant);
            $permissions = config('platform.support_access_permissions');
            $membership = new SchoolMembership;
        } else {
            if ($membership->status !== 'active' || $user->status !== 'active') {
                abort(403, 'Your access to this school is not active. Contact the school administrator.');
            }
            if ($school->status !== 'active') {
                abort(403, match ($school->status) {
                    'pending_setup' => 'This school workspace is still being set up. You will be able to sign in once it has been activated.',
                    'archived' => 'This school workspace has been archived. Contact platform support if you need it restored.',
                    default => 'This school workspace is currently suspended. Contact platform support.',
                });
            }
            $permissions = $membership->permissionKeys();
        }

        $this->current->set($school, $membership, $permissions);
        // Controllers receive route parameters positionally; the tenant is read from CurrentSchool instead.
        $request->route()->forgetParameter('school');
        URL::defaults(['school' => $school->slug]);
        view()->share('school', $school);
        view()->share('membership', $membership);
        view()->share('supportGrant', $supportGrant);

        return $next($request);
    }

    private function supportGrant($user, School $school): ?SupportAccessGrant
    {
        if (! $user->isPlatformStaff() || ! $user->platformCan('support.access')) {
            return null;
        }

        return SupportAccessGrant::where('user_id', $user->id)->where('school_id', $school->id)->whereNull('revoked_at')->where('expires_at', '>', now())->latest('id')->first();
    }

    private function guardSupportRequest(Request $request, SupportAccessGrant $grant): void
    {
        abort_unless(in_array($request->method(), ['GET', 'HEAD'], true), 403, 'A support session is read-only.');
        $name = $request->route()->getName();
        abort_if($name && collect(self::SUPPORT_BLOCKED)->contains(fn ($p) => Str::is($p, $name)), 403, 'This area is not available in a support session.');
        // Visible audit trail: one entry per grant per 15 minutes of use.
        if (Cache::add("support-grant-used.{$grant->id}", true, 900)) {
            Audit::platform('support.session_used', $grant->school, $grant, "Support session used on {$grant->school->name}", ['grant_id' => $grant->id, 'purpose' => $grant->purpose]);
        }
    }
}
