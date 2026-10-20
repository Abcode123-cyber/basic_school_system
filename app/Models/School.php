<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class School extends Model
{
    protected $fillable = [
        'name', 'short_name', 'school_type', 'education_levels', 'motto', 'primary_color', 'address', 'city', 'state', 'phone', 'email', 'website', 'timezone',
    ];

    public function memberships(): HasMany
    {
        return $this->hasMany(SchoolMembership::class);
    }

    public function settings(): HasMany
    {
        return $this->hasMany(SchoolSetting::class);
    }

    public function roles(): HasMany
    {
        return $this->hasMany(Role::class);
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function guardians(): HasMany
    {
        return $this->hasMany(Guardian::class);
    }

    public function guardianLinkQuery()
    {
        return StudentGuardian::query()->where('school_id', $this->id);
    }

    public function staff(): HasMany
    {
        return $this->hasMany(StaffProfile::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(AcademicSession::class);
    }

    public function terms(): HasMany
    {
        return $this->hasMany(AcademicTerm::class);
    }

    public function levels(): HasMany
    {
        return $this->hasMany(SchoolLevel::class);
    }

    public function classes(): HasMany
    {
        return $this->hasMany(SchoolClass::class);
    }

    public function arms(): HasMany
    {
        return $this->hasMany(ClassArm::class);
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class);
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    public function staffCategories(): HasMany
    {
        return $this->hasMany(StaffCategory::class);
    }

    public function customSections(): HasMany
    {
        return $this->hasMany(CustomSection::class);
    }

    public function customFields(): HasMany
    {
        return $this->hasMany(CustomField::class);
    }

    public function importBatches(): HasMany
    {
        return $this->hasMany(ImportBatch::class);
    }

    /** School-visible audit trail only; platform-scope records are never exposed through the school. */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class)->where('scope', 'school');
    }

    public function allAuditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(SchoolStatusHistory::class)->orderByDesc('id');
    }

    public function onboardingSteps(): HasMany
    {
        return $this->hasMany(SchoolOnboardingStep::class);
    }

    public function supportTickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class);
    }

    protected function casts(): array
    {
        return ['education_levels' => 'array', 'activated_at' => 'datetime', 'suspended_at' => 'datetime', 'archived_at' => 'datetime'];
    }

    public function primaryMembership(): BelongsTo
    {
        return $this->belongsTo(SchoolMembership::class, 'primary_membership_id')->withoutGlobalScopes();
    }

    /* ---- Directory/onboarding scopes (pure SQL so listings never load rows into memory) ---- */

    private static function existsAdmin($q)
    {
        return $q->selectRaw('1')->from('school_memberships as m')->join('membership_roles as mr', 'mr.membership_id', '=', 'm.id')->join('roles as r', 'r.id', '=', 'mr.role_id')
            ->join('users as u', 'u.id', '=', 'm.user_id')->whereColumn('m.school_id', 'schools.id')->where('m.status', 'active')->where('u.status', 'active')->where('r.key', 'administrator');
    }

    public function scopeOnboardingComplete($q)
    {
        return $q->whereExists(fn ($s) => self::existsAdmin($s))
            ->whereExists(fn ($s) => $s->selectRaw('1')->from('academic_sessions as a')->whereColumn('a.school_id', 'schools.id')->whereNotNull('a.current_marker'))
            ->whereExists(fn ($s) => $s->selectRaw('1')->from('classes as c')->whereColumn('c.school_id', 'schools.id'));
    }

    public function scopeOnboardingIncomplete($q)
    {
        return $q->where(fn ($w) => $w->whereNotExists(fn ($s) => self::existsAdmin($s))
            ->orWhereNotExists(fn ($s) => $s->selectRaw('1')->from('academic_sessions as a')->whereColumn('a.school_id', 'schools.id')->whereNotNull('a.current_marker'))
            ->orWhereNotExists(fn ($s) => $s->selectRaw('1')->from('classes as c')->whereColumn('c.school_id', 'schools.id')));
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        $row = SchoolSetting::where('school_id', $this->id)->where('key', $key)->first();

        return $row ? $row->value : $default;
    }

    public function putSetting(string $key, mixed $value): void
    {
        SchoolSetting::updateOrCreate(['school_id' => $this->id, 'key' => $key], ['value' => $value]);
    }

    /** Maximum active guardians per student; null = unlimited. */
    public function guardianLimit(): ?int
    {
        $row = SchoolSetting::where('school_id', $this->id)->where('key', 'guardian_limit')->first();
        if (! $row) {
            return config('permissions.defaults.guardian_limit');
        }
        $v = $row->value;

        return is_array($v) ? ($v['limit'] ?? null) : $v;
    }

    public function setGuardianLimit(?int $limit): void
    {
        $this->putSetting('guardian_limit', ['limit' => $limit]);
    }

    public function currentSession(): ?AcademicSession
    {
        return AcademicSession::where('school_id', $this->id)->where('current_marker', $this->id)->first();
    }

    public function currentTerm(): ?AcademicTerm
    {
        return AcademicTerm::where('school_id', $this->id)->where('current_marker', $this->id)->first();
    }

    public function initials(): string
    {
        $words = preg_split('/\s+/', trim($this->short_name ?: $this->name));

        return mb_strtoupper(mb_substr($words[0] ?? 'S', 0, 1).mb_substr($words[1] ?? '', 0, 1));
    }
}
