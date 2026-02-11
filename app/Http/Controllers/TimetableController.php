<?php

namespace App\Http\Controllers;

use App\Services\TimetableService;
use App\Jobs\GenerateTimetableJob;
use App\Models\SchoolClass;
use App\Models\WeekDay;
use App\Models\TimeSlot;
use App\Models\Grade;
use App\Models\Allocation;
use App\Models\TimetableEntry;
use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;

class TimetableController extends Controller
{
    protected $service;

    public function __construct(TimetableService $service)
    {
        $this->service = $service;
    }

    public function index(Request $request)
    {
        $grade = $request->query('grade');
        $className = $request->query('class');
        
        $allocations = [];
        $entries = [];
        $config = null;

        // Get list of available classes for the dropdown
        // We use Allocation to find classes that have setup, or we can use SchoolClass model if we have it fully populated.
        // Let's use Allocation as per original logic to ensure we only show active stuff, or better: 
        // Use SchoolClass model if available. But the original logic used Allocation distinct.
        // Let's stick to Allocation for now to match the original intent, or switch to SchoolClass/Grade if better.
        // The original efficient query:
        $query = Allocation::select('grade', 'class_name')
            ->distinct()
            ->orderByRaw('CAST(grade AS INTEGER) ASC')
            ->orderBy('class_name');

        // Filter by Active Grades if set
        $setting = SystemSetting::where('key', 'active_grades')->first();
        if ($setting) {
            $value = $setting->value;
            $activeGrades = null;
            if (is_string($value) && $value !== 'Array') {
                $decoded = json_decode($value, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $activeGrades = $decoded;
                }
            } elseif (is_array($value)) {
                $activeGrades = $value;
            }

            if (!empty($activeGrades)) {
                $query->whereIn('grade', array_map('strval', $activeGrades));
            }
        }

        $availableClasses = $query->get()
            ->map(function ($item) {
                return [
                    'grade' => $item->grade,
                    'class' => $item->class_name,
                    'label' => "Grade {$item->grade} - {$item->class_name}",
                    'value' => [
                        'grade' => $item->grade,
                        'class' => $item->class_name
                    ]
                ];
            });

        if ($grade && $className) {
            // Note: TimetableEntry uses integer class_id (Foreign Key). 
            // Allocation uses 'grade' and 'class' strings. 
            // We need to bridge this.
            // Ideally Allocation should use class_id too.
            // For now, let's assume we can resolve the integer ID or the system uses composite string IDs temporarily?
            // Wait, TimetableMigration uses `foreignId('class_id')`. 
            // We MUST find the `SchoolClass` ID for this Grade+Name.
            
            $schoolClass = \App\Models\SchoolClass::where('grade_id', $grade) // Assuming grade_id matches grade number? No.
                // Grade model has 'level' = 6. 
                // We need to look up Grade level.
                // This is getting complicated due to mixed ID/String usage.
                // Let's try to find the class by name and grade level.
                 ->whereHas('grade', function($q) use ($grade) {
                     $q->where('level', $grade);
                 })
                 ->where('name', $className)
                 ->first();

            if ($schoolClass) {
                 $allocations = Allocation::where('grade', $grade)
                    ->where('class_name', $className)
                    ->with('teacher')
                    ->orderBy('subject_name') // Assuming column is subject_name
                    ->get();
                    
                 $entries = TimetableEntry::where('class_id', $schoolClass->id)->get();
            }
        }

        $settings = SystemSetting::where('key', 'period_structure_config')->value('value');
        // config is json 

        return Inertia::render('Timetable/Manage', [
            'availableClasses' => $availableClasses,
            'filters' => [
                'grade' => $grade,
                'class' => $className
            ],
            'allocations' => $allocations,
            'entries' => $entries,
            'periodConfig' => $settings,
            'weekDays' => WeekDay::orderBy('day_number')->get(),
            'timeSlots' => TimeSlot::orderBy('slot_number')->get(),
        ]);
    }

    public function getPageData()
    {
        // Filter by Active Grades if set
        // Filter by Active Grades if set
        $setting = SystemSetting::where('key', 'active_grades')->first();
        $activeGrades = null;
        
        if ($setting) {
            $value = $setting->value;
            // Handle double-encoding edge cases or legacy string data
            if (is_string($value) && $value !== 'Array') {
                $decoded = json_decode($value, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $activeGrades = $decoded;
                }
            } elseif (is_array($value)) {
                $activeGrades = $value;
            }
        }

        $query = Grade::with(['classes' => fn($q) => $q->orderBy('name')])
            ->orderBy('level');

        if ($activeGrades && is_array($activeGrades)) {
            // Ensure levels are integers for robust matching
            $activeLevels = array_map('intval', $activeGrades);
            $query->whereIn('level', $activeLevels);
        }

        $grades = $query->get()
            ->map(function($grade) {
                return [
                    'id' => $grade->id,
                    'name' => $grade->name,
                    'level' => $grade->level,
                    'classes' => $grade->classes->map(fn($c) => [
                        'id' => $c->id,
                        'name' => $c->name
                    ])
                ];
            });

        return response()->json([
            'grades' => $grades, // Clean hierarchy
            'weekDays' => WeekDay::where('is_working_day', true)->orderBy('day_number')->get(),
            'timeSlots' => TimeSlot::orderBy('slot_number')->get(),
        ]);
    }

    public function getTimetable(Request $request)
    {
        $request->validate(['class_id' => 'required|exists:classes,id']);
        return response()->json(
            $this->service->getTimetableForClass($request->class_id)
        );
    }

    public function checkConflicts(Request $request)
    {
        $request->validate([
            'class_id' => 'required|exists:classes,id',
            'teacher_id' => 'required|exists:teachers,id',
            'time_slot_id' => 'required|exists:time_slots,id',
            'week_day_id' => 'required|exists:week_days,id',
        ]);

        $conflicts = $this->service->checkConflicts(
            $request->class_id,
            $request->teacher_id,
            $request->time_slot_id,
            $request->week_day_id
        );

        return response()->json([
            'has_conflict' => !is_null($conflicts),
            'conflict_details' => $conflicts
        ]);
    }

    public function addEntry(Request $request)
    {
        $request->validate([
            'class_id' => 'required|exists:classes,id',
            'teacher_id' => 'required|exists:teachers,id',
            'subject_id' => 'required|exists:subjects,id',
            'time_slot_id' => 'required|exists:time_slots,id',
            'week_day_id' => 'required|exists:week_days,id',
        ]);

        // CRITICAL: Check Conflicts First
        $conflict = $this->service->checkConflicts(
            $request->class_id,
            $request->teacher_id,
            $request->time_slot_id,
            $request->week_day_id
        );

        if ($conflict) {
            return response()->json([
                'message' => $conflict['message'] ?? 'Scheduling conflict detected.',
                'conflict' => $conflict
            ], 422);
        }

        $entry = $this->service->addEntry(
            $request->class_id,
            $request->teacher_id,
            $request->subject_id,
            $request->time_slot_id,
            $request->week_day_id
        );

        return response()->json([
            'success' => true,
            'entry' => $entry
        ]);
    }

    public function removeEntry(Request $request)
    {
        $request->validate(['entry_id' => 'required|exists:timetable_entries,id']);
        
        $this->service->removeEntry($request->entry_id);

        return response()->json(['success' => true]);
    }

    public function autoGenerate(Request $request)
    {
        $request->validate([
            'class_id' => 'required|exists:classes,id',
            'subject_periods' => 'nullable|array',
            'allow_over_allocation' => 'boolean',
            'auto_fill_non_allocated' => 'boolean',
        ]);

        // 1. Persist User Preferences (Period Counts)
        $periods = $request->input('subject_periods', []);

        if (!empty($periods)) {
            // Get Grade for this class
            $schoolClass = \App\Models\SchoolClass::with('grade')->find($request->class_id);
            $grade = $schoolClass->grade;

            foreach ($periods as $allocId => $count) {
                $alloc = \App\Models\ClassSubjectTeacher::find($allocId);
                if ($alloc && $grade) {
                    $grade->subjects()->syncWithoutDetaching([
                        $alloc->subject_id => ['periods_per_week' => intval($count)]
                    ]);
                }
            }
        }

        // 2. Generate
        $result = $this->service->autoGenerate(
            $request->class_id,
            $periods,
            $request->boolean('allow_over_allocation', false)
        );

        // 3. Auto-fill Non-Allocated periods if requested
        if ($request->boolean('auto_fill_non_allocated', false) && ($result['success'] ?? false)) {
            $fillResult = $this->service->fillNonAllocated($request->class_id);
            $result['non_allocated_filled'] = $fillResult['filled'] ?? 0;
        }

        return response()->json($result);
    }

    public function fillNonAllocated(Request $request)
    {
        $request->validate(['class_id' => 'required|exists:classes,id']);

        $result = $this->service->fillNonAllocated($request->class_id);

        return response()->json($result);
    }

    public function syncGroupSubjects(Request $request)
    {
        $request->validate([
            'grade_id' => 'required|exists:grades,id',
            'group_type' => 'required|in:aesthetic,basket',
            'source_class_id' => 'nullable|exists:classes,id',
        ]);

        $result = $this->service->syncGroupSubjectsAcrossGrade(
            $request->grade_id,
            $request->group_type,
            $request->source_class_id
        );

        return response()->json($result);
    }

    public function syncAestheticsGlobally(Request $request)
    {
        $request->validate([
            'source_grade_id' => 'nullable|exists:grades,id',
            'source_class_id' => 'nullable|exists:classes,id',
            'academic_year_id' => 'nullable|integer',
        ]);

        $result = $this->service->syncAestheticSubjectsAcrossAllGrades(
            $request->source_grade_id,
            $request->source_class_id,
            $request->academic_year_id
        );

        return response()->json($result);
    }

    public function bulkClear(Request $request)
    {
        $request->validate([
            'class_ids' => 'required|array',
            'class_ids.*' => 'exists:classes,id'
        ]);

        \App\Models\TimetableEntry::whereIn('class_id', $request->class_ids)->delete();

        return response()->json(['success' => true, 'message' => 'Timetables cleared for selected classes.']);
    }

    /**
     * Delete ALL timetable entries for the entire school.
     */
    public function deleteAllTimetables()
    {
        $count = \App\Models\TimetableEntry::count();
        \App\Models\TimetableEntry::truncate();

        return response()->json([
            'success' => true,
            'deleted' => $count,
            'message' => "Deleted {$count} timetable entries for the entire school."
        ]);
    }

    /**
     * Auto-generate timetables for the ENTIRE SCHOOL (aSc-style).
     */
    public function autoGenerateSchool(Request $request)
    {
        $request->validate([
            'auto_fill_non_allocated' => 'boolean',
        ]);

        $result = $this->service->autoGenerateSchool();

        // Auto-fill Non-Allocated periods for all classes if requested
        if ($request->boolean('auto_fill_non_allocated', true) && ($result['success'] ?? false)) {
            $totalFilled = 0;
            // Get all class IDs from the result
            $setting = SystemSetting::where('key', 'active_grades')->first();
            $activeGrades = null;
            if ($setting) {
                $value = $setting->value;
                if (is_string($value)) {
                    $decoded = json_decode($value, true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                        $activeGrades = $decoded;
                    }
                } elseif (is_array($value)) {
                    $activeGrades = $value;
                }
            }

            $query = Grade::with('classes');
            if ($activeGrades && is_array($activeGrades)) {
                $query->whereIn('level', array_map('intval', $activeGrades));
            }
            $grades = $query->get();

            foreach ($grades as $grade) {
                foreach ($grade->classes as $cls) {
                    $fillResult = $this->service->fillNonAllocated($cls->id);
                    $totalFilled += $fillResult['filled'] ?? 0;
                }
            }
            $result['non_allocated_filled'] = $totalFilled;
        }

        return response()->json($result);
    }

    /**
     * Auto-generate timetables for ALL classes in a grade.
     */
    public function autoGenerateGrade(Request $request)
    {
        $request->validate([
            'grade_id' => 'required|exists:grades,id',
            'subject_periods' => 'nullable|array',
            'allow_over_allocation' => 'boolean',
            'use_queue' => 'boolean',
            'auto_fill_non_allocated' => 'boolean',
        ]);

        $gradeId = $request->grade_id;
        $periods = $request->input('subject_periods', []);
        $allowOver = $request->boolean('allow_over_allocation', false);

        if ($request->boolean('use_queue', false)) {
            GenerateTimetableJob::dispatch('grade', $gradeId, $periods, $allowOver);

            return response()->json([
                'success' => true,
                'queued' => true,
                'status_key' => GenerateTimetableJob::statusKey('grade', $gradeId),
                'message' => 'Timetable generation queued. Poll /timetable/generation-status for progress.',
            ]);
        }

        $result = $this->service->autoGenerateGrade($gradeId, $periods, $allowOver);

        // Auto-fill Non-Allocated periods for all classes in the grade
        if ($request->boolean('auto_fill_non_allocated', true) && ($result['success'] ?? false)) {
            $grade = Grade::with('classes')->find($gradeId);
            $totalFilled = 0;
            if ($grade) {
                foreach ($grade->classes as $cls) {
                    $fillResult = $this->service->fillNonAllocated($cls->id);
                    $totalFilled += $fillResult['filled'] ?? 0;
                }
            }
            $result['non_allocated_filled'] = $totalFilled;
        }

        return response()->json($result);
    }

    /**
     * Dispatch auto-generation to the queue (for heavy loads).
     */
    public function autoGenerateQueued(Request $request)
    {
        $request->validate([
            'class_id' => 'required|exists:classes,id',
            'subject_periods' => 'nullable|array',
            'allow_over_allocation' => 'boolean',
        ]);

        $classId = $request->class_id;
        $periods = $request->input('subject_periods', []);
        $allowOver = $request->boolean('allow_over_allocation', false);

        // Persist user preferences
        if (!empty($periods)) {
            $schoolClass = SchoolClass::with('grade')->find($classId);
            $grade = $schoolClass->grade;

            foreach ($periods as $allocId => $count) {
                $alloc = \App\Models\ClassSubjectTeacher::find($allocId);
                if ($alloc && $grade) {
                    $grade->subjects()->syncWithoutDetaching([
                        $alloc->subject_id => ['periods_per_week' => intval($count)]
                    ]);
                }
            }
        }

        GenerateTimetableJob::dispatch('class', $classId, $periods, $allowOver);

        return response()->json([
            'success' => true,
            'queued' => true,
            'status_key' => GenerateTimetableJob::statusKey('class', $classId),
            'message' => 'Timetable generation queued for background processing.',
        ]);
    }

    /**
     * Poll the status of a queued generation job.
     */
    public function generationStatus(Request $request)
    {
        $request->validate([
            'mode' => 'required|in:class,grade',
            'target_id' => 'required|integer',
        ]);

        $key = GenerateTimetableJob::statusKey($request->mode, $request->target_id);
        $status = Cache::get($key);

        if (!$status) {
            return response()->json(['status' => 'not_found', 'message' => 'No generation job found.']);
        }

        return response()->json($status);
    }

    /**
     * Get unavailable teachers for a specific day/period slot.
     * Used by the timetable grid to show who is unavailable when clicking an empty cell.
     */
    public function getSlotUnavailability(Request $request)
    {
        $request->validate([
            'day_id' => 'required|exists:week_days,id',
            'period_id' => 'required|exists:time_slots,id',
            'class_id' => 'required|exists:classes,id',
        ]);

        // Get all teachers allocated to this class
        $allocatedTeachers = \App\Models\ClassSubjectTeacher::where('class_id', $request->class_id)
            ->with(['teacher:id,full_name,designation', 'subject:id,name'])
            ->get();

        $teacherIds = $allocatedTeachers->pluck('teacher_id')->unique()->toArray();

        // Get unavailabilities for these teachers at this slot
        $unavailable = \App\Models\TeacherUnavailability::where('day_id', $request->day_id)
            ->where('period_id', $request->period_id)
            ->whereIn('teacher_id', $teacherIds)
            ->with('teacher:id,full_name,designation')
            ->get();

        // Get teachers already scheduled at this slot (busy in other classes)
        $busy = \App\Models\TimetableEntry::where('week_day_id', $request->day_id)
            ->where('time_slot_id', $request->period_id)
            ->whereIn('teacher_id', $teacherIds)
            ->where('class_id', '!=', $request->class_id)
            ->with(['teacher:id,full_name', 'schoolClass:id,name'])
            ->get();

        return response()->json([
            'unavailable' => $unavailable->map(fn($u) => [
                'teacher_id' => $u->teacher_id,
                'teacher_name' => $u->teacher->full_name ?? '-',
                'designation' => $u->teacher->designation ?? '',
                'reason' => $u->reason,
            ]),
            'busy' => $busy->map(fn($b) => [
                'teacher_id' => $b->teacher_id,
                'teacher_name' => $b->teacher->full_name ?? '-',
                'class_name' => $b->schoolClass->name ?? '-',
            ]),
            'total_allocated' => count($teacherIds),
        ]);
    }
}
