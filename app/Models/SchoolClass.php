<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchoolClass extends Model
{
    protected $table = 'classes'; // Important: map to 'classes' table
    protected $fillable = ['name', 'grade_id'];

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }
}
