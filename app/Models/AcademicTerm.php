<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademicTerm extends Model
{
    use BelongsToSchool;

    protected $fillable = ['name', 'starts_on', 'ends_on', 'academic_session_id'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function session(): BelongsTo { return $this->belongsTo(AcademicSession::class, 'academic_session_id'); }

    public function isCurrent(): bool { return $this->current_marker !== null; }
}
