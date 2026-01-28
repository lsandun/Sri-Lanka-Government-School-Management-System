<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Teacher extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'employee_id',
        'emp_number', // Official Government Emp Number
        'full_name',
        'nic',
        'epf_no',
        'pension_no',
        'service_grade',
        'gender',
        'designation',
        'subject',
        'phone',
        'email',
        'dob',
        'address',
        'appointment_date',
        'date_joined_school',
        'photo_path',
        'status',
    ];

    protected $casts = [
        'subject' => 'array',
    ];

    // Relationships
    public function subjects(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'teacher_subject')
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    public function timetableEntries(): \Illuminate\Database\Eloquent\Relations\HasManyThrough
    {
        return $this->hasManyThrough(
            TimetableEntry::class,
            ClassSubjectTeacher::class,
            'teacher_id', // Foreign key on ClassSubjectTeacher table
            'allocation_id', // Foreign key on TimetableEntry table
            'id', // Local key on Teacher table
            'id' // Local key on ClassSubjectTeacher table
        );
    }

    // Helpers
    public function canTeach(int $subjectId): bool
    {
        return $this->subjects()->where('subject_id', $subjectId)->exists();
    }

    public function getWorkload(?int $academicYearId = null): int
    {
        // Simple count for now, can be expanded later
        return $this->timetableEntries()->count(); 
    }

    public function allocations()
    {
        return $this->hasMany(Allocation::class);
    }
    
    // NEW Relationship for workload calculation during allocation phase
    public function classSubjectTeachers()
    {
        return $this->hasMany(ClassSubjectTeacher::class);
    }
}
