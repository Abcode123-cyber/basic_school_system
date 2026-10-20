<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only at the application level: Eloquent updates and deletes are refused.
 * This is NOT tamper-proof against someone with direct database access.
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Audit records cannot be modified.'));
        static::deleting(fn () => throw new \LogicException('Audit records cannot be deleted.'));
    }

    protected function casts(): array
    {
        return ['metadata' => 'array', 'created_at' => 'datetime'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function scopeSchoolScope(Builder $q): Builder
    {
        return $q->where('scope', 'school');
    }

    public function scopePlatformScope(Builder $q): Builder
    {
        return $q->where('scope', 'platform');
    }
}
