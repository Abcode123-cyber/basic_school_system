<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class AuditController extends Controller
{
    public function index(Request $request)
    {
        $q = $this->school()->auditLogs()->with('actor')->latest('id');
        if ($request->filled('action')) {
            $q->where('action', 'like', $request->string('action')->toString().'%');
        }
        if ($term = trim((string) $request->input('q'))) {
            $q->where(fn ($w) => $w->where('summary', 'like', "%{$term}%")->orWhere('action', 'like', "%{$term}%"));
        }
        $groups = $this->school()->auditLogs()->selectRaw("substr(action, 1, instr(action, '.') - 1) as grp")->distinct()->pluck('grp')->filter()->sort()->values();

        return view('audit.index', ['logs' => $q->paginate(25)->withQueryString(), 'groups' => $groups]);
    }
}
