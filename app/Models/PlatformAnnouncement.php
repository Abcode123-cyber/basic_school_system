<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class PlatformAnnouncement extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function schools(): BelongsToMany
    {
        return $this->belongsToMany(School::class, 'platform_announcement_schools', 'announcement_id', 'school_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** draft | scheduled | live | expired | archived — derived from status and the time window. */
    public function effectiveState(): string
    {
        if ($this->status !== 'published') {
            return $this->status;
        }
        if ($this->starts_at && $this->starts_at->isFuture()) {
            return 'scheduled';
        }

        return $this->ends_at && $this->ends_at->isPast() ? 'expired' : 'live';
    }

    public function scopeLiveFor(Builder $q, int $schoolId): Builder
    {
        return $q->where('status', 'published')
            ->where(fn ($w) => $w->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->where(fn ($w) => $w->where('audience', 'all')->orWhereHas('schools', fn ($s) => $s->where('schools.id', $schoolId)));
    }
}
