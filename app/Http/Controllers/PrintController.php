<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\SchoolClass;
use App\Models\WeekDay;
use App\Models\TimeSlot;
use App\Models\Grade;

class PrintController extends Controller
{
    /**
     * Display the printable timetable view.
     * 
     * @param Request $request
     * @return \Inertia\Response
     */
    public function printView(Request $request)
    {
        $mode = $request->query('mode', 'single'); // single, grade, all
        $id = $request->query('id');

        // 1. Fetch Global Structure (Ordered)
        $timeSlots = TimeSlot::orderBy('start_time', 'asc')->get();
        $weekDays = WeekDay::where('is_working_day', true)->orderBy('day_number')->get();

        // 2. Prepare Class Query
        $query = SchoolClass::with([
            'grade', 
            'timetableEntries' => function($q) {
                // Eager load Subject and Teacher for the entries
                $q->with(['subject', 'teacher']);
            }
        ]);

        // 3. Apply Filter based on Mode
        if ($mode === 'single' && $id) {
            $query->where('id', $id);
        } elseif ($mode === 'grade' && $id) {
            // Fetch all classes for this grade
            $query->where('grade_id', $id);
        } elseif ($mode === 'all') {
            // No filter, fetch all (Ordered by Grade Level then Name)
            // JOIN is needed for ordering by Grade Level if we want strict sorting
            $query->join('grades', 'classes.grade_id', '=', 'grades.id')
                  ->orderBy('grades.level')
                  ->orderBy('classes.name')
                  ->select('classes.*'); // Avoid column collision
        }

        // Execute Query
        $classes = $query->get();

        // 4. Transform Data for Frontend
        // We structure it so the frontend can easily iterate rows
        $classes = $classes->map(function ($class) use ($weekDays, $timeSlots) {
            // Map entries to a Grid: grid[day_id][slot_id] = Entry
            $grid = [];
            foreach ($class->timetableEntries as $entry) {
                $grid[$entry->week_day_id][$entry->time_slot_id] = [
                    'subject' => $entry->subject ? $entry->subject->name : '-',
                    'subject_code' => $entry->subject ? $entry->subject->code : null,
                    'subject_color' => $entry->subject ? $entry->subject->color : null,
                    'subject_category' => $entry->subject ? $entry->subject->category : null,
                    'subject_category_label' => $entry->subject ? $entry->subject->category_label : null,
                    'teacher' => $entry->teacher ? $entry->teacher->full_name : '-',
                ];
            }
            
            $class->grid = $grid;
            unset($class->timetableEntries); // Clean up payload
            return $class;
        });

        // 5. Additional Metadata
        $title = "Timetable Export";
        if ($mode === 'single' && $classes->isNotEmpty()) {
            $c = $classes->first();
            $title = "Timetable - Grade {$c->grade->name} {$c->name}";
        } elseif ($mode === 'grade' && $id) {
            $g = Grade::find($id);
            $title = $g ? "Grade {$g->name} Timetables" : "Grade Timetables";
        } elseif ($mode === 'all') {
            $title = "Master Timetable (All Classes)";
        }

        // Fetch subject categories for legend
        $subjectCategories = \App\Models\Subject::whereNotNull('category')
            ->select('name', 'code', 'category', 'category_label', 'color')
            ->orderBy('category')
            ->get()
            ->groupBy('category_label');

        return Inertia::render('Timetable/PrintLayout', [
            'timeSlots' => $timeSlots,
            'weekDays' => $weekDays,
            'classes' => $classes,
            'subjectCategories' => $subjectCategories,
            'meta' => [
                'title' => $title,
                'mode' => $mode,
                'generated_at' => now()->format('Y-m-d H:i:s')
            ]
        ]);
    }
}
