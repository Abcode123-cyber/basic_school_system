<?php

namespace App\Models\Concerns;

use App\Models\School;
use App\Support\CurrentSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Defence in depth only: constrains queries to the active school when one is
 * resolved. Controllers still query through the school relationship and
 * authorize explicitly; the database enforces same-school references.
 */
trait BelongsToSchool
{
    public static function bootBelongsToSchool(): void
    {
        static::addGlobalScope('school', function (Builder $query) {
            $id = app(CurrentSchool::class)->id();
            if ($id !== null) {
                $query->where($query->getModel()->getTable().'.school_id', $id);
            }
        });

        static::creating(function ($model) {
            $id = app(CurrentSchool::class)->id();
            if ($id !== null) {
                if ($model->school_id !== null && (int) $model->school_id !== $id) {
                    throw new \LogicException('Refusing to create a record for a different school than the active one.');
                }
                $model->school_id ??= $id;
            }
        });
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }
}
