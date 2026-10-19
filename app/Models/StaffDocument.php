<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StaffDocument extends Model
{
    use BelongsToSchool;

    protected $table = 'staff_documents';

    protected $fillable = ['title','document_type','path','original_name','mime_type','size'];

    public function staff(): BelongsTo { return $this->belongsTo(StaffProfile::class, 'staff_profile_id'); }
    public function uploader(): BelongsTo { return $this->belongsTo(User::class, 'uploaded_by'); }
}
