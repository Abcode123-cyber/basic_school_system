<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\ImportController;
use App\Models\AuditLog;
use App\Models\School;
use App\Support\Audit;
use Carbon\Carbon;
use Illuminate\Http\Request;

class AuditController extends PlatformController
{
    private function query(Request $request)
    {
        $q = AuditLog::query()->with(['actor', 'school'])->latest('id');
        if (in_array($request->input('scope'), ['platform', 'school'], true)) {
            $q->where('scope', $request->input('scope'));
        }
        if ($request->filled('school_id')) {
            $q->where('school_id', (int) $request->input('school_id'));
        }
        if (in_array($request->input('outcome'), ['success', 'failed', 'denied'], true)) {
            $q->where('outcome', $request->input('outcome'));
        }
        if ($request->filled('action')) {
            $q->where('action', 'like', addcslashes($request->input('action'), '%_\\').'%');
        }
        if ($request->filled('from')) {
            $q->where('created_at', '>=', Carbon::parse($request->input('from'))->startOfDay());
        }
        if ($request->filled('to')) {
            $q->where('created_at', '<=', Carbon::parse($request->input('to'))->endOfDay());
        }
        if ($term = trim((string) $request->input('q'))) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $q->where(fn ($w) => $w->where('summary', 'like', $like)->orWhere('action', 'like', $like)->orWhere('reason', 'like', $like)->orWhere('request_id', 'like', $like)
                ->orWhereHas('actor', fn ($a) => $a->where('name', 'like', $like)->orWhere('email', 'like', $like)));
        }

        return $q;
    }

    public function index(Request $request)
    {
        return view('platform.audit', [
            'logs' => $this->query($request)->paginate(30)->withQueryString(),
            'schools' => School::orderBy('name')->get(['id', 'name']),
            'filtered' => $request->hasAny(['scope', 'school_id', 'outcome', 'action', 'from', 'to', 'q']),
        ]);
    }

    public function export(Request $request)
    {
        $q = $this->query($request);
        Audit::platform('platform.audit_exported', null, null, 'Audit log exported', $request->only(['scope', 'school_id', 'outcome', 'action', 'from', 'to']));

        return response()->streamDownload(function () use ($q) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Event id', 'When', 'Scope', 'Action', 'Outcome', 'Actor', 'Actor role', 'School', 'Target', 'Summary', 'Reason', 'Request id']);
            $q->reorder('id')->chunk(500, function ($chunk) use ($out) {
                foreach ($chunk as $l) {
                    fputcsv($out, array_map([ImportController::class, 'safe'], array_map('strval', [$l->id, $l->created_at, $l->scope, $l->action, $l->outcome, $l->actor?->email, $l->actor_role, $l->school?->name, $l->target_type.'#'.$l->target_id, $l->summary, $l->reason, $l->request_id])));
                }
            });
            fclose($out);
        }, 'audit-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
