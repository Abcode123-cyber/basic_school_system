<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class ImportError extends Model
{
    use BelongsToSchool;

    protected $fillable = ['import_batch_id', 'row_number', 'errors', 'raw'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['errors' => 'array', 'raw' => 'array'];
    }
}
