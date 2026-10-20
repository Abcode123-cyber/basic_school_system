<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomField extends Model
{
    use BelongsToSchool;

    protected $fillable = ['custom_section_id', 'profile_type', 'key', 'label', 'type', 'is_required', 'help_text', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_required' => 'boolean', 'is_active' => 'boolean'];
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(CustomSection::class, 'custom_section_id');
    }

    public function options(): HasMany
    {
        return $this->hasMany(CustomFieldOption::class)->orderBy('sort_order')->orderBy('id');
    }

    public function hasOptions(): bool
    {
        return in_array($this->type, ['select', 'multiselect'], true);
    }
}
