<?php

namespace App\Http\Controllers\Platform;

use App\Models\AuditLog;
use App\Models\BackupRecord;
use App\Models\School;
use App\Models\SchoolStatusHistory;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Invitations;
use App\Services\PlatformSettings;
use App\Services\SchoolInsights;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class DashboardController extends PlatformController
{
    public function __invoke(Request $request, SchoolInsights $insights)
    {
        [$from, $to, $label] = $this->period($request);
        $user = $request->user();
        $statusCounts = School::query()->select('status', DB::raw('count(*) as n'))->groupBy('status')->pluck('n', 'status');

        $d = [
            'label' => $label, 'from' => $from, 'to' => $to, 'days' => $request->input('days'),
            'schoolsTotal' => (int) $statusCounts->sum(),
            'statusCounts' => $statusCounts,
            'incomplete' => School::where('status', 'active')->onboardingIncomplete()->count(),
            'users' => User::count(),
            'platformStaff' => User::whereNotNull('platform_role')->where('status', 'active')->count(),
            'activeUsers' => User::whereBetween('last_login_at', [$from, $to])->count(),
            'students' => DB::table('students')->where('status', 'active')->count(),
            'staff' => DB::table('staff_employments')->whereNotNull('current_marker')->where('status', 'active')->count(),
            'created' => School::whereBetween('created_at', [$from, $to])->count(),
            'activations' => SchoolStatusHistory::whereBetween('created_at', [$from, $to])->where('to_status', 'active')->whereNotNull('from_status')->count(),
            'suspensions' => SchoolStatusHistory::whereBetween('created_at', [$from, $to])->where('to_status', 'suspended')->count(),
            'attention' => $insights->attention(8),
            'storage' => $insights->totalStorageBytes(),
            'recent' => $user->platformCan('audit.view') ? AuditLog::platformScope()->with(['actor', 'school'])->latest('id')->limit(8)->get() : collect(),
            'warnings' => $this->warnings(),
            'openTickets' => $user->platformCan('support.manage') ? SupportTicket::whereIn('status', ['open', 'in_progress'])->count() : null,
        ];

        return view('platform.dashboard', $d);
    }

    /** Only conditions that were actually checked. */
    private function warnings(): array
    {
        $w = [];
        if (Invitations::mailerIsNotDelivering()) {
            $w[] = ['warn', 'Email is set to “'.config('mail.default').'”: invitations and password-reset emails are written to the log, not delivered.'];
        }
        if (app()->environment('production') && config('app.debug')) {
            $w[] = ['bad', 'APP_DEBUG is on in production. Turn it off.'];
        }
        $last = Schema::hasTable('backup_records') ? BackupRecord::where('status', 'success')->max('taken_at') : null;
        if (! $last) {
            $w[] = ['warn', 'No backup has been recorded. Record backups on the Health page so this can be verified.'];
        } elseif (Carbon::parse($last)->lt(now()->subDays(7))) {
            $w[] = ['warn', 'The last recorded successful backup is older than 7 days ('.Carbon::parse($last)->format('d M Y').').'];
        }
        if (Schema::hasTable('failed_jobs') && ($n = DB::table('failed_jobs')->count()) > 0) {
            $w[] = ['bad', "{$n} failed background job(s) are waiting in failed_jobs."];
        }
        if ($notice = app(PlatformSettings::class)->get('maintenance_notice')) {
            $w[] = ['info', 'A maintenance notice is currently shown to schools: “'.Str::limit($notice, 80).'”'];
        }

        return $w;
    }
}
