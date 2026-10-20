<?php

namespace App\Http\Controllers\Platform;

use App\Models\AuditLog;
use App\Models\School;
use App\Models\SupportTicket;
use App\Models\SupportTicketEvent;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SupportController extends PlatformController
{
    public function index(Request $request)
    {
        $q = SupportTicket::with(['school:id,name,slug', 'assignee:id,name', 'reporter:id,name'])->latest('id');
        $status = $request->input('status', 'open_all');
        if ($status === 'open_all') {
            $q->whereIn('status', ['open', 'in_progress']);
        } elseif (array_key_exists($status, SupportTicket::STATUSES)) {
            $q->where('status', $status);
        }
        foreach (['priority' => SupportTicket::PRIORITIES, 'category' => SupportTicket::CATEGORIES] as $f => $set) {
            if (array_key_exists($request->input($f, ''), $set)) {
                $q->where($f, $request->input($f));
            }
        }
        if ($request->filled('school_id')) {
            $q->where('school_id', (int) $request->input('school_id'));
        }
        if ($request->input('assigned') === 'me') {
            $q->where('assigned_to', $request->user()->id);
        } elseif ($request->input('assigned') === 'none') {
            $q->whereNull('assigned_to');
        }
        if ($term = trim((string) $request->input('q'))) {
            $q->where(fn ($w) => $w->where('subject', 'like', '%'.addcslashes($term, '%_\\').'%')->orWhere('description', 'like', '%'.addcslashes($term, '%_\\').'%'));
        }

        return view('platform.support.index', [
            'tickets' => $q->paginate(20)->withQueryString(), 'schools' => School::orderBy('name')->get(['id', 'name']),
            'filtered' => $request->hasAny(['status', 'priority', 'category', 'school_id', 'assigned', 'q']),
        ]);
    }

    public function show(int $id)
    {
        $ticket = SupportTicket::with(['school', 'reporter', 'assignee', 'events.actor'])->findOrFail($id);

        return view('platform.support.show', [
            'ticket' => $ticket,
            'staff' => User::whereNotNull('platform_role')->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'recentAudit' => AuditLog::where('school_id', $ticket->school_id)->with('actor')->latest('id')->limit(10)->get(),
            'canAccess' => auth()->user()->platformCan('support.access'),
        ]);
    }

    public function reply(Request $request, int $id)
    {
        $ticket = SupportTicket::findOrFail($id);
        abort_if($ticket->status === 'closed', 422, 'This request is closed.');
        $data = $request->validate(['body' => ['required', 'string', 'max:4000'], 'kind' => ['required', Rule::in(['message', 'internal_note'])]]);
        $visible = $data['kind'] === 'message';
        SupportTicketEvent::create(['support_ticket_id' => $ticket->id, 'actor_id' => $request->user()->id, 'actor_side' => 'platform', 'type' => $data['kind'], 'visible_to_school' => $visible, 'body' => $data['body']]);
        if ($ticket->status === 'open' && $visible) {
            $ticket->forceFill(['status' => 'in_progress'])->save();
        }
        Audit::platform('support.ticket_'.($visible ? 'replied' : 'noted'), $ticket->school, $ticket, "Support request #{$ticket->id}: ".($visible ? 'reply sent to school' : 'internal note added'));

        return back()->with('status', $visible ? 'Reply sent. The school can see it.' : 'Internal note saved. The school cannot see it.');
    }

    public function update(Request $request, int $id)
    {
        $ticket = SupportTicket::findOrFail($id);
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(SupportTicket::STATUSES))], 'priority' => ['required', Rule::in(array_keys(SupportTicket::PRIORITIES))],
            'category' => ['required', Rule::in(array_keys(SupportTicket::CATEGORIES))],
            'assigned_to' => ['nullable', Rule::exists('users', 'id')->whereNotNull('platform_role')], 'resolution' => ['nullable', 'string', 'max:3000'],
        ]);
        if (in_array($data['status'], ['resolved', 'closed'], true) && blank($data['resolution'] ?? $ticket->resolution)) {
            throw ValidationException::withMessages(['resolution' => 'Record how this was resolved before resolving or closing it.']);
        }
        $before = $ticket->only(['status', 'priority', 'category', 'assigned_to']);
        $ticket->fill(['status' => $data['status'], 'priority' => $data['priority'], 'category' => $data['category'], 'assigned_to' => $data['assigned_to'] ?? null,
            'resolution' => $data['resolution'] ?? $ticket->resolution]);
        $ticket->resolved_at = in_array($data['status'], ['resolved', 'closed'], true) ? ($ticket->resolved_at ?? now()) : null;
        $ticket->save();
        $changes = Audit::diff($before, $ticket->only(array_keys($before)));
        foreach ($changes as $field => $c) {
            SupportTicketEvent::create(['support_ticket_id' => $ticket->id, 'actor_id' => $request->user()->id, 'actor_side' => 'platform', 'type' => $field === 'assigned_to' ? 'assignment' : 'status',
                'visible_to_school' => in_array($field, ['status'], true), 'body' => $field === 'assigned_to' ? 'Assigned to '.(User::find($c['to'])?->name ?? 'nobody') : ucfirst($field).': '.$c['from'].' → '.$c['to']]);
        }
        if ($changes) {
            Audit::platform('support.ticket_updated', $ticket->school, $ticket, "Support request #{$ticket->id} updated: ".implode(', ', array_keys($changes)), $changes);
        }

        return back()->with('status', $changes ? 'Request updated.' : 'No changes.');
    }
}
