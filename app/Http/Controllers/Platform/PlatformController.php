<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\School;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

abstract class PlatformController extends Controller
{
    protected function schoolById(int $id): School
    {
        return School::findOrFail($id);
    }

    /** High-risk actions require the operator to re-enter their own password. */
    protected function confirmPassword(Request $request): void
    {
        $request->validate(['current_password' => ['required', 'string']], ['current_password.required' => 'Enter your own password to confirm this action.']);
        if (! Hash::check($request->input('current_password'), $request->user()->password)) {
            throw ValidationException::withMessages(['current_password' => 'That password is not correct.']);
        }
    }

    /** @return array{0:Carbon,1:Carbon,2:string} from, to, label */
    protected function period(Request $request): array
    {
        $to = $request->filled('to') ? Carbon::parse($request->input('to'))->endOfDay() : now();
        if ($request->filled('from')) {
            $from = Carbon::parse($request->input('from'))->startOfDay();
        } else {
            $days = in_array((int) $request->input('days'), [7, 30, 90, 365], true) ? (int) $request->input('days') : 30;
            $from = $to->copy()->subDays($days)->startOfDay();
        }
        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        return [$from, $to, $from->format('d M Y').' – '.$to->format('d M Y')];
    }
}
