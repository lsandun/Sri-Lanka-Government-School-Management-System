<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TeacherUnavailability extends Model
{
    protected $fillable = [
        'teacher_id',
        'day_id',
        'period_id',
        'reason',
    ];

    public function teacher()
    {
        return $this->belongsTo(Teacher::class);
    }

    public function day()
    {
        return $this->belongsTo(WeekDay::class, 'day_id');
    }

    public function period()
    {
        return $this->belongsTo(TimeSlot::class, 'period_id');
    }

    /**
     * Build a fast lookup set: "teacherId_dayId_periodId" => true
     */
    public static function buildBlockedMap(?array $teacherIds = null): array
    {
        $query = self::query();
        if ($teacherIds) {
            $query->whereIn('teacher_id', $teacherIds);
        }

        $map = [];
        foreach ($query->get(['teacher_id', 'day_id', 'period_id']) as $row) {
            $map["{$row->teacher_id}_{$row->day_id}_{$row->period_id}"] = true;
        }

        return $map;
    }
}
