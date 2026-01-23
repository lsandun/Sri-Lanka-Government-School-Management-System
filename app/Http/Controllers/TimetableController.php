<?php

namespace App\Http\Controllers;

use App\Models\Allocation;
use App\Models\TimetableEntry;
use App\Models\SchoolSetting;
use Illuminate\Http\Request;
use Inertia\Inertia;

class TimetableController extends Controller
{
    public function index(Request $request)
    {
        $grade = $request->query('grade');
        $className = $request->query('class');
        
        $allocations = [];
        $entries = [];
        $config = null;

        // Get list of available classes for the dropdown
        $availableClasses = Allocation::select('grade', 'class')
            ->distinct()
            ->orderByRaw('CAST(grade AS UNSIGNED) ASC')
            ->orderBy('class')
            ->get()
            ->map(function ($item) {
                return [
                    'grade' => $item->grade,
                    'class' => $item->class,
                    'label' => "Grade {$item->grade}-{$item->class}",
                    'value' => [
                        'grade' => $item->grade,
                        'class' => $item->class
                    ]
                ];
            });

        if ($grade && $className) {
            $classId = "$grade-$className";

            $allocations = Allocation::where('grade', $grade)
                ->where('class', $className)
                ->with('teacher')
                ->orderBy('subject_name')
                ->get();

            $entries = TimetableEntry::where('class_id', $classId)->get();

            $settings = SchoolSetting::first();
            // Ensure we pass default structure if null, though SettingsSeeder should provide it
            $config = $settings ? $settings->period_structure_config : [];
        }

        return Inertia::render('Timetable/Manage', [
            'availableClasses' => $availableClasses,
            'filters' => [
                'grade' => $grade,
                'class' => $className
            ],
            'allocations' => $allocations,
            'entries' => $entries,
            'periodConfig' => $config,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'class_id' => 'required|string',
            'day' => 'required|string',
            'period_number' => 'required|integer',
            'allocation_id' => 'nullable|exists:allocations,id',
        ]);

        if ($request->allocation_id) {
            $allocation = Allocation::find($request->allocation_id);
            if ($allocation && $allocation->teacher_id) {
                // Check for Teacher Conflict
                $conflict = TimetableEntry::where('day', $request->day)
                    ->where('period_number', $request->period_number)
                    ->whereHas('allocation', function ($q) use ($allocation) {
                        $q->where('teacher_id', $allocation->teacher_id);
                    })
                    ->where('class_id', '!=', $request->class_id)
                    ->first();

                if ($conflict) {
                     throw \Illuminate\Validation\ValidationException::withMessages([
                        'allocation_id' => "Conflict: This teacher is already teaching Grade {$conflict->class_id} at this time."
                    ]);
                }
            }

            TimetableEntry::updateOrCreate(
                [
                    'class_id' => $request->class_id,
                    'day' => $request->day,
                    'period_number' => $request->period_number,
                ],
                [
                    'allocation_id' => $request->allocation_id
                ]
            );
        } else {
            TimetableEntry::where('class_id', $request->class_id)
                ->where('day', $request->day)
                ->where('period_number', $request->period_number)
                ->delete();
        }

        return back();
    }
}
