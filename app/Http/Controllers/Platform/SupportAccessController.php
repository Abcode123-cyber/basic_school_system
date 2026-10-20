<?php

namespace App\Http\Controllers\Platform;

use App\Models\SupportAccessGrant;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Time-limited, purpose-bound, read-only inspection of one school. Never impersonates a school user. */
class SupportAccessController extends PlatformController
{
    public function store(Request $request, int $id)
    {
        $school = $this->schoolById($id);
        $data = $request->validate([
            'purpose' => ['required', 'string', 'min:10', 'max:250'],
            'minutes' => ['required', Rule::in([30, 60, 120, 240])],
            'support_ticket_id' => ['nullable', Rule::exists('support_tickets', 'id')->where('school_id', $school->id)],
        ], ['purpose.min' => 'State why you need to look inside this school (at least 10 characters).']);
        $this->confirmPassword($request);
        $grant = SupportAccessGrant::create(['school_id' => $school->id, 'user_id' => $request->user()->id, 'purpose' => $data['purpose'], 'support_ticket_id' => $data['support_ticket_id'] ?? null,
            'expires_at' => now()->addMinutes((int) $data['minutes'])]);
        Audit::platform('support.session_started', $school, $grant, "Read-only support session opened on {$school->name} for {$data['minutes']} minutes", ['grant_id' => $grant->id, 'ticket_id' => $grant->support_ticket_id], $data['purpose']);

        return redirect()->route('dashboard', $school->slug)->with('status', 'Read-only support session started. It ends automatically at '.$grant->expires_at->format('H:i').'.');
    }

    public function revoke(Request $request, int $grantId)
    {
        $grant = SupportAccessGrant::with('school')->findOrFail($grantId);
        abort_unless($grant->user_id === $request->user()->id || $request->user()->platform_role === 'owner', 403);
        if ($grant->isActive()) {
            $grant->forceFill(['revoked_at' => now()])->save();
            Audit::platform('support.session_ended', $grant->school, $grant, "Support session on {$grant->school->name} ended early", ['grant_id' => $grant->id]);
        }

        return redirect()->route('platform.schools.show', $grant->school_id)->with('status', 'Support session ended.');
    }
}
