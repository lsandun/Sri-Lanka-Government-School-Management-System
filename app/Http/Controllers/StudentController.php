<?php

namespace App\Http\Controllers;

use App\Models\Student;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\File;

class StudentController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->input('status', 'Active');

        if ($status === 'trashed') {
            $query = Student::onlyTrashed();
        } else {
            $query = Student::query()->where('status', $status);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                  ->orWhere('index_number', 'like', "%{$search}%")
                  ->orWhere('guardian_name', 'like', "%{$search}%")
                  ->orWhere('contact_number', 'like', "%{$search}%");
            });
        }

        if ($request->filled('grade')) {
            $query->where('grade', $request->grade);
        }

        if ($request->filled('class')) {
            $class = $request->class;
            // Handle both "A" and "6-A" formats (Legacy data support)
            $query->where(function($q) use ($class) {
                $q->where('class', $class)
                  ->orWhere('class', 'LIKE', "%-{$class}");
            });
        }

        $trashedCount = Student::onlyTrashed()->count();

        // Fetch active grades from settings
        $settings = \App\Models\SystemSetting::where('key', 'active_grades')->first();
        // Ensure it is a plain array (list)
        $activeGrades = $settings ? array_values((array)$settings->value) : range(1, 13); // Default to 1-13 if not set

        \Illuminate\Support\Facades\Log::info('Active Grades sent to Student Index:', ['grades' => $activeGrades]);

        return Inertia::render('Students/Index', [
            'students' => $query->latest()->paginate(10)->withQueryString(),
            'filters' => $request->only(['grade', 'class', 'status', 'search']),
            'trashedCount' => $trashedCount,
            'activeGrades' => $activeGrades,
        ]);
    }

    public function markAsLeft(Request $request, Student $student)
    {
        $validated = $request->validate([
            'leaving_date' => 'required|date',
            'leaving_reason' => 'required|string|max:255',
        ]);

        $student->update([
            'status' => 'Left',
            'leaving_date' => $validated['leaving_date'],
            'leaving_reason' => $validated['leaving_reason'],
        ]);

        return redirect()->back()->with('success', 'Student marked as left successfully.');
    }

    public function exportPdf(Request $request)
    {
        $query = Student::query();

        if ($request->filled('grade')) {
            $query->where('grade', $request->grade);
        }

        if ($request->filled('class')) {
            $class = $request->class;
            // Handle both "A" and "6-A" formats for PDF export too
            $query->where(function($q) use ($class) {
                $q->where('class', $class)
                  ->orWhere('class', 'LIKE', "%-{$class}");
            });
        }

        $students = $query->orderBy('grade')->orderBy('class')->orderBy('index_number')->get();

        $type = $request->input('report_type', 'class_list');
        
        $settings = \App\Models\Setting::all()->pluck('value', 'key');
        $schoolName = $settings['school_name'] ?? 'School Management System';
        $schoolLogo = $settings['school_logo'] ?? null;
        $logoPath = null;
        if ($schoolLogo && file_exists(public_path($schoolLogo))) {
             $logoPath = public_path($schoolLogo);
        }

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.student-list', [
            'students' => $students,
            'grade' => $request->grade,
            'class' => $request->class,
            'type' => $type,
            'schoolName' => $schoolName,
            'schoolLogo' => $logoPath,
        ]);

        return $pdf->download('student-report-' . $type . '.pdf');
    }

    public function show(Student $student)
    {
        return Inertia::render('Students/Show', [
            'student' => $student,
        ]);
    }

    public function create()
    {
        return Inertia::render('Students/Create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'index_number' => 'required|unique:students',
            'full_name'    => 'required|string|max:255',
            'grade'        => 'required',
            'class'        => 'nullable',
            'dob'          => 'nullable|date',
            'gender'       => 'nullable',
            'address'      => 'nullable',
            'guardian_name'  => 'nullable',
            'admission_date' => 'required|date',
            'contact_number' => ['nullable', 'regex:/^0[0-9]{9}$/'],
            'parent_email' => 'nullable|email',
            'photo'        => 'nullable|image|max:2048',
        ], [
            'contact_number.regex' => 'Phone number must be a valid 10-digit Sri Lankan number (e.g., 07XXXXXXXX or 011XXXXXXX).'
        ]);

        $path = null;
        if ($request->hasFile('photo')) {
            $path = $request->file('photo')->store('students', 'public');
            $path = 'storage/' . $path; 
        }

        Student::create([
            'index_number' => $validated['index_number'],
            'full_name'    => $validated['full_name'],
            'grade'        => $validated['grade'],
            'class'        => $request->class,
            'dob'          => $request->dob,
            'gender'       => $request->gender,
            'address'      => $request->address,
            'guardian_name'  => $request->guardian_name,
            'admission_date' => $validated['admission_date'],
            'contact_number' => $request->contact_number,
            'parent_email' => $request->parent_email,
            'photo_path'   => $path,
            'sync_source'  => 'manual',
            'status'       => 'Active'
        ]);

        return redirect()->route('students.index')->with('success', 'Student registered successfully.');
    }

    public function edit(Student $student)
    {
        return Inertia::render('Students/Edit', [
            'student' => $student
        ]);
    }

    public function update(Request $request, Student $student)
    {
        $validated = $request->validate([
            'index_number' => 'required|unique:students,index_number,' . $student->id,
            'full_name'    => 'required|string|max:255',
            'grade'        => 'required',
            'class'        => 'nullable',
            'dob'          => 'nullable|date',
            'gender'       => 'nullable',
            'address'      => 'nullable',
            'guardian_name'  => 'nullable',
            'admission_date' => 'required|date',
            'contact_number' => ['nullable', 'regex:/^0[0-9]{9}$/'],
            'parent_email' => 'nullable|email',
            'photo'        => 'nullable|image|max:2048',
        ], [
            'contact_number.regex' => 'Phone number must be a valid 10-digit Sri Lankan number (e.g., 07XXXXXXXX or 011XXXXXXX).'
        ]);

        $path = $student->photo_path;
        if ($request->hasFile('photo')) {
            if ($student->photo_path) {
                $relativePath = str_replace('storage/', '', $student->photo_path);
                Storage::disk('public')->delete($relativePath);
            }
            $newPath = $request->file('photo')->store('students', 'public');
            $path = 'storage/' . $newPath;
        }

        $student->update([
            'index_number' => $validated['index_number'],
            'full_name'    => $validated['full_name'],
            'grade'        => $validated['grade'],
            'class'        => $request->class,
            'dob'          => $request->dob,
            'gender'       => $request->gender,
            'address'      => $request->address,
            'guardian_name'  => $request->guardian_name,
            'admission_date' => $validated['admission_date'],
            'contact_number' => $request->contact_number,
            'parent_email' => $request->parent_email,
            'photo_path'   => $path,
            'status'       => 'Active'
        ]);

        return redirect()->route('students.index')->with('success', 'Student details updated successfully.');
    }

    /** Soft delete - moves to trash (recoverable within 30 days) */
    public function destroy(Student $student)
    {
        $student->delete();
        return redirect()->route('students.index')->with('success', 'Student moved to Trash. Can be restored within 30 days.');
    }

    /** Restore a soft-deleted student */
    public function restore(int $id)
    {
        $student = Student::onlyTrashed()->findOrFail($id);
        $student->restore();
        return redirect()->route('students.index', ['status' => 'trashed'])->with('success', 'Student restored successfully.');
    }

    /** Permanently delete a soft-deleted student */
    public function forceDestroy(int $id)
    {
        $student = Student::onlyTrashed()->findOrFail($id);
        if ($student->photo_path && File::exists(public_path($student->photo_path))) {
            File::delete(public_path($student->photo_path));
        }
        $student->forceDelete();
        return redirect()->route('students.index', ['status' => 'trashed'])->with('success', 'Student permanently deleted.');
    }
}
