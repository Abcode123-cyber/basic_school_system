<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\ImportController;
use App\Models\AuditLog;
use App\Models\School;
use App\Models\SchoolMembership;
use App\Models\SchoolSlugRedirect;
use App\Models\SupportAccessGrant;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\SchoolInsights;
use App\Services\SchoolLifecycle;
use App\Services\SchoolOnboarding;
use App\Services\SchoolProvisioner;
use App\Support\Audit;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SchoolController extends PlatformController
{
    private const SORTS = ['name' => 'schools.name', 'created' => 'schools.created_at', 'status' => 'schools.status', 'students' => 'active_students_count', 'activity' => 'last_activity_at'];

    private function directoryQuery(Request $request)
    {
        $q = School::query()->with(['primaryMembership.user'])
            ->withCount([
                'students as active_students_count' => fn ($s) => $s->where('status', 'active'),
                'staff as active_staff_count' => fn ($s) => $s->whereHas('currentEmployment', fn ($e) => $e->where('status', 'active')),
            ])
            ->withMax('allAuditLogs as last_activity_at', 'created_at');

        if ($term = trim((string) $request->input('q'))) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $q->where(fn ($w) => $w->where('schools.name', 'like', $like)->orWhere('schools.code', 'like', $like)->orWhere('schools.slug', 'like', $like)
                ->orWhere('schools.email', 'like', $like)->orWhere('schools.phone', 'like', $like)->orWhere('schools.city', 'like', $like));
        }
        if (array_key_exists($request->input('status', ''), SchoolLifecycle::LABELS)) {
            $q->where('schools.status', $request->input('status'));
        }
        if (array_key_exists($request->input('type', ''), config('platform.school_types'))) {
            $q->where('schools.school_type', $request->input('type'));
        }
        if ($request->filled('created_from')) {
            $q->where('schools.created_at', '>=', Carbon::parse($request->input('created_from'))->startOfDay());
        }
        if ($request->filled('created_to')) {
            $q->where('schools.created_at', '<=', Carbon::parse($request->input('created_to'))->endOfDay());
        }
        match ($request->input('onboarding')) {
            'complete' => $q->onboardingComplete(),
            'incomplete' => $q->onboardingIncomplete(),
            default => null,
        };
        $sort = self::SORTS[$request->input('sort')] ?? 'schools.created_at';
        $dir = $request->input('dir') === 'asc' ? 'asc' : (($request->input('sort') ?? null) === null ? 'desc' : 'desc');
        if ($request->input('dir') === 'asc') {
            $dir = 'asc';
        }

        return $q->orderBy($sort, $dir)->orderBy('schools.id');
    }

    public function index(Request $request)
    {
        return view('platform.schools.index', [
            'schools' => $this->directoryQuery($request)->paginate(20)->withQueryString(),
            'filtered' => $request->hasAny(['q', 'status', 'type', 'created_from', 'created_to', 'onboarding']),
        ]);
    }

    public function export(Request $request)
    {
        $withContacts = $request->boolean('include_contacts');
        $query = $this->directoryQuery($request);
        Audit::platform('platform.schools_exported', null, null, 'School directory exported', ['filters' => $request->only(['q', 'status', 'type', 'onboarding']), 'include_contacts' => $withContacts]);
        $headers = ['Name', 'Code', 'Slug', 'Type', 'Status', 'City', 'State', 'Created', 'Active students', 'Active staff', 'Last activity']
            + ($withContacts ? [11 => 'Contact email', 12 => 'Contact phone'] : []);

        return response()->streamDownload(function () use ($query, $headers, $withContacts) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_values($headers));
            $query->chunk(200, function ($chunk) use ($out, $withContacts) {
                foreach ($chunk as $s) {
                    $row = [$s->name, $s->code, $s->slug, config('platform.school_types')[$s->school_type] ?? '', $s->status, $s->city, $s->state, $s->created_at->toDateString(),
                        $s->active_students_count, $s->active_staff_count, $s->last_activity_at];
                    if ($withContacts) {
                        array_push($row, $s->email, $s->phone);
                    }
                    fputcsv($out, array_map([ImportController::class, 'safe'], array_map('strval', $row)));
                }
            });
            fclose($out);
        }, 'schools-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /* ---------------- Create / onboarding ---------------- */

    public function create()
    {
        return view('platform.schools.create', ['submissionId' => (string) Str::uuid()]);
    }

    public function store(Request $request, SchoolProvisioner $provisioner, SchoolOnboarding $onboarding)
    {
        $data = $request->validate([
            'submission_id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:150'],
            'short_name' => ['nullable', 'string', 'max:60'],
            'slug' => $this->slugRules(),
            'code' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/', 'unique:schools,code'],
            'school_type' => ['required', Rule::in(array_keys(config('platform.school_types')))],
            'education_levels' => ['nullable', 'array'],
            'education_levels.*' => [Rule::in(config('platform.education_levels'))],
            'city' => ['nullable', 'string', 'max:100'], 'state' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:190'], 'phone' => ['nullable', 'string', 'max:40'],
            'admin_name' => ['required', 'string', 'max:150'],
            'admin_email' => ['required', 'email', 'max:190'],
            'activate_now' => ['nullable', 'boolean'],
        ]);

        // Repeated submissions (double click, browser retry) must not create a second school.
        if (! Cache::add('school-create.'.$data['submission_id'], true, 600)) {
            return redirect()->route('platform.schools.index')->with('warning', 'That form was already submitted. Check the directory before creating the school again.');
        }

        try {
            $existing = User::where('email', $data['admin_email'])->first();
            $school = DB::transaction(function () use ($data, $existing, $provisioner, $request) {
                // A brand-new account gets an unusable random password; the person sets their own through the invitation link.
                $admin = $existing ?? tap(new User(['name' => $data['admin_name'], 'email' => $data['admin_email'], 'password' => Str::random(64)]))->save();

                return $provisioner->create($data + ['status' => $request->boolean('activate_now') ? 'active' : 'pending_setup'], $admin, $request->user());
            });
        } catch (\Throwable $e) {
            Cache::forget('school-create.'.$data['submission_id']);
            throw $e;
        }

        $admin = User::where('email', $data['admin_email'])->first();
        if ($admin->last_login_at === null) {
            [$ok, $msg] = $onboarding->deliverInvitation($school, $admin);
        } else {
            $provisioner->step($school, 'invitation_sent', 'done', 'Existing account that has already signed in; no invitation needed.');
            [$ok, $msg] = [true, 'The administrator already has an account.'];
        }

        return redirect()->route('platform.schools.show', $school->id)->with($ok ? 'status' : 'warning', "{$school->name} was created ({$school->code}). {$msg}");
    }

    public function retryInvitation(Request $request, int $id, SchoolOnboarding $onboarding)
    {
        $school = $this->schoolById($id);
        $admin = $school->primaryMembership?->user;
        abort_unless($admin, 422, 'This school has no primary administrator.');
        [$ok, $msg] = $onboarding->deliverInvitation($school, $admin);
        Audit::platform('school.invitation_resent', $school, null, "Invitation resent to {$admin->email}", [], null, $ok ? 'success' : 'failed');

        return back()->with($ok ? 'status' : 'warning', $msg);
    }

    /* ---------------- Details ---------------- */

    public function show(Request $request, int $id, SchoolInsights $insights, SchoolOnboarding $onboarding)
    {
        $school = School::with(['primaryMembership.user'])->findOrFail($id);
        [$from, $to, $label] = $this->period($request);
        $checks = $insights->onboardingChecks($school);
        $members = SchoolMembership::withoutGlobalScopes()->where('school_id', $school->id)->where('status', '!=', 'removed')->with(['user', 'roles'])->get()->sortBy(fn ($m) => strtolower($m->user->name))->values();
        $otherSchools = SchoolMembership::withoutGlobalScopes()->whereIn('user_id', $members->pluck('user_id'))->where('school_id', '!=', $school->id)->where('status', 'active')
            ->with('school:id,name')->get()->groupBy('user_id');
        $viewer = $request->user();

        return view('platform.schools.show', [
            'school' => $school, 'stats' => $insights->stats($school), 'checks' => $checks, 'onboardingState' => $insights->onboardingState($checks),
            'steps' => $onboarding->steps($school), 'usage' => $insights->usage($school, $from, $to), 'label' => $label, 'storage' => $insights->storageBytes($school),
            'members' => $members, 'otherSchools' => $otherSchools, 'roles' => $school->roles()->orderBy('name')->get(),
            'history' => $school->statusHistory()->with('actor')->get(),
            'schoolActivity' => $school->auditLogs()->with('actor')->latest('id')->limit(15)->get(),
            'platformAudit' => $viewer->platformCan('audit.view') ? AuditLog::platformScope()->where('school_id', $school->id)->with('actor')->latest('id')->limit(20)->get() : null,
            'tickets' => $viewer->platformCan('support.manage') ? SupportTicket::where('school_id', $school->id)->latest('id')->limit(10)->get() : null,
            'grants' => SupportAccessGrant::where('school_id', $school->id)->with('user')->latest('id')->limit(8)->get(),
            'actions' => SchoolLifecycle::actionsFor($school),
            'currentSession' => $school->currentSession(), 'currentTerm' => $school->currentTerm(),
            'sessions' => $school->sessions()->with('terms')->orderByDesc('starts_on')->get(),
            'classes' => $school->classes()->withCount('arms')->orderBy('sort_order')->get(),
            'guardianLimit' => $school->guardianLimit(),
        ]);
    }

    /* ---------------- Edit ---------------- */

    private function slugRules(?School $school = null): array
    {
        return ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::notIn(['platform', 'new', 'up', 'login', 'logout']),
            Rule::unique('schools', 'slug')->ignore($school?->id),
            fn ($attr, $value, $fail) => $value && SchoolSlugRedirect::where('old_slug', $value)->when($school, fn ($q) => $q->where('school_id', '!=', $school->id))->exists() ? $fail('That address was used by another school and is reserved.') : null];
    }

    public function edit(int $id)
    {
        $school = School::findOrFail($id);
        $admins = SchoolMembership::withoutGlobalScopes()->where('school_id', $school->id)->where('status', 'active')->whereHas('roles', fn ($r) => $r->where('key', 'administrator'))->with('user')->get();

        return view('platform.schools.edit', ['school' => $school, 'admins' => $admins, 'codeEditable' => $school->status === 'pending_setup']);
    }

    public function update(Request $request, int $id)
    {
        $school = School::findOrFail($id);
        $codeEditable = $school->status === 'pending_setup';
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'short_name' => ['nullable', 'string', 'max:60'],
            'slug' => ['required'] + array_slice($this->slugRules($school), 0),
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/', Rule::unique('schools', 'code')->ignore($school->id)],
            'school_type' => ['required', Rule::in(array_keys(config('platform.school_types')))],
            'education_levels' => ['nullable', 'array'], 'education_levels.*' => [Rule::in(config('platform.education_levels'))],
            'motto' => ['nullable', 'string', 'max:190'], 'primary_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'address' => ['nullable', 'string', 'max:190'], 'city' => ['nullable', 'string', 'max:100'], 'state' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:190'], 'website' => ['nullable', 'url', 'max:190'],
            'timezone' => ['required', Rule::in(\DateTimeZone::listIdentifiers())],
            'primary_membership_id' => ['nullable', 'integer'],
        ]);
        if (! $codeEditable && $data['code'] !== $school->code) {
            throw ValidationException::withMessages(['code' => 'The school code is fixed once the school has left setup.']);
        }
        $primaryId = $data['primary_membership_id'] ?? null;
        if ($primaryId) {
            $ok = SchoolMembership::withoutGlobalScopes()->where('school_id', $school->id)->where('status', 'active')->whereKey($primaryId)->whereHas('roles', fn ($r) => $r->where('key', 'administrator'))->exists();
            if (! $ok) {
                throw ValidationException::withMessages(['primary_membership_id' => 'The primary administrator must be an active administrator of this school.']);
            }
        } elseif ($school->primary_membership_id) {
            throw ValidationException::withMessages(['primary_membership_id' => 'A school must keep a primary administrator. Choose a replacement instead of clearing it.']);
        }

        $before = $school->only(['name', 'short_name', 'slug', 'code', 'school_type', 'education_levels', 'motto', 'primary_color', 'address', 'city', 'state', 'phone', 'email', 'website', 'timezone', 'primary_membership_id']);
        DB::transaction(function () use ($school, $data, $primaryId) {
            $oldSlug = $school->slug;
            $school->fill(collect($data)->only($school->getFillable())->all());
            $school->education_levels = $data['education_levels'] ?? [];
            $school->slug = $data['slug'];
            $school->code = $data['code'];
            $school->primary_membership_id = $primaryId ? (int) $primaryId : null;
            $school->save();
            if ($oldSlug !== $school->slug) {
                SchoolSlugRedirect::where('old_slug', $school->slug)->delete(); // reclaiming one of its own earlier addresses
                SchoolSlugRedirect::firstOrCreate(['old_slug' => $oldSlug], ['school_id' => $school->id]);
            }
        });
        $after = $school->fresh()->only(array_keys($before));
        $changes = Audit::diff($before, $after);
        if ($changes) {
            Audit::platform('school.updated', $school, null, "{$school->name} updated: ".implode(', ', array_keys($changes)), $changes);
        }

        return redirect()->route('platform.schools.show', $school->id)->with('status', $changes ? 'School details saved.'.(isset($changes['slug']) ? ' The old web address now redirects to the new one.' : '') : 'No changes to save.');
    }

    /* ---------------- Lifecycle ---------------- */

    public function lifecycle(Request $request, int $id, SchoolLifecycle $lifecycle)
    {
        $school = $this->schoolById($id);
        $data = $request->validate(['to' => ['required', Rule::in(array_keys(SchoolLifecycle::LABELS))], 'reason' => ['nullable', 'string', 'max:250']]);
        $needed = SchoolLifecycle::actionsFor($school)[$data['to']][1] ?? null;
        if ($needed && ! $request->user()->platformCan($needed)) {
            Audit::platform('school.status_change_failed', $school, null, "{$school->name}: change to {$data['to']} denied", ['permission' => $needed], null, 'denied');
            abort(403, 'Your platform role does not include this action.');
        }
        $this->confirmPassword($request);
        $school = $lifecycle->transition($school, $data['to'], $request->user(), $data['reason'] ?? null);

        return redirect()->route('platform.schools.show', $school->id)->with('status', "{$school->name} is now ".strtolower(SchoolLifecycle::LABELS[$school->status]).'.');
    }
}
