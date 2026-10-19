<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class HomeController extends Controller
{
    /** Sends a signed-in user to their school, the chooser, or the platform area. */
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $memberships = $user->memberships()->where('status', 'active')
            ->whereHas('school', fn ($q) => $q->where('status', 'active'))->with('school')->get();

        if ($memberships->count() === 1 && ! $user->is_platform_admin) {
            return redirect()->route('dashboard', $memberships->first()->school->slug);
        }
        if ($memberships->isEmpty() && $user->is_platform_admin) {
            return redirect()->route('platform.schools.index');
        }

        return view('dashboard.choose-school', ['memberships' => $memberships]);
    }
}
