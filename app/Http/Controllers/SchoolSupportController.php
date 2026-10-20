<?php

namespace App\Http\Controllers;

use App\Models\SupportTicket;
use App\Models\SupportTicketEvent;
use App\Services\PlatformSettings;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** School side of the support desk: any active member can ask for help; internal notes are never shown. */
class SchoolSupportController extends Controller
{
    private function visible()
    {
        $q = SupportTicket::where('school_id', $this->school()->id);

        return auth()->user()->can('school.settings') ? $q : $q->where('reported_by', auth()->id());
    }

    public function index()
    {
        $settings = app(PlatformSettings::class);

        return view('support.index', [
            'tickets' => $this->visible()->latest('id')->paginate(15),
            'contact' => ['email' => $settings->get('support_email'), 'phone' => $settings->get('support_phone')],
        ]);
    }

    public function create()
    {
        return view('support.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:150'], 'description' => ['required', 'string', 'max:4000'],
            'category' => ['required', Rule::in(array_keys(SupportTicket::CATEGORIES))], 'priority' => ['required', Rule::in(['low', 'normal', 'high'])],
        ]);
        $ticket = SupportTicket::create($data + ['school_id' => $this->school()->id, 'reported_by' => $request->user()->id, 'status' => 'open']);
        SupportTicketEvent::create(['support_ticket_id' => $ticket->id, 'actor_id' => $request->user()->id, 'actor_side' => 'school', 'type' => 'created', 'visible_to_school' => true, 'body' => $data['description']]);
        Audit::log('support.request_created', $ticket, "Support request “{$ticket->subject}” raised");

        return redirect()->route('help.show', $ticket->id)->with('status', 'Your request was sent to platform support.');
    }

    public function show(int $id)
    {
        $ticket = $this->visible()->with(['events' => fn ($q) => $q->where('visible_to_school', true)->with('actor:id,name'), 'assignee:id,name'])->findOrFail($id);

        return view('support.show', ['ticket' => $ticket]);
    }

    public function reply(Request $request, int $id)
    {
        $ticket = $this->visible()->findOrFail($id);
        abort_if($ticket->status === 'closed', 422, 'This request is closed. Raise a new one.');
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);
        SupportTicketEvent::create(['support_ticket_id' => $ticket->id, 'actor_id' => $request->user()->id, 'actor_side' => 'school', 'type' => 'message', 'visible_to_school' => true, 'body' => $data['body']]);
        if ($ticket->status === 'resolved') {
            $ticket->forceFill(['status' => 'open', 'resolved_at' => null])->save();
        }

        return back()->with('status', 'Message sent.');
    }
}
