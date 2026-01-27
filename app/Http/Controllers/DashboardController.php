<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\Teacher;
use App\Models\SchoolClass;
use App\Models\Grade;
use App\Models\TimetableEntry;
use App\Models\AcademicYear;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index()
    {
        $totalStudents = Student::where('status', 'Active')->count();
        $totalTeachers = Teacher::where('status', 'Active')->count();
        $totalClasses = SchoolClass::count();
        $totalGrades = Grade::count();

        // Students by grade
        $studentsByGrade = Student::where('status', 'Active')
            ->selectRaw('grade, count(*) as count')
            ->groupBy('grade')
            ->orderByRaw('CAST(grade AS UNSIGNED) ASC')
            ->get()
            ->pluck('count', 'grade');

        // Teachers by designation
        $teachersByDesignation = Teacher::where('status', 'Active')
            ->selectRaw('designation, count(*) as count')
            ->groupBy('designation')
            ->get()
            ->pluck('count', 'designation');

        // Recent admissions (last 30 days)
        $recentAdmissions = Student::where('status', 'Active')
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
