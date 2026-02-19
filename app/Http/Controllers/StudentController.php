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
        // 1. Fetch active grades from settings FIRST
        $settings = \App\Models\SystemSetting::where('key', 'active_grades')->first();
        $activeGrades = $settings ? array_values((array)$settings->value) : range(1, 13);
        sort($activeGrades, SORT_NUMERIC); // Ensure grades are sorted numerically (1, 2, ... 13)
        \Illuminate\Support\Facades\Log::info('Active Grades sent to Student Index:', ['grades' => $activeGrades]);

        $status = $request->input('status', 'Active');

        if ($status === 'trashed') {
            $query = Student::onlyTrashed();
        } else {
            $query = Student::query()->where('status', $status);
        }

        // 2. Apply Active Grades Filter (Global for this page)
        // If the user hasn't selected a specific grade (or even if they have, we validate it essentially),
        // we ensure we only show students from the active grades.
        if (!$request->filled('grade')) {
            $query->whereIn('grade', $activeGrades);
        } else {
            // If user selected a grade, we trust the dropdown (which is filtered by activeGrades)
            // but we could also enforce it here:
            $query->where('grade', $request->grade);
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

        if ($request->filled('class')) {
            $class = $request->class;
            // Handle both "A" and "6-A" formats (Legacy data support)
            $query->where(function($q) use ($class) {
                $q->where('class', $class)
                  ->orWhere('class', 'LIKE', "%-{$class}");
            });
        }

        $trashedCount = Student::onlyTrashed()->count();

        // Calculate Class Breakdown if a Grade is selected (but not a Class)
        $classBreakdown = [];
        if ($request->filled('grade') && !$request->filled('class')) {
            $classBreakdown = Student::where('status', 'Active')
                ->where('grade', $request->grade)
                ->selectRaw('class, count(*) as count')
                ->groupBy('class')
                ->orderBy('class')
                ->pluck('count', 'class');
        }

        return Inertia::render('Students/Index', [
            'students' => $query->latest()->paginate(10)->withQueryString(),
            'filters' => $request->only(['grade', 'class', 'status', 'search']),
            'trashedCount' => $trashedCount,
            'activeGrades' => $activeGrades,
            'classBreakdown' => $classBreakdown,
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
        
        // NativePHP Image Handling for PDF
        if ($schoolLogo) {
             // If it's stored in storage/app/public/images/settings/...
             // We need the absolute path for DOMPDF
             $relativePath = str_replace('storage/', '', $schoolLogo);
             $absolutePath = storage_path('app/public/' . $relativePath);
             
             if (file_exists($absolutePath)) {
                 $logoPath = $absolutePath;
             } elseif (file_exists(public_path($schoolLogo))) {
                 // Fallback for old images
                 $logoPath = public_path($schoolLogo);
             }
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

    public function exportProfilePdf(Student $student)
    {
        $settings = \App\Models\Setting::all()->pluck('value', 'key');
        $schoolName = $settings['school_name'] ?? 'School Management System';
        $schoolLogo = $settings['school_logo'] ?? null;
        $logoPath = null;
        
        // NativePHP Image Handling for PDF
        if ($schoolLogo) {
             $relativePath = str_replace('storage/', '', $schoolLogo);
             $absolutePath = storage_path('app/public/' . $relativePath);
             if (file_exists($absolutePath)) {
                 $logoPath = $absolutePath;
             } elseif (file_exists(public_path($schoolLogo))) {
                 $logoPath = public_path($schoolLogo);
             }
        }
        
        // Student Photo handling
        $studentPhotoPath = null;
        if ($student->photo_path) {
             $relativePath = str_replace('storage/', '', $student->photo_path);
             $absolutePath = storage_path('app/public/' . $relativePath);
             if (file_exists($absolutePath)) {
                 $studentPhotoPath = $absolutePath;
             }
        }

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.student-profile', [
            'student' => $student,
            'schoolName' => $schoolName,
            'schoolLogo' => $logoPath,
            'studentPhoto' => $studentPhotoPath
        ]);

        return $pdf->download('student-profile-' . $student->index_number . '.pdf');
    }

    public function show(Student $student)
    {
        return Inertia::render('Students/Show', [
            'student' => $student,
        ]);
    }

    public function create()
    {
        $existingClasses = Student::whereNotNull('class')
            ->where('class', '!=', '')
            ->distinct()
            ->pluck('class')
            ->sort(SORT_NATURAL)
            ->values();

        $settings = \App\Models\SystemSetting::where('key', 'active_grades')->first();
        $activeGrades = $settings ? array_values((array)$settings->value) : range(1, 13);
        sort($activeGrades, SORT_NUMERIC);

        return Inertia::render('Students/Create', [
            'existingClasses' => $existingClasses,
            'activeGrades' => $activeGrades
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'index_number' => 'required|unique:students',
            'full_name'    => 'required|string|max:255',
            'grade'        => 'required',
            'class'        => 'nullable|string|max:255', // Explicitly allow any string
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
            // Store directly to storage/app/public/images/students
            $path = $request->file('photo')->store('images/students', 'public');
            // We save relative path 'images/students/xyz.jpg' effectively if we don't prepend 'storage/'
            // BUT existing logic expects 'storage/' prefix or we adjust accessors.
            // Let's stick to the convention used in 'local-image' route: 'images/students/xyz.jpg'
            // But we need to be careful about what existing views expect.
            // For now, let's just save the path relative to 'public' disk root.
            // $path will be 'images/students/filename.hash'
        }

        Student::create([
            'index_number' => $validated['index_number'],
            'full_name'    => $validated['full_name'],
            'grade'        => $validated['grade'],
            'class'        => $validated['class'],
            'dob'          => $request->dob,
            'gender'       => $request->gender,
            'address'      => $request->address,
            'guardian_name'  => $request->guardian_name,
            'admission_date' => $validated['admission_date'],
            'contact_number' => $request->contact_number,
            'parent_email' => $request->parent_email,
            'photo_path'   => $path, // No 'storage/' prefix needed for our new helper, but legacy might break? We will update frontend.
            'sync_source'  => 'manual',
            'status'       => 'Active'
        ]);

        return redirect()->route('students.index')->with('success', 'Student registered successfully.');
    }

    public function edit(Student $student)
    {
        $existingClasses = Student::whereNotNull('class')
            ->where('class', '!=', '')
            ->distinct()
            ->pluck('class')
            ->sort(SORT_NATURAL)
            ->values();

        $settings = \App\Models\SystemSetting::where('key', 'active_grades')->first();
        $activeGrades = $settings ? array_values((array)$settings->value) : range(1, 13);
        sort($activeGrades, SORT_NUMERIC);

        return Inertia::render('Students/Edit', [
            'student' => $student,
            'existingClasses' => $existingClasses,
            'activeGrades' => $activeGrades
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
                // Delete old photo
                $oldPath = $student->photo_path;
                // Handle legacy 'storage/' prefix if present
                $relativePath = str_replace('storage/', '', $oldPath);
                
                if (Storage::disk('public')->exists($relativePath)) {
                    Storage::disk('public')->delete($relativePath);
                }
            }
            // Store new photo in images/students directory
            $path = $request->file('photo')->store('images/students', 'public');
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

    public function getClasses(Request $request, $gradeName)
    {
        $status = $request->input('status', 'Active');
        $studentClasses = [];

        $query = Student::whereNotNull('class')
            ->where('class', '!=', '');

        // Filter by status to ensure we only show classes relevant to the current view
        if ($status === 'trashed') {
            $query->onlyTrashed();
        } else {
            $query->where('status', $status);
        }

        if ($gradeName !== 'all') {
            $query->where('grade', $gradeName);
        }

        $studentClasses = $query->distinct()
            ->pluck('class')
            ->toArray();

        // Sort the classes naturally
        $uniqueClasses = array_unique($studentClasses);
        sort($uniqueClasses, SORT_NATURAL);
        
        return response()->json(array_values($uniqueClasses));
    }

    public function exportProfilePdf(Student $student)
    {
        $settings = \App\Models\Setting::all()->pluck('value', 'key');
        $schoolName = $settings['school_name'] ?? 'School Management System';
        $schoolLogo = $settings['school_logo'] ?? null;
        $logoPath = null;
        if ($schoolLogo && file_exists(public_path($schoolLogo))) {
             $logoPath = public_path($schoolLogo);
        }

        // Handle Photo Path for PDF (needs absolute path for dompdf)
        $photoPath = null;
        if ($student->photo_path) {
            $cleanedPath = str_replace('storage/', '', $student->photo_path);
            $fullPath = storage_path('app/public/' . $cleanedPath);
            if (file_exists($fullPath)) {
                $photoPath = $fullPath;
            }
        }

        // Handle School Logo for PDF (needs absolute path)
        $logoPath = null;
        if ($schoolLogo) {
             // schoolLogo is stored as 'storage/settings/logo.png'
             $cleanedLogoPath = str_replace('storage/', '', $schoolLogo);
             $fullLogoPath = storage_path('app/public/' . $cleanedLogoPath);
             if (file_exists($fullLogoPath)) {
                 $logoPath = $fullLogoPath;
             }
        }

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.student-profile', [
            'student' => $student,
            'schoolName' => $schoolName,
            'schoolLogo' => $logoPath,
            'photoPath' => $photoPath,
            'age' => $this->calculateAge($student->dob),
        ]);

        return $pdf->download('Student_Profile_' . $student->index_number . '.pdf');
    }

    private function calculateAge($dob) {
        if (!$dob) return null;
        $birth = new \DateTime($dob);
        $now = new \DateTime();
        return $now->diff($birth)->y;
    }
}
