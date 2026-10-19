<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomSection extends Model
{
    use BelongsToSchool;

    protected $fillable = ['profile_type', 'title', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function fields(): HasMany { return $this->hasMany(CustomField::class)->orderBy('sort_order')->orderBy('id'); }
}
