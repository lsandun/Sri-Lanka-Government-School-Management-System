<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassSubjectTeacher extends Model
{
    protected $table = 'class_subject_teachers';
    protected $fillable = ['class_id', 'subject_id', 'teacher_id', 'academic_year_id'];

    public function teacher(): BelongsTo
    { 
        return $this->belongsTo(Teacher::class); 
    }
    
    public function subject(): BelongsTo
    { 
        return $this->belongsTo(Subject::class); 
    }
    
    public function schoolClass(): BelongsTo
    { 
        return $this->belongsTo(SchoolClass::class, 'class_id'); 
    }
}
