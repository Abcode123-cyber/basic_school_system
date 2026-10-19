<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomFieldValue extends Model
{
    use BelongsToSchool;

    protected $fillable = ['custom_field_id', 'student_id', 'staff_profile_id', 'value_text', 'value_number', 'value_date', 'value_json', 'file_name'];

    protected function casts(): array
    {
        return ['value_json' => 'array', 'value_date' => 'date', 'value_number' => 'decimal:4'];
    }

    public function field(): BelongsTo { return $this->belongsTo(CustomField::class, 'custom_field_id'); }
}
