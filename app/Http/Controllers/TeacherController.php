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
        $query = Teacher::query()->with('subjects'); // Eager load subjects

        // Status Filter
        $status = $request->input('status', 'Active');
        $query->where('status', $status);
        
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                  ->orWhere('employee_id', 'like', "%{$search}%")
                  ->orWhere('nic', 'like', "%{$search}%");
            });
        }

        return Inertia::render('Teachers/Index', [
            'teachers' => $query->latest()->paginate(10)->withQueryString(),
            'filters' => $request->only(['search', 'status']),
        ]);
    }

    public function show(Teacher $teacher)
    {
        $teacher->load('subjects');

        // Get allocations for this teacher
        $allocations = \App\Models\ClassSubjectTeacher::where('teacher_id', $teacher->id)
            ->with(['subject', 'schoolClass.grade'])
            ->get()
            ->map(fn($a) => [
                'subject' => $a->subject->name ?? '-',
                'class' => $a->schoolClass->name ?? '-',
                'grade' => $a->schoolClass->grade->name ?? '-',
            ]);

        // Calculate workload
        $timetableCount = \App\Models\TimetableEntry::where('teacher_id', $teacher->id)->count();

        return Inertia::render('Teachers/Show', [
            'teacher' => $teacher,
            'allocations' => $allocations,
            'weeklyPeriods' => $timetableCount,
        ]);
    }

    public function create()
    {
        // 1. Fetch distict existing values
        // Strategy for JSON: Fetch all, pluck, flatten, unique
        $allSubjects = Teacher::whereNotNull('subject')->pluck('subject')->flatten()->toArray();
        $dbSubjects = array_values(array_unique($allSubjects));

        $dbGrades = Teacher::distinct()->whereNotNull('service_grade')->pluck('service_grade')->toArray();

        // 2. Define defaults
        $defaultSubjects = [
            'Sinhala', 'English', 'Mathematics', 'Science', 'History', 'Religion', 
            'Information Technology', 'Tamil', 'Geography', 'Civics', 'Health Science', 
            'Art', 'Music', 'Dancing'
        ];
        
        $defaultGrades = [
            'Class 1', 'Class 2-I', 'Class 2-II', 'Class 3-I', 'Class 3-II', 'Intern'
        ];

        // 3. Merge and Unique
        $subjects = array_values(array_unique(array_merge($defaultSubjects, $dbSubjects)));
        $grades = array_values(array_unique(array_merge($defaultGrades, $dbGrades)));

        sort($subjects);
        sort($grades);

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

            'employee_id'     => 'required|unique:teachers',
            'emp_number'      => 'nullable|string|max:50', // Official Government Emp Number
            'epf_no'          => 'nullable|string',
            'pension_no'      => 'nullable|string',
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

        Teacher::create([
            'title'            => $validated['title'],
            'full_name'        => $validated['full_name'],
            'nic'              => $validated['nic'],
            'gender'           => $validated['gender'],
            'dob'              => $validated['dob'],
            'address'          => $validated['address'],
            'phone'            => $validated['phone'],
            'email'            => $request->email,

            'employee_id'      => $validated['employee_id'],
            'emp_number'       => $request->emp_number,
            'epf_no'           => $request->epf_no,
            'pension_no'       => $request->pension_no,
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
        // 1. Fetch distict existing values
        $allSubjects = Teacher::whereNotNull('subject')->pluck('subject')->flatten()->toArray();
        $dbSubjectsClean = array_values(array_unique($allSubjects));

        $dbGrades = Teacher::distinct()->whereNotNull('service_grade')->pluck('service_grade')->toArray();

        // 2. Define defaults
        $defaultSubjects = [
            'Sinhala', 'English', 'Mathematics', 'Science', 'History', 'Religion', 
            'Information Technology', 'Tamil', 'Geography', 'Civics', 'Health Science', 
            'Art', 'Music', 'Dancing'
        ];
        
        $defaultGrades = [
            'Class 1', 'Class 2-I', 'Class 2-II', 'Class 3-I', 'Class 3-II', 'Intern'
        ];

        // 3. Merge and Unique
        $subjects = array_values(array_unique(array_merge($defaultSubjects, $dbSubjectsClean)));
        $grades = array_values(array_unique(array_merge($defaultGrades, $dbGrades)));

        sort($subjects);
        sort($grades);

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

            'employee_id'     => 'required|unique:teachers,employee_id,' . $teacher->id,
            'emp_number'      => 'nullable|string|max:50', // Official Government Emp Number
            'epf_no'          => 'nullable|string',
            'pension_no'      => 'nullable|string',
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

        $teacher->update([
            'title'            => $validated['title'],
            'full_name'        => $validated['full_name'],
            'nic'              => $validated['nic'],
            'gender'           => $validated['gender'],
            'dob'              => $validated['dob'],
            'address'          => $validated['address'],
            'phone'            => $validated['phone'],
            'email'            => $request->email,

            'employee_id'      => $validated['employee_id'],
            'emp_number'       => $request->emp_number,
            'epf_no'           => $request->epf_no,
            'pension_no'       => $request->pension_no,
            'designation'      => $validated['designation'],
            'service_grade'    => $validated['service_grade'],
            'subject'          => $request->subject,
            'appointment_date' => $validated['appointment_date'],
            'date_joined_school' => $validated['date_joined_school'],

            'photo_path'       => $path,
        ]);

        return redirect()->route('teachers.index')->with('success', 'Teacher details updated successfully.');
    }

    public function destroy(Teacher $teacher)
    {
        if ($teacher->photo_path) {
            $relativePath = str_replace('storage/', '', $teacher->photo_path);
            if (Storage::disk('public')->exists($relativePath)) {
                Storage::disk('public')->delete($relativePath);
            }
        }
        $teacher->delete();
        return redirect()->route('teachers.index')->with('success', 'Teacher removed successfully.');
    }

    public function exportPdf(Request $request)
    {
        // Fetch teachers ordered by service grade or ID
        $teachers = Teacher::orderBy('employee_id')->get();

        // Fetch Dynamic Settings
        $settings = \App\Models\Setting::all()->pluck('value', 'key');
        $schoolName = $settings['school_name'] ?? 'School Management System';
        $schoolLogo = $settings['school_logo'] ?? null;

        $logoPath = null;
        if ($schoolLogo && file_exists(public_path($schoolLogo))) {
             $logoPath = public_path($schoolLogo);
        }

        // Get selected columns (default to all if not specified)
        $selectedColumns = $request->input('columns');
        if (is_string($selectedColumns)) {
            $selectedColumns = explode(',', $selectedColumns);
        }
        if (empty($selectedColumns)) {
            $selectedColumns = ['employee_id', 'full_name', 'designation', 'service_grade', 'appointment_date', 'subject'];
        }

        // Report type: 'list' or 'signature'
        $reportType = $request->input('report_type', 'list');

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.teacher-list', [
            'teachers' => $teachers,
            'schoolName' => $schoolName,
            'schoolLogo' => $logoPath,
            'selectedColumns' => $selectedColumns,
            'reportType' => $reportType,
        ]);

        // Set paper orientation based on column count
        if (count($selectedColumns) > 6 || $reportType === 'signature') {
            $pdf->setPaper('a4', 'landscape');
        }

        $filename = $reportType === 'signature' ? 'teacher-signature-sheet.pdf' : 'staff-directory.pdf';
        return $pdf->download($filename);
    }
}
