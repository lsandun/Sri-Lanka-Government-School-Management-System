<?php

namespace App\Http\Controllers;

use App\Models\Teacher;
use App\Models\TeacherUnavailability;
use App\Models\WeekDay;
use App\Models\TimeSlot;
use Illuminate\Http\Request;
use Inertia\Inertia;

class TeacherUnavailabilityController extends Controller
{
    /**
     * Show the unavailability management page.
     */
    public function index()
    {
        $teachers = Teacher::whereNull('deleted_at')
            ->orderBy('full_name')
            ->get(['id', 'full_name', 'employee_id', 'designation']);

        return Inertia::render('Teachers/Unavailability', [
            'teachers' => $teachers,
        ]);
    }

    /**
     * Get grid data: days, periods, and existing blocks for a teacher.
     */
    public function getGridData(Request $request)
    {
        $request->validate(['teacher_id' => 'required|exists:teachers,id']);

        $days = WeekDay::where('is_working_day', true)->orderBy('day_number')->get(['id', 'name', 'day_number']);
        $periods = TimeSlot::where('is_break', false)
            ->where('is_assembly', false)
            ->orderBy('slot_number')
            ->get(['id', 'slot_number', 'start_time', 'end_time', 'label']);

        $blocked = TeacherUnavailability::where('teacher_id', $request->teacher_id)
            ->get(['id', 'day_id', 'period_id', 'reason'])
            ->map(fn($b) => [
                'id' => $b->id,
                'day_id' => $b->day_id,
                'period_id' => $b->period_id,
                'reason' => $b->reason,
                'key' => "{$b->day_id}_{$b->period_id}",
            ]);

        return response()->json([
            'days' => $days,
            'periods' => $periods,
            'blocked' => $blocked,
        ]);
    }

    /**
     * Toggle a single slot: block or unblock.
     */
    public function toggle(Request $request)
    {
        $request->validate([
            'teacher_id' => 'required|exists:teachers,id',
            'day_id' => 'required|exists:week_days,id',
            'period_id' => 'required|exists:time_slots,id',
            'reason' => 'nullable|string|max:255',
        ]);

        $existing = TeacherUnavailability::where('teacher_id', $request->teacher_id)
            ->where('day_id', $request->day_id)
            ->where('period_id', $request->period_id)
            ->first();

        if ($existing) {
            $existing->delete();
            return response()->json(['action' => 'unblocked', 'message' => 'Slot unblocked.']);
        }

        TeacherUnavailability::create([
            'teacher_id' => $request->teacher_id,
            'day_id' => $request->day_id,
            'period_id' => $request->period_id,
            'reason' => $request->reason,
        ]);

        return response()->json(['action' => 'blocked', 'message' => 'Slot blocked.']);
    }

    /**
     * Bulk update: replace all unavailabilities for a teacher.
     */
    public function bulkUpdate(Request $request)
    {
        $request->validate([
            'teacher_id' => 'required|exists:teachers,id',
            'slots' => 'required|array',
            'slots.*.day_id' => 'required|exists:week_days,id',
            'slots.*.period_id' => 'required|exists:time_slots,id',
            'slots.*.reason' => 'nullable|string|max:255',
        ]);

        // Clear existing and replace
        TeacherUnavailability::where('teacher_id', $request->teacher_id)->delete();

        $inserts = [];
        foreach ($request->slots as $slot) {
            $inserts[] = [
                'teacher_id' => $request->teacher_id,
                'day_id' => $slot['day_id'],
                'period_id' => $slot['period_id'],
                'reason' => $slot['reason'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        if (!empty($inserts)) {
            TeacherUnavailability::insert($inserts);
        }

        return response()->json([
            'success' => true,
            'blocked_count' => count($inserts),
            'message' => "Updated unavailability: " . count($inserts) . " slots blocked.",
        ]);
    }

    /**
     * Clear all unavailabilities for a teacher.
     */
    public function clear(Request $request)
    {
        $request->validate(['teacher_id' => 'required|exists:teachers,id']);

        $deleted = TeacherUnavailability::where('teacher_id', $request->teacher_id)->delete();

        return response()->json([
            'success' => true,
            'message' => "Cleared {$deleted} unavailability blocks.",
        ]);
    }
}
