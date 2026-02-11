<?php

namespace App\Http\Controllers;

use App\Models\Teacher;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\File;

class TeacherController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->input('status', 'Active');

        if ($status === 'trashed') {
            $query = Teacher::onlyTrashed()->with('subjects');
        } else {
            $query = Teacher::query()->with('subjects')->where('status', $status);
        }
        
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                  ->orWhere('employee_id', 'like', "%{$search}%")
                  ->orWhere('teacher_reg_no', 'like', "%{$search}%")
                  ->orWhere('nic', 'like', "%{$search}%");
            });
        }

        $trashedCount = Teacher::onlyTrashed()->count();

        return Inertia::render('Teachers/Index', [
            'teachers' => $query->latest()->paginate(10)->withQueryString(),
            'filters' => $request->only(['search', 'status']),
            'trashedCount' => $trashedCount,
        ]);
    }

    public function show(Teacher $teacher)
    {
        $teacher->load('subjects');

        $allocations = \App\Models\ClassSubjectTeacher::where('teacher_id', $teacher->id)
            ->with(['subject', 'schoolClass.grade'])
            ->get()
            ->map(fn($a) => [
                'subject' => $a->subject->name ?? '-',
                'class' => $a->schoolClass->name ?? '-',
                'grade' => $a->schoolClass->grade->name ?? '-',
            ]);

        $timetableCount = \App\Models\TimetableEntry::where('teacher_id', $teacher->id)->count();

        // Unavailability data for the grid
        $days = \App\Models\WeekDay::where('is_working_day', true)->orderBy('day_number')->get(['id', 'name', 'day_number']);
        $periods = \App\Models\TimeSlot::where('is_break', false)
            ->where('is_assembly', false)
            ->orderBy('slot_number')
            ->get(['id', 'slot_number', 'start_time', 'end_time', 'label']);

        $blocked = \App\Models\TeacherUnavailability::where('teacher_id', $teacher->id)
            ->get(['id', 'day_id', 'period_id', 'reason'])
            ->map(fn($b) => [
                'id' => $b->id,
                'key' => "{$b->day_id}_{$b->period_id}",
                'reason' => $b->reason,
            ]);

        
        // Timetable Data for Grid
        $currentYear = \App\Models\AcademicYear::current();
        $timetableEntries = \App\Models\TimetableEntry::where('teacher_id', $teacher->id)
            ->when($currentYear, function($q) use ($currentYear) {
                $q->where(function($sq) use ($currentYear) {
                    $sq->where('academic_year_id', $currentYear->id)
                       ->orWhereNull('academic_year_id');
                });
            })
            ->with(['subject', 'schoolClass'])
            ->get()
            ->map(fn($t) => [
                'day_id' => $t->week_day_id,
                'period_id' => $t->time_slot_id,
                'subject' => $t->subject->name ?? '-',
                'class' => $t->schoolClass->name ?? '-',
                // 'room' => $t->room->name ?? '', // Room not implemented in TimetableEntry
                'color' => $t->subject->color ?? '#e2e8f0',
            ]);

        // Workload Summary (Group by Subject)
        $workloadSummary = $timetableEntries->groupBy('subject')->map(function ($entries, $subject) {
            return [
                'subject' => $subject,
                'count' => $entries->count(),
                'classes' => $entries->pluck('class')->unique()->implode(', '),
            ];
        })->values();

        return Inertia::render('Teachers/Show', [
            'teacher' => $teacher,
            'allocations' => $allocations,
            'weeklyPeriods' => $timetableCount,
            'timetable' => $timetableEntries,
            'workloadSummary' => $workloadSummary,
            'unavailability' => [
                'days' => $days,
                'periods' => $periods,
                'blocked' => $blocked,
            ],
            'schoolName' => \App\Models\Setting::where('key', 'school_name')->value('value') ?? 'School Management System',
        ]);
    }

    public function create()
    {
        // Fetch all subjects from the centralized Subject model
        $subjects = \App\Models\Subject::orderBy('name')->pluck('name')->toArray();
        
        $grades = $this->getServiceGrades();

        return Inertia::render('Teachers/Create', [
            'existingSubjects' => $subjects,
            'existingGrades' => $grades,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title'           => 'required|string',
            'full_name'       => 'required|string|max:255',
            'nic'             => ['required', 'string', 'unique:teachers', 'regex:/^([0-9]{9}[x|X|v|V]|[0-9]{12})$/'],
            'gender'          => 'required|string',
            'dob'             => 'required|date',
            'address'         => 'required|string',
            'phone'           => ['required', 'string', 'regex:/^0[0-9]{9}$/'],
            'email'           => 'nullable|email',
            // 'employee_id'     => 'required|unique:teachers', // Auto-generated
            'emp_number'      => 'nullable|string|max:50',
            'epf_no'          => 'nullable|string',
            'teacher_reg_no'  => 'nullable|string|max:50',
            'salary_increment_date' => 'nullable|date',
            'designation'     => 'required|string',
            'service_grade'   => 'required|string',
            'subject'         => 'nullable|array',
            'appointment_date'=> 'required|date',
            'date_joined_school' => 'required|date',
            'photo'           => 'nullable|image|max:2048',
        ], [
            'nic.regex' => 'Invalid NIC format (e.g., 901234567V or 199012345678).',
            'phone.regex' => 'Phone number must be exactly 10 digits starting with 0.',
        ]);

        $path = null;
        if ($request->hasFile('photo')) {
            $path = $request->file('photo')->store('teachers', 'public');
            $path = 'storage/' . $path;
        }

        // Helper to sync dynamic subjects
        $this->syncDynamicSubjects($request->subject);

        // Auto-generate Employee ID if not provided
        $empId = $request->employee_id;
        if (!$empId) {
            $baseId = $request->emp_number ? "EMP-{$request->emp_number}" : "EMP-" . uniqid();
            $empId = $baseId;
            // Ensure uniqueness
            $counter = 1;
            while (Teacher::where('employee_id', $empId)->exists()) {
                $empId = "{$baseId}-{$counter}";
                $counter++;
            }
        }

        Teacher::create([
            'title'            => $validated['title'],
            'full_name'        => $validated['full_name'],
            'nic'              => $validated['nic'],
            'gender'           => $validated['gender'],
            'dob'              => $validated['dob'],
            'address'          => $validated['address'],
            'phone'            => $validated['phone'],
            'email'            => $request->email,
            'employee_id'      => $empId,
            'emp_number'       => $request->emp_number,
            'epf_no'           => $request->epf_no,
            'teacher_reg_no'   => $request->teacher_reg_no,
            'salary_increment_date' => $request->salary_increment_date,
            'designation'      => $validated['designation'],
            'service_grade'    => $validated['service_grade'],
            'subject'          => $request->subject,
            'appointment_date' => $validated['appointment_date'],
            'date_joined_school' => $validated['date_joined_school'],
            'photo_path'       => $path,
            'status'           => 'Active',
        ]);

        return redirect()->route('teachers.index')->with('success', 'Teacher added successfully.');
    }

    public function edit(Teacher $teacher)
    {
        // Fetch all subjects from the centralized Subject model
        $subjects = \App\Models\Subject::orderBy('name')->pluck('name')->toArray();

        $grades = $this->getServiceGrades();

        return Inertia::render('Teachers/Edit', [
            'teacher' => $teacher,
            'existingSubjects' => $subjects,
            'existingGrades' => $grades,
        ]);
    }

    public function update(Request $request, Teacher $teacher)
    {
        $validated = $request->validate([
            'title'           => 'required|string',
            'full_name'       => 'required|string|max:255',
            'nic'             => ['required', 'string', 'unique:teachers,nic,' . $teacher->id, 'regex:/^([0-9]{9}[x|X|v|V]|[0-9]{12})$/'],
            'gender'          => 'required|string',
            'dob'             => 'required|date',
            'address'         => 'required|string',
            'phone'           => ['required', 'string', 'regex:/^0[0-9]{9}$/'],
            'email'           => 'nullable|email',
            'employee_id'     => 'nullable|unique:teachers,employee_id,' . $teacher->id,
            'emp_number'      => 'nullable|string|max:50',
            'epf_no'          => 'nullable|string',
            'teacher_reg_no'  => 'nullable|string|max:50',
            'salary_increment_date' => 'nullable|date',
            'designation'     => 'required|string',
            'service_grade'   => 'required|string',
            'subject'         => 'nullable|array',
            'appointment_date'=> 'required|date',
            'date_joined_school' => 'required|date',
            'photo'           => 'nullable|image|max:2048',
        ], [
            'nic.regex' => 'Invalid NIC format (e.g., 901234567V or 199012345678).',
            'phone.regex' => 'Phone number must be exactly 10 digits starting with 0.',
        ]);

        $path = $teacher->photo_path;
        if ($request->hasFile('photo')) {
            if ($teacher->photo_path) {
                $relativePath = str_replace('storage/', '', $teacher->photo_path);
                if (Storage::disk('public')->exists($relativePath)) {
                    Storage::disk('public')->delete($relativePath);
                }
            }
            $newPath = $request->file('photo')->store('teachers', 'public');
            $path = 'storage/' . $newPath;
        }

        // Helper to sync dynamic subjects
        $this->syncDynamicSubjects($request->subject);

        $teacher->update([
            'title'            => $validated['title'],
            'full_name'        => $validated['full_name'],
            'nic'              => $validated['nic'],
            'gender'           => $validated['gender'],
            'dob'              => $validated['dob'],
            'address'          => $validated['address'],
            'phone'            => $validated['phone'],
            'email'            => $request->email,
            'employee_id'      => $validated['employee_id'] ?? $teacher->employee_id,
            'emp_number'       => $request->emp_number,
            'epf_no'           => $request->epf_no,
            'teacher_reg_no'   => $request->teacher_reg_no,
            'salary_increment_date' => $request->salary_increment_date,
            'designation'      => $validated['designation'],
            'service_grade'    => $validated['service_grade'],
            'subject'          => $request->subject,
            'appointment_date' => $validated['appointment_date'],
            'date_joined_school' => $validated['date_joined_school'],
            'photo_path'       => $path,
        ]);

        return redirect()->route('teachers.index')->with('success', 'Teacher details updated successfully.');
    }

    /** Soft delete - moves to trash */
    public function destroy(Teacher $teacher)
    {
        $teacher->delete();
        return redirect()->route('teachers.index')->with('success', 'Teacher moved to Trash. Can be restored within 30 days.');
    }

    /** Restore a soft-deleted teacher */
    public function restore(int $id)
    {
        $teacher = Teacher::onlyTrashed()->findOrFail($id);
        $teacher->restore();
        return redirect()->route('teachers.index', ['status' => 'trashed'])->with('success', 'Teacher restored successfully.');
    }

    /** Permanently delete a soft-deleted teacher */
    public function forceDestroy(int $id)
    {
        $teacher = Teacher::onlyTrashed()->findOrFail($id);
        if ($teacher->photo_path) {
            $relativePath = str_replace('storage/', '', $teacher->photo_path);
            if (Storage::disk('public')->exists($relativePath)) {
                Storage::disk('public')->delete($relativePath);
            }
        }
        $teacher->forceDelete();
        return redirect()->route('teachers.index', ['status' => 'trashed'])->with('success', 'Teacher permanently deleted.');
    }

    public function exportPdf(Request $request)
    {
        $teachers = Teacher::orderBy('employee_id')->get();

        $settings = \App\Models\Setting::all()->pluck('value', 'key');
        $schoolName = $settings['school_name'] ?? 'School Management System';
        $schoolLogo = $settings['school_logo'] ?? null;

        $logoPath = null;
        if ($schoolLogo && file_exists(public_path($schoolLogo))) {
             $logoPath = public_path($schoolLogo);
        }

        $selectedColumns = $request->input('columns');
        if (is_string($selectedColumns)) {
            $selectedColumns = explode(',', $selectedColumns);
        }
        if (empty($selectedColumns)) {
            $selectedColumns = ['employee_id', 'full_name', 'designation', 'service_grade', 'appointment_date', 'subject'];
        }

        $reportType = $request->input('report_type', 'list');

        if ($reportType === 'timetable') {
            return $this->printAllTimetables();
        }

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.teacher-list', [
            'teachers' => $teachers,
            'schoolName' => $schoolName,
            'schoolLogo' => $logoPath,
            'selectedColumns' => $selectedColumns,
            'reportType' => $reportType,
        ]);

        if (count($selectedColumns) > 6 || $reportType === 'signature') {
            $pdf->setPaper('a4', 'landscape');
        }

        $filename = $reportType === 'signature' ? 'teacher-signature-sheet.pdf' : 'staff-directory.pdf';
        return $pdf->download($filename);
    }
    
    private function syncDynamicSubjects(?array $subjects)
    {
        if (empty($subjects)) return;

        foreach ($subjects as $name) {
            \App\Models\Subject::firstOrCreate(
                ['name' => $name],
                [
                    // Generate a simple code if one doesn't exist
                    'code' => strtoupper(substr($name, 0, 4)), 
                    // Assign a random color
                    'color' => '#' . str_pad(dechex(mt_rand(0, 0xFFFFFF)), 6, '0', STR_PAD_LEFT),
                    'category' => 'other',
                    'category_label' => 'Other',
                    'is_custom' => true,
                ]
            );
        }
    }

    private function getServiceGrades()
    {
        $dbGrades = Teacher::distinct()->whereNotNull('service_grade')->pluck('service_grade')->toArray();
        $defaultGrades = [
            'Class 1', 'Class 2-I', 'Class 2-II', 'Class 3-I', 'Class 3-II', 'Intern'
        ];
        
        $finalGrades = $defaultGrades;
        
        foreach ($dbGrades as $grade) {
            if (in_array($grade, $finalGrades)) continue;
            
            // Check for potential duplicates (e.g. "3-I" vs "Class 3-I")
            $isDuplicate = false;
            foreach ($defaultGrades as $def) {
                // If the default ends with the grade (e.g. "Class 3-I" ends with "3-I") 
                // AND the grade is not just a common substring like "Class"
                if ($def !== $grade && str_ends_with($def, " $grade")) {
                    $isDuplicate = true;
                    break;
                }
                // Handle exact match without space if ever needed, but "Class 3-I" has space
            }
            
            if (!$isDuplicate) {
                $finalGrades[] = $grade;
            }
        }
        
        sort($finalGrades);
        return array_values(array_unique($finalGrades));
    }
    private function printAllTimetables()
    {
        set_time_limit(300); // Allow more time for large reports

        $teachers = Teacher::where('status', 'Active')
            ->orderBy('employee_id')
            ->get();

        $currentYear = \App\Models\AcademicYear::current();
        $timetableEntries = \App\Models\TimetableEntry::with(['subject', 'schoolClass'])
            ->whereIn('teacher_id', $teachers->pluck('id'))
            ->when($currentYear, function($q) use ($currentYear) {
                $q->where(function($sq) use ($currentYear) {
                    $sq->where('academic_year_id', $currentYear->id)
                       ->orWhereNull('academic_year_id');
                });
            })
            ->get();
            
        // Get all unavailabilities for context
        $unavailabilities = \App\Models\TeacherUnavailability::whereIn('teacher_id', $teachers->pluck('id'))
            ->get();

        $days = \App\Models\WeekDay::where('is_working_day', true)->orderBy('day_number')->get();
        $periods = \App\Models\TimeSlot::where('is_break', false)->where('is_assembly', false)->orderBy('slot_number')->get();
        
        $settings = \App\Models\Setting::all()->pluck('value', 'key');
        $schoolName = $settings['school_name'] ?? 'School Management System';

        return view('print.bulk-teacher-timetables', [
            'teachers' => $teachers,
            'timetableEntries' => $timetableEntries,
            'unavailabilities' => $unavailabilities,
            'days' => $days,
            'periods' => $periods,
            'schoolName' => $schoolName,
        ]);
    }
}
