<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\Teacher;
use App\Models\SchoolClass;
use App\Models\Grade;
use App\Models\TimetableEntry;
use App\Models\AcademicYear;
use App\Models\SystemSetting;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index()
    {
        // Get active grades from settings first (value is auto-cast to array by model)
        $activeGrades = SystemSetting::where('key', 'active_grades')->value('value');
        if (!$activeGrades || !is_array($activeGrades)) {
            $activeGrades = range(1, 13); // Default to all grades
        }

        // Count students only from active grades
        $totalStudents = Student::where('status', 'Active')
            ->whereIn('grade', $activeGrades)
            ->count();
        $totalTeachers = Teacher::where('status', 'Active')->count();
        $totalClasses = SchoolClass::count();
        $totalGrades = count($activeGrades); // Count of active grades, not all grades

        // Students by grade - only show active grades
        $studentsByGrade = Student::where('status', 'Active')
            ->whereIn('grade', $activeGrades)
            ->selectRaw('grade, count(*) as count')
            ->groupBy('grade')
            ->orderByRaw('CAST(grade AS INTEGER) ASC')
            ->get()
            ->pluck('count', 'grade');

        // Teachers by designation
        $teachersByDesignation = Teacher::where('status', 'Active')
            ->selectRaw('designation, count(*) as count')
            ->groupBy('designation')
            ->get()
            ->pluck('count', 'designation');

        // Recent admissions (last 30 days) - only from active grades
        $recentAdmissions = Student::where('status', 'Active')
            ->whereIn('grade', $activeGrades)
            ->where('created_at', '>=', now()->subDays(30))
            ->count();

        // Students who left this year
        $leftThisYear = Student::where('status', 'Left')
            ->whereYear('leaving_date', now()->year)
            ->count();

        // Timetable coverage
        $timetableEntries = TimetableEntry::count();

        $currentYear = AcademicYear::current();

        return Inertia::render('Dashboard', [
            'stats' => [
                'totalStudents' => $totalStudents,
                'totalTeachers' => $totalTeachers,
                'totalClasses' => $totalClasses,
                'totalGrades' => $totalGrades,
                'recentAdmissions' => $recentAdmissions,
                'leftThisYear' => $leftThisYear,
                'timetableEntries' => $timetableEntries,
            ],
            'studentsByGrade' => $studentsByGrade,
            'teachersByDesignation' => $teachersByDesignation,
            'currentYear' => $currentYear,
        ]);
    }
}
