<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\ImportController;
use App\Models\School;
use App\Services\SchoolInsights;
use App\Support\Audit;
use Illuminate\Http\Request;

class UsageController extends PlatformController
{
    private const SORTS = ['name' => 'schools.name', 'students' => 'active_students_count', 'staff' => 'active_staff_count', 'created' => 'students_created', 'events' => 'events_count', 'signins' => 'signed_in_count', 'activity' => 'last_activity_at'];

    private function query(Request $request, $from, $to)
    {
        $between = fn ($q) => $q->whereBetween('created_at', [$from, $to]);
        $q = School::query()->withCount([
            'students as active_students_count' => fn ($s) => $s->where('status', 'active'),
            'staff as active_staff_count' => fn ($s) => $s->whereHas('currentEmployment', fn ($e) => $e->where('status', 'active')),
            'students as students_created' => $between,
            'allAuditLogs as events_count' => fn ($a) => $a->where('scope', 'school')->whereBetween('created_at', [$from, $to]),
            'importBatches as imports_count' => $between,
            'memberships as signed_in_count' => fn ($m) => $m->where('status', 'active')->whereHas('user', fn ($u) => $u->whereBetween('last_login_at', [$from, $to])),
            'memberships as members_count' => fn ($m) => $m->where('status', 'active'),
        ])->withMax(['allAuditLogs as last_activity_at' => fn ($a) => $a->where('scope', 'school')], 'created_at');
        if ($term = trim((string) $request->input('q'))) {
            $q->where(fn ($w) => $w->where('schools.name', 'like', '%'.addcslashes($term, '%_\\').'%')->orWhere('schools.code', 'like', '%'.addcslashes($term, '%_\\').'%'));
        }
        $sort = self::SORTS[$request->input('sort')] ?? 'schools.name';

        return $q->orderBy($sort, $request->input('dir') === 'desc' ? 'desc' : ($request->input('sort') ? 'asc' : 'asc'))->orderBy('schools.id');
    }

    public function index(Request $request, SchoolInsights $insights)
    {
        [$from, $to, $label] = $this->period($request);
        $schools = $this->query($request, $from, $to)->paginate(20)->withQueryString();
        $storage = $schools->getCollection()->mapWithKeys(fn ($s) => [$s->id => $insights->storageBytes($s)]);

        return view('platform.usage', compact('schools', 'storage', 'label', 'from', 'to'));
    }

    public function export(Request $request, SchoolInsights $insights)
    {
        [$from, $to] = $this->period($request);
        $q = $this->query($request, $from, $to);
        Audit::platform('platform.usage_exported', null, null, 'Usage report exported', ['from' => $from->toDateString(), 'to' => $to->toDateString()]);

        return response()->streamDownload(function () use ($q, $insights, $from, $to) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['School', 'Code', 'Status', 'Active students', 'Active staff', 'Active members', 'Students added in period', 'Audit events in period', 'Imports in period', 'Members last signed in during period', 'Last activity', 'Storage bytes', 'Period']);
            $q->chunk(200, function ($chunk) use ($out, $insights, $from, $to) {
                foreach ($chunk as $s) {
                    fputcsv($out, array_map([ImportController::class, 'safe'], array_map('strval', [$s->name, $s->code, $s->status, $s->active_students_count, $s->active_staff_count, $s->members_count,
                        $s->students_created, $s->events_count, $s->imports_count, $s->signed_in_count, $s->last_activity_at, $insights->storageBytes($s), $from->toDateString().' to '.$to->toDateString()])));
                }
            });
            fclose($out);
        }, 'usage-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
