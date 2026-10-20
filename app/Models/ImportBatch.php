<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportBatch extends Model
{
    use BelongsToSchool;

    protected $fillable = ['type', 'original_name', 'stored_path', 'status', 'total_rows', 'valid_rows', 'invalid_rows', 'imported_rows', 'completed_at', 'user_id'];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }

    public function errors(): HasMany
    {
        return $this->hasMany(ImportError::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
