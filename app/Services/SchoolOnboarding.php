<?php

namespace App\Services;

use App\Models\School;
use App\Models\SchoolOnboardingStep;
use App\Models\User;

class SchoolOnboarding
{
    public function __construct(protected Invitations $invitations, protected SchoolProvisioner $provisioner) {}

    /**
     * Send the setup invitation and record the outcome on the onboarding step.
     * Returns [bool delivered_to_mailer, string message]. The school is never rolled back because mail failed.
     */
    public function deliverInvitation(School $school, User $admin, string $purpose = 'invite'): array
    {
        try {
            $this->invitations->send($admin, $school, $purpose);
        } catch (\Throwable $e) {
            $msg = 'Email could not be sent ('.class_basename($e).'). Fix the mail settings and retry.';
            $this->provisioner->step($school, 'invitation_sent', 'failed', $msg);

            return [false, $msg];
        }
        $note = Invitations::mailerIsNotDelivering() ? 'Mailer is “'.config('mail.default').'” — the link was written to the log, not delivered to the recipient.' : 'Invitation emailed.';
        $this->provisioner->step($school, 'invitation_sent', 'done', $note);

        return [true, $note];
    }

    /** Steps in display order with their stored state (missing steps show as pending). */
    public function steps(School $school): array
    {
        $stored = SchoolOnboardingStep::where('school_id', $school->id)->get()->keyBy('step');

        return collect(SchoolOnboardingStep::STEPS)->map(fn ($label, $key) => [
            'key' => $key, 'label' => $label, 'status' => $stored[$key]->status ?? 'pending', 'message' => $stored[$key]->message ?? null, 'at' => $stored[$key]->completed_at ?? null,
        ])->values()->all();
    }
}
