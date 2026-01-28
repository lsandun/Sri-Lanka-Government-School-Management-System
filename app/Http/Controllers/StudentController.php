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
        $query = Student::query();

        // Status Filter (Default to 'Active' unless 'Left' is requested)
        $status = $request->input('status', 'Active');
        $query->where('status', $status);

        // Search Filter
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                  ->orWhere('index_number', 'like', "%{$search}%")
                  ->orWhere('parent_name', 'like', "%{$search}%")
                  ->orWhere('contact_number', 'like', "%{$search}%");
            });
        }

        if ($request->filled('grade')) {
            $query->where('grade', $request->grade);
        }

        if ($request->filled('class')) {
            $query->where('class', $request->class);
        }

        return Inertia::render('Students/Index', [
            'students' => $query->latest()->paginate(10)->withQueryString(),
            'filters' => $request->only(['grade', 'class', 'status', 'search']),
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
            $query->where('class', $request->class);
        }

        $students = $query->orderBy('grade')->orderBy('class')->orderBy('index_number')->get();

        // Determine Report Details based on type
        // Default to class_list if not specified
        $type = $request->input('report_type', 'class_list');
        
        // Fetch Dynamic Settings
        $settings = \App\Models\Setting::all()->pluck('value', 'key');
        $schoolName = $settings['school_name'] ?? 'School Management System';
        $schoolLogo = $settings['school_logo'] ?? null;
        // Adjust logo path for DomPDF (needs absolute path usually, or public_path())
        // If stored as 'storage/settings/logo.png', real path is public_path('storage/settings/logo.png')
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

        // Landscape for some reports if needed, but Portrait is standard A4
        // $pdf->setPaper('a4', 'portrait');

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
        // 1. Validate Input
        // Note: Frontend sends 'parent_name', so we validate that.
        // User requested 'parent_guardian_name' logic, but DB col is 'parent_name'.
        // We use 'parent_name' here to match what Vue sends.
        $validated = $request->validate([
            'index_number' => 'required|unique:students',
            'full_name'    => 'required|string|max:255',
            'grade'        => 'required',
            'class'        => 'nullable',
            'dob'          => 'nullable|date',
            'gender'       => 'nullable',
            'address'      => 'nullable',
            'parent_name'  => 'nullable', // Frontend sends this
            'admission_date' => 'required|date',
            'contact_number' => ['nullable', 'regex:/^0[0-9]{9}$/'],
            'parent_email' => 'nullable|email',
            'photo'        => 'nullable|image|max:2048',
        ], [
            'contact_number.regex' => 'Phone number must be a valid 10-digit Sri Lankan number (e.g., 07XXXXXXXX or 011XXXXXXX).'
        ]);

        // 2. Handle Photo Upload
        // 2. Handle Photo Upload
        $path = null;
        if ($request->hasFile('photo')) {
            // Store in storage/app/public/students (linked to public/storage/students)
            // This prevents a physical 'public/students' folder causing route conflicts.
            $path = $request->file('photo')->store('students', 'public');
            // Ensure we save the public URI path (e.g. 'storage/students/filename.jpg')
            // The default store returns 'students/filename.jpg'. 
            // We usually prepend 'storage/' in the frontend or here. 
            // Let's store just the relative path 'students/xyz.jpg' and rely on accessors or frontend 'storage/' prefix.
            // Actually, for simplicity with Inertia/Vue usually: 
            // If we use 'storage/students/xyz.jpg' in DB, we can src="/storage/students/xyz.jpg".
            // The symbolic link is public/storage -> storage/app/public.
            $path = 'storage/' . $path; 
        }

        // 3. Create Record
        Student::create([
            'index_number' => $validated['index_number'],
            'full_name'    => $validated['full_name'],
            'grade'        => $validated['grade'],
            'class'        => $request->class,
            'dob'          => $request->dob,
            'gender'       => $request->gender,
            'address'      => $request->address,
            'parent_name'  => $request->parent_name, // Mapped correctly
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
            'parent_name'  => 'nullable',
            'admission_date' => 'required|date',
            'contact_number' => ['nullable', 'regex:/^0[0-9]{9}$/'],
            'parent_email' => 'nullable|email',
            'photo'        => 'nullable|image|max:2048',
        ], [
            'contact_number.regex' => 'Phone number must be a valid 10-digit Sri Lankan number (e.g., 07XXXXXXXX or 011XXXXXXX).'
        ]);

        $path = $student->photo_path;
        if ($request->hasFile('photo')) {
            // Delete old photo if exists
            if ($student->photo_path) {
                // Remove 'storage/' prefix to get actual relative path in disk if it was stored with prefix
                // Or if we stored as 'students/xyz.jpg' and prepended 'storage/', we need to handle that.
                // Current Store logic: $path = 'storage/' . $request->file(...)->store(...)
                // So path in DB starts with 'storage/'.
                // Storage::disk('public')->delete(...) expects relative path 'students/xyz.jpg'.
                // So we remove 'storage/' from the start.
                $relativePath = str_replace('storage/', '', $student->photo_path);
                Storage::disk('public')->delete($relativePath);
            }

            // Store new photo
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
            'parent_name'  => $request->parent_name,
            'admission_date' => $validated['admission_date'],
            'contact_number' => $request->contact_number,
            'parent_email' => $request->parent_email,
            'photo_path'   => $path,
            'status'       => 'Active'
        ]);

        return redirect()->route('students.index')->with('success', 'Student details updated successfully.');
    }

    public function destroy(Student $student)
    {
        if ($student->photo_path && File::exists(public_path($student->photo_path))) {
            File::delete(public_path($student->photo_path));
        }
        $student->delete();
        return redirect()->route('students.index');
    }
}
