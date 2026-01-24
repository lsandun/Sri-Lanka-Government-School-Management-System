<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Grade extends Model
{
    protected $fillable = ['name', 'level'];

    public function classes(): HasMany
    {
        return $this->hasMany(SchoolClass::class, 'grade_id'); // Ensure foreign key matches migration
    }

    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'grade_subject')
            ->withPivot(['periods_per_week', 'is_mandatory'])
            ->withTimestamps();
    }
}
