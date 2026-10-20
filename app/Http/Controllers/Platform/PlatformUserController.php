<?php

namespace App\Http\Controllers\Platform;

use App\Models\User;
use App\Services\Invitations;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PlatformUserController extends PlatformController
{
    public function index()
    {
        return view('platform.users', ['staff' => User::whereNotNull('platform_role')->orderBy('name')->get(), 'roles' => config('platform.roles'), 'me' => auth()->id()]);
    }

    private function ownersExcept(User $user): int
    {
        return User::where('platform_role', 'owner')->where('is_platform_admin', true)->where('status', 'active')->where('id', '!=', $user->id)->count();
    }

    public function store(Request $request)
    {
        $existing = User::where('email', (string) $request->input('email'))->first();
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'], 'name' => [$existing ? 'nullable' : 'required', 'string', 'max:150'],
            'role' => ['required', Rule::in(array_keys(config('platform.roles')))],
        ]);
        $this->confirmPassword($request);
        if ($existing && $existing->platform_role) {
            throw ValidationException::withMessages(['email' => 'That person is already platform staff. Change their role instead.']);
        }
        $user = $existing ?? tap(new User(['name' => $data['name'], 'email' => $data['email'], 'password' => Str::random(64)]))->save();
        $user->forceFill(['is_platform_admin' => true, 'platform_role' => $data['role']])->save();
        Audit::platform('platform.user_added', null, $user, "{$user->email} given platform role {$data['role']}", ['after' => ['platform_role' => $data['role']]]);
        $msg = '';
        if ($user->last_login_at === null) {
            try {
                app(Invitations::class)->send($user, null, 'invite');
                $msg = Invitations::mailerIsNotDelivering() ? ' Mail is set to “'.config('mail.default').'”, so the invitation went to the log, not the recipient.' : ' An invitation was emailed.';
            } catch (\Throwable $e) {
                $msg = ' The invitation email failed ('.class_basename($e).'); use "Send access link" once mail works.';
            }
        }

        return back()->with('status', "{$user->name} is now platform staff ({$data['role']}).{$msg}");
    }

    public function update(Request $request, int $id)
    {
        $user = User::whereNotNull('platform_role')->findOrFail($id);
        $data = $request->validate(['role' => ['required', Rule::in(array_keys(config('platform.roles')))]]);
        $this->confirmPassword($request);
        if ($user->id === $request->user()->id) {
            throw ValidationException::withMessages(['role' => 'You cannot change your own platform role.']);
        }
        if ($user->platform_role === 'owner' && $data['role'] !== 'owner' && $this->ownersExcept($user) === 0) {
            throw ValidationException::withMessages(['role' => 'The platform must keep at least one active owner.']);
        }
        $before = $user->platform_role;
        $user->forceFill(['platform_role' => $data['role']])->save();
        Audit::platform('platform.user_role_changed', null, $user, "{$user->email}: {$before} → {$data['role']}", ['before' => ['platform_role' => $before], 'after' => ['platform_role' => $data['role']]]);

        return back()->with('status', "{$user->name} is now {$data['role']}.");
    }

    /** Removes platform access only; the user's account and school memberships stay. */
    public function revoke(Request $request, int $id)
    {
        $user = User::whereNotNull('platform_role')->findOrFail($id);
        $request->validate(['reason' => ['required', 'string', 'min:5', 'max:250']]);
        $this->confirmPassword($request);
        if ($user->id === $request->user()->id) {
            throw ValidationException::withMessages(['reason' => 'You cannot revoke your own platform access.']);
        }
        if ($user->platform_role === 'owner' && $this->ownersExcept($user) === 0) {
            throw ValidationException::withMessages(['reason' => 'The platform must keep at least one active owner.']);
        }
        $before = $user->platform_role;
        $user->forceFill(['is_platform_admin' => false, 'platform_role' => null])->save();
        Audit::platform('platform.user_revoked', null, $user, "{$user->email} lost platform access", ['before' => ['platform_role' => $before], 'account_kept' => true], $request->input('reason'));

        return back()->with('status', "{$user->name} no longer has platform access. Their account was kept.");
    }

    public function sendLink(Request $request, int $id)
    {
        $user = User::whereNotNull('platform_role')->findOrFail($id);
        $request->validate(['reason' => ['required', 'string', 'min:5', 'max:250']]);
        $this->confirmPassword($request);
        try {
            app(Invitations::class)->send($user, null, 'recovery');
            $ok = true;
        } catch (\Throwable) {
            $ok = false;
        }
        Audit::platform('platform.user_recovery_link_sent', null, $user, "Access link sent to {$user->email}", [], $request->input('reason'), $ok ? 'success' : 'failed');

        return back()->with($ok ? 'status' : 'warning', $ok ? 'Access link sent to the person’s own email.'.(Invitations::mailerIsNotDelivering() ? ' (Mail is set to “'.config('mail.default').'”: written to the log only.)' : '') : 'The email could not be sent.');
    }
}
