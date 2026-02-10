<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Teacher extends Model
{
    use HasFactory, SoftDeletes;

    protected $dates = ['deleted_at'];

    protected $fillable = [
        'title',
        'employee_id',
        'emp_number',
        'full_name',
        'nic',
        'epf_no',
        'teacher_reg_no',
        'salary_increment_date',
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
            'teacher_id',
            'allocation_id',
            'id',
            'id'
        );
    }

    public function canTeach(int $subjectId): bool
    {
        return $this->subjects()->where('subject_id', $subjectId)->exists();
    }

    public function getWorkload(?int $academicYearId = null): int
    {
        return $this->timetableEntries()->count();
    }

    public function allocations()
    {
        return $this->hasMany(Allocation::class);
    }

    public function classSubjectTeachers()
    {
        return $this->hasMany(ClassSubjectTeacher::class);
    }

    public function unavailabilities()
    {
        return $this->hasMany(TeacherUnavailability::class);
    }
}
