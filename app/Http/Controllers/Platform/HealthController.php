<?php

namespace App\Http\Controllers\Platform;

use App\Models\BackupRecord;
use App\Services\Invitations;
use App\Services\SchoolInsights;
use App\Support\Audit;
use Carbon\Carbon;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class HealthController extends PlatformController
{
    /** Each check is [name, status(ok|warn|bad|unknown), detail]. "unknown" means it cannot be verified from here. */
    private function checks(SchoolInsights $insights): array
    {
        $c = [];
        $c[] = ['Application', 'ok', 'Laravel '.Application::VERSION.' on PHP '.PHP_VERSION.' ('.app()->environment().')'];
        if (PHP_VERSION_ID < 80300) {
            $c[] = ['PHP version', 'bad', 'Laravel 13 needs PHP 8.3 or newer.'];
        }
        try {
            DB::select('select 1');
            $c[] = ['Database', 'ok', 'Connected ('.DB::getDriverName().')'];
        } catch (\Throwable) {
            $c[] = ['Database', 'bad', 'The database connection failed.'];
        }
        $c[] = ['Debug mode', config('app.debug') ? (app()->environment('production') ? 'bad' : 'warn') : 'ok', config('app.debug') ? 'APP_DEBUG is on'.(app()->environment('production') ? ' in production — turn it off.' : ' (acceptable locally).') : 'Off'];
        $probe = 'health/'.uniqid().'.tmp';
        try {
            Storage::disk('local')->put($probe, 'x');
            Storage::disk('local')->delete($probe);
            $c[] = ['Private storage', 'ok', 'Writable'];
        } catch (\Throwable) {
            $c[] = ['Private storage', 'bad', 'storage/app/private is not writable.'];
        }
        $free = @disk_free_space(storage_path());
        if ($free !== false) {
            $c[] = ['Disk space', $free < 500 * 1048576 ? 'warn' : 'ok', number_format($free / 1048576).' MB free where storage lives'];
        } else {
            $c[] = ['Disk space', 'unknown', 'The host does not report free space.'];
        }
        $c[] = ['Stored files', 'ok', $this->bytes($insights->totalStorageBytes()).' across all schools (measured from disk, cached up to 10 minutes)'];
        $mail = config('mail.default');
        $c[] = ['Email', Invitations::mailerIsNotDelivering() ? 'warn' : 'unknown', Invitations::mailerIsNotDelivering()
            ? "Mailer is “{$mail}”: nothing is delivered to recipients."
            : "Mailer is “{$mail}”. Delivery cannot be verified from here; send a real invitation to test."];
        $c[] = ['Queue', config('queue.default') === 'sync' ? 'ok' : 'unknown', 'Driver “'.config('queue.default').'”'.(config('queue.default') === 'sync' ? ' — work runs inside the request; no worker needed.' : '; worker status cannot be verified from here.')];
        if (Schema::hasTable('failed_jobs')) {
            $n = DB::table('failed_jobs')->count();
            $c[] = ['Failed jobs', $n ? 'bad' : 'ok', $n ? "{$n} failed job(s)." : 'None'];
        }
        $c[] = ['Scheduler / cron', 'unknown', 'The application does not need cron and records no heartbeat, so this cannot be verified.'];
        $last = BackupRecord::where('status', 'success')->max('taken_at');
        $c[] = ['Backups', ! $last ? 'warn' : (Carbon::parse($last)->lt(now()->subDays(7)) ? 'warn' : 'ok'),
            ! $last ? 'No successful backup has been recorded. This page cannot take backups; it only records ones you took.' : 'Last recorded successful backup: '.Carbon::parse($last)->format('d M Y H:i').' (recorded by a person; not independently verified).'];

        return $c;
    }

    private function bytes(int $b): string
    {
        return $b >= 1048576 ? round($b / 1048576, 1).' MB' : ($b >= 1024 ? round($b / 1024).' KB' : $b.' B');
    }

    /** Recent ERROR lines from today's log: exception class and a truncated, path-free message only. */
    private function recentErrors(): array
    {
        $file = storage_path('logs/laravel.log');
        if (! is_file($file) || ! is_readable($file)) {
            return [];
        }
        $size = filesize($file);
        $fh = fopen($file, 'r');
        fseek($fh, max(0, $size - 400000));
        $text = stream_get_contents($fh);
        fclose($fh);
        preg_match_all('/^\[(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\] \w+\.ERROR: (.{0,300})/m', $text, $m, PREG_SET_ORDER);
        $base = base_path();

        return collect($m)->reverse()->take(8)->map(fn ($x) => ['at' => $x[1], 'message' => Str::limit(str_replace($base, '…', preg_replace('/\s+/', ' ', $x[2])), 160)])->values()->all();
    }

    public function index(SchoolInsights $insights)
    {
        return view('platform.health', [
            'checks' => $this->checks($insights), 'recentErrors' => $this->recentErrors(),
            'backups' => BackupRecord::with('recorder')->latest('taken_at')->limit(15)->get(),
            'sampleStale' => null,
        ]);
    }

    public function recordBackup(Request $request)
    {
        $data = $request->validate([
            'taken_at' => ['required', 'date', 'before_or_equal:now'], 'kind' => ['required', 'in:database,files,full'], 'status' => ['required', 'in:success,failed'],
            'location' => ['nullable', 'string', 'max:190'], 'size_mb' => ['nullable', 'numeric', 'min:0'], 'note' => ['nullable', 'string', 'max:190'],
        ]);
        $rec = BackupRecord::create(['taken_at' => $data['taken_at'], 'kind' => $data['kind'], 'status' => $data['status'], 'location' => $data['location'] ?? null,
            'size_bytes' => isset($data['size_mb']) ? (int) round($data['size_mb'] * 1048576) : null, 'note' => $data['note'] ?? null, 'recorded_by' => $request->user()->id]);
        Audit::platform('platform.backup_recorded', null, $rec, "Backup recorded ({$rec->kind}, {$rec->status})", ['location' => $rec->location]);

        return back()->with('status', 'Backup recorded. This is a log entry made by you; it does not run or verify a backup.');
    }
}
