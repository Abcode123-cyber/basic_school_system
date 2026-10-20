<?php

namespace App\Http\Controllers\Platform;

use App\Models\PlatformAnnouncement;
use App\Models\School;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AnnouncementController extends PlatformController
{
    public function index()
    {
        return view('platform.announcements.index', ['items' => PlatformAnnouncement::with(['creator', 'schools:id,name'])->latest('id')->paginate(20)]);
    }

    public function create()
    {
        return view('platform.announcements.form', ['item' => new PlatformAnnouncement, 'schools' => School::orderBy('name')->get(['id', 'name']), 'selected' => []]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'], 'body' => ['required', 'string', 'max:3000'],
            'severity' => ['required', Rule::in(['info', 'warning', 'critical'])], 'audience' => ['required', Rule::in(['all', 'selected'])],
            'school_ids' => ['nullable', 'array'], 'school_ids.*' => ['integer', 'exists:schools,id'],
            'starts_at' => ['nullable', 'date'], 'ends_at' => ['nullable', 'date', 'after:starts_at'],
        ]);
        if ($data['audience'] === 'selected' && empty($data['school_ids'])) {
            throw ValidationException::withMessages(['school_ids' => 'Choose at least one school, or send to all schools.']);
        }

        return $data;
    }

    private function save(PlatformAnnouncement $item, array $data): void
    {
        $item->fill(collect($data)->only(['title', 'body', 'severity', 'audience', 'starts_at', 'ends_at'])->all())->save();
        $item->schools()->sync($data['audience'] === 'selected' ? $data['school_ids'] : []);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $item = new PlatformAnnouncement(['status' => 'draft', 'created_by' => $request->user()->id]);
        $this->save($item, $data);
        Audit::platform('announcement.created', null, $item, "Announcement “{$item->title}” saved as draft", ['audience' => $item->audience]);

        return redirect()->route('platform.announcements.index')->with('status', 'Saved as a draft. Publish it when ready.');
    }

    public function edit(int $id)
    {
        $item = PlatformAnnouncement::with('schools')->findOrFail($id);

        return view('platform.announcements.form', ['item' => $item, 'schools' => School::orderBy('name')->get(['id', 'name']), 'selected' => $item->schools->pluck('id')->all()]);
    }

    public function update(Request $request, int $id)
    {
        $item = PlatformAnnouncement::findOrFail($id);
        abort_if($item->status === 'archived', 422, 'Archived announcements cannot be edited.');
        $data = $this->validated($request);
        $before = $item->only(['title', 'body', 'severity', 'audience']);
        $this->save($item, $data);
        Audit::platform('announcement.updated', null, $item, "Announcement “{$item->title}” edited", Audit::diff($before, $item->only(array_keys($before))));

        return redirect()->route('platform.announcements.index')->with('status', 'Announcement updated.'.($item->status === 'published' ? ' The change is live immediately.' : ''));
    }

    public function publish(int $id)
    {
        $item = PlatformAnnouncement::findOrFail($id);
        abort_unless($item->status === 'draft', 422, 'Only drafts can be published.');
        $item->forceFill(['status' => 'published', 'starts_at' => $item->starts_at ?? now()])->save();
        Audit::platform('announcement.published', null, $item, "Announcement “{$item->title}” published", ['audience' => $item->audience]);

        return back()->with('status', 'Published. It appears as a banner for the chosen schools while its time window is open.');
    }

    public function archive(int $id)
    {
        $item = PlatformAnnouncement::findOrFail($id);
        $item->forceFill(['status' => 'archived'])->save();
        Audit::platform('announcement.archived', null, $item, "Announcement “{$item->title}” archived");

        return back()->with('status', 'Announcement archived and removed from schools.');
    }
}
