<?php

use App\Http\Controllers\StudentController;
use App\Http\Controllers\TeacherController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExamController;
use App\Http\Controllers\AcademicYearController;
use App\Http\Controllers\GoogleSheetController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\AllocationController;
use App\Http\Controllers\TimetableController;
use App\Http\Controllers\PrintController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ResultAnalysisController;
use App\Http\Controllers\TeacherUnavailabilityController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

Route::get('/', function () {
    // Force logout if user is already authenticated but hits the login page
    if (Auth::check()) {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();
    }

    return Inertia::render('Auth/Login', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'status' => session('status'),
    ]);
})->name('login');

Route::middleware('guest')->group(function () {
    Route::post('/', function (Request $request) {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (Auth::attempt($credentials, false)) {
            $request->session()->regenerate();

            // Role-based redirection
            $role = Auth::user()->role;
            
            if ($role === 'Principal') {
                return redirect()->intended('/principal/dashboard');
            } elseif ($role === 'Assistant') {
                return redirect()->intended('/assistant/dashboard');
            }

            return redirect()->intended('dashboard');
        }

        throw ValidationException::withMessages([
            'email' => 'The provided credentials do not match our records.',
        ]);
    });
});

Route::middleware(['auth'])->group(function () {
    // Dashboard
    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/principal/dashboard', [DashboardController::class, 'index'])->name('principal.dashboard');
    Route::get('/assistant/dashboard', [DashboardController::class, 'index'])->name('assistant.dashboard');

    // ============ PROFILE ============
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'updateProfile'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    Route::post('/logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/');
    })->name('logout');

    // ============ STUDENTS ============
    Route::get('/students', [StudentController::class, 'index'])->name('students.index');
    Route::get('/students/export-pdf', [StudentController::class, 'exportPdf'])->name('students.pdf');
    Route::get('/students/{student}/export-profile-pdf', [StudentController::class, 'exportProfilePdf'])->name('students.export-profile-pdf');

    Route::middleware('admin')->group(function () {
        Route::get('/students/create', [StudentController::class, 'create'])->name('students.create');
        Route::post('/students', [StudentController::class, 'store'])->name('students.store');
        Route::get('/students/{student}/edit', [StudentController::class, 'edit'])->name('students.edit');
        Route::patch('/students/{student}', [StudentController::class, 'update'])->name('students.update');
        Route::delete('/students/{student}', [StudentController::class, 'destroy'])->name('students.destroy');
        Route::patch('/students/{student}/leave', [StudentController::class, 'markAsLeft'])->name('students.leave');
        // Soft delete management (uses explicit ID to work with trashed records)
        Route::patch('/students/restore/{id}', [StudentController::class, 'restore'])->name('students.restore');
        Route::delete('/students/force/{id}', [StudentController::class, 'forceDestroy'])->name('students.force-destroy');
    });

    // Public API for fetching classes (used in filters)
    Route::get('/students/classes/{grade}', [StudentController::class, 'getClasses'])->name('students.classes');

    Route::get('/students/{student}', [StudentController::class, 'show'])->name('students.show');

    // ============ TEACHERS ============
    Route::get('/teachers', [TeacherController::class, 'index'])->name('teachers.index');
    Route::get('/teachers/export-pdf', [TeacherController::class, 'exportPdf'])->name('teachers.pdf');

    Route::middleware('admin')->group(function () {
        Route::get('/teachers/create', [TeacherController::class, 'create'])->name('teachers.create');
        Route::post('/teachers', [TeacherController::class, 'store'])->name('teachers.store');
        Route::get('/teachers/{teacher}/edit', [TeacherController::class, 'edit'])->name('teachers.edit');
        Route::patch('/teachers/{teacher}', [TeacherController::class, 'update'])->name('teachers.update');
        Route::delete('/teachers/{teacher}', [TeacherController::class, 'destroy'])->name('teachers.destroy');
        // Soft delete management
        Route::patch('/teachers/restore/{id}', [TeacherController::class, 'restore'])->name('teachers.restore');
        Route::delete('/teachers/force/{id}', [TeacherController::class, 'forceDestroy'])->name('teachers.force-destroy');
    });

    Route::get('/teachers/{teacher}', [TeacherController::class, 'show'])->name('teachers.show');

    // ============ TEACHER UNAVAILABILITY (Admin Only) ============
    Route::middleware('admin')->prefix('teacher-unavailability')->name('teacher-unavailability.')->group(function () {
        Route::get('/', [TeacherUnavailabilityController::class, 'index'])->name('index');
        Route::get('/grid-data', [TeacherUnavailabilityController::class, 'getGridData'])->name('grid-data');
        Route::post('/toggle', [TeacherUnavailabilityController::class, 'toggle'])->name('toggle');
        Route::post('/bulk-update', [TeacherUnavailabilityController::class, 'bulkUpdate'])->name('bulk-update');
        Route::post('/clear', [TeacherUnavailabilityController::class, 'clear'])->name('clear');
    });

    // ============ EXAMS & RESULTS ============
    Route::get('/exams', [ExamController::class, 'index'])->name('exams.index');

    Route::middleware('admin')->group(function () {
        Route::get('/exams/create', [ExamController::class, 'create'])->name('exams.create');
        Route::post('/exams', [ExamController::class, 'store'])->name('exams.store');
        Route::get('/exams/{exam}/enter-results', [ExamController::class, 'enterResults'])->name('exams.enter-results');
        Route::post('/exams/{exam}/results', [ExamController::class, 'addResults'])->name('exams.add-results');
        Route::post('/exams/{exam}/import-results', [ExamController::class, 'importResults'])->name('exams.import-results');
        Route::delete('/exams/{exam}', [ExamController::class, 'destroy'])->name('exams.destroy');
    });

    Route::get('/exams/{exam}', [ExamController::class, 'show'])->name('exams.show');
    Route::get('/exams/{exam}/pdf', [ExamController::class, 'exportPdf'])->name('exams.pdf');

    // ============ RESULT ANALYSIS (standalone upload & analyze) ============
    Route::get('/result-analysis', [ResultAnalysisController::class, 'index'])->name('result-analysis.index');
    Route::middleware('admin')->group(function () {
        Route::post('/result-analysis/upload', [ResultAnalysisController::class, 'upload'])->name('result-analysis.upload');
        Route::post('/result-analysis/analyze', [ResultAnalysisController::class, 'analyze'])->name('result-analysis.analyze');
        Route::get('/result-analysis/subject-codes', [ResultAnalysisController::class, 'subjectCodes'])->name('result-analysis.subject-codes');
    });

    // ============ ACADEMIC YEAR (Admin Only) ============
    Route::middleware('admin')->prefix('academic-years')->name('academic-years.')->group(function () {
        Route::get('/', [AcademicYearController::class, 'index'])->name('index');
        Route::post('/', [AcademicYearController::class, 'store'])->name('store');
        Route::post('/{academicYear}/set-active', [AcademicYearController::class, 'setActive'])->name('set-active');
        Route::patch('/{academicYear}/term', [AcademicYearController::class, 'updateTerm'])->name('update-term');
        Route::delete('/{academicYear}', [AcademicYearController::class, 'destroy'])->name('destroy');
    });

    // ============ GOOGLE SHEETS ============
    Route::middleware('admin')->prefix('google-sheets')->name('google-sheets.')->group(function () {
        Route::get('/', [GoogleSheetController::class, 'index'])->name('index');
        Route::post('/', [GoogleSheetController::class, 'store'])->name('store');
        Route::post('/{config}/sync', [GoogleSheetController::class, 'sync'])->name('sync');
        Route::get('/{config}/preview', [GoogleSheetController::class, 'preview'])->name('preview');
        Route::delete('/{config}', [GoogleSheetController::class, 'destroy'])->name('destroy');
        Route::get('/export', [GoogleSheetController::class, 'export'])->name('export');
        Route::get('/download-template', [GoogleSheetController::class, 'downloadTemplate'])->name('download-template');
        Route::post('/upload', [GoogleSheetController::class, 'upload'])->name('upload');
    });

    // ============ BACKUP (Admin Only) ============
    Route::middleware('admin')->group(function () {
        Route::get('/backup/download', [BackupController::class, 'download'])->name('backup.download');
        Route::post('/backup/restore', [BackupController::class, 'restore'])->name('backup.restore');
        Route::post('/backup/reset', [BackupController::class, 'reset'])->name('backup.reset');
    });

    // ============ SETTINGS (Admin Only) ============
    Route::middleware('admin')->group(function () {
        // Settings
        Route::get('/settings/edit', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');
        Route::put('/settings/password', [SettingsController::class, 'updatePassword'])->name('settings.password.update');
        Route::put('/settings/email', [SettingsController::class, 'updateEmailSettings'])->name('settings.email.update');
        
        // Subject Management
        Route::get('/subjects', [App\Http\Controllers\SubjectController::class, 'index'])->name('subjects.index');
        Route::post('/subjects', [App\Http\Controllers\SubjectController::class, 'store'])->name('subjects.store');
        Route::put('/subjects/{subject}', [App\Http\Controllers\SubjectController::class, 'update'])->name('subjects.update');
        Route::delete('/subjects/{subject}', [App\Http\Controllers\SubjectController::class, 'destroy'])->name('subjects.destroy');
    });

    // ============ ALLOCATIONS ============
    Route::prefix('allocations')->name('allocations.')->group(function () {
        Route::get('/', [AllocationController::class, 'index'])->name('index');
        Route::get('/page-data', [AllocationController::class, 'getPageData'])->name('page-data');
        Route::get('/matrix', [AllocationController::class, 'getMatrix'])->name('matrix');
        Route::get('/suggest-teachers', [AllocationController::class, 'suggestTeachers'])->name('suggest-teachers');
        Route::get('/teachers-for-subject', [AllocationController::class, 'getTeachersForSubject'])->name('teachers-for-subject');

        Route::middleware('admin')->group(function () {
            Route::post('/assign', [AllocationController::class, 'assignTeacher'])->name('assign');
            Route::delete('/assignment', [AllocationController::class, 'removeAssignment'])->name('assignment');
            Route::post('/batch-assign-classes', [AllocationController::class, 'batchAssignToClasses'])->name('batch-assign-classes');
            Route::post('/batch-assign-grade', [AllocationController::class, 'batchAssignToGrade'])->name('batch-assign-grade');
            Route::post('/auto-assign-grade', [AllocationController::class, 'autoAssignGrade'])->name('auto-assign-grade');
            Route::post('/clear-grade', [AllocationController::class, 'clearGrade'])->name('clear-grade');
            Route::post('/add-subject', [AllocationController::class, 'addSubjectToGrade'])->name('add-subject');
            Route::delete('/remove-subject', [AllocationController::class, 'removeSubjectFromGrade'])->name('remove-subject');
            Route::post('/class', [AllocationController::class, 'storeClass'])->name('class.store');
            Route::put('/class/{id}', [AllocationController::class, 'updateClassName'])->name('class.update');
            Route::delete('/class/{id}', [AllocationController::class, 'deleteClass'])->name('class.delete');
        });
    });

    // ============ TIMETABLE ============
    Route::middleware(['auth'])->prefix('timetable')->name('timetable.')->group(function () {
        Route::get('/', [TimetableController::class, 'index'])->name('index');
        Route::get('/page-data', [TimetableController::class, 'getPageData'])->name('page-data');
        Route::get('/class', [TimetableController::class, 'getTimetable'])->name('class');
        Route::get('/check-conflicts', [TimetableController::class, 'checkConflicts']);
        Route::get('/slot-unavailability', [TimetableController::class, 'getSlotUnavailability'])->name('slot-unavailability');
        Route::get('/print-view', [PrintController::class, 'printView'])->name('print-view');

        Route::get('/generation-status', [TimetableController::class, 'generationStatus'])->name('generation-status');

        Route::middleware('admin')->group(function () {
            Route::post('/entry', [TimetableController::class, 'addEntry'])->name('entry');
            Route::delete('/entry', [TimetableController::class, 'removeEntry'])->name('remove-entry');
            Route::post('/auto-generate', [TimetableController::class, 'autoGenerate'])->name('auto-generate');
            Route::post('/auto-generate-school', [TimetableController::class, 'autoGenerateSchool'])->name('auto-generate-school');
            Route::post('/auto-generate-grade', [TimetableController::class, 'autoGenerateGrade'])->name('auto-generate-grade');
            Route::post('/auto-generate-queued', [TimetableController::class, 'autoGenerateQueued'])->name('auto-generate-queued');
            Route::post('/fill-non-allocated', [TimetableController::class, 'fillNonAllocated'])->name('fill-non-allocated');
            Route::post('/sync-group-subjects', [TimetableController::class, 'syncGroupSubjects'])->name('sync-group-subjects');
            Route::post('/sync-aesthetics-globally', [TimetableController::class, 'syncAestheticsGlobally'])->name('sync-aesthetics-globally');
            Route::delete('/bulk-clear', [TimetableController::class, 'bulkClear'])->name('bulk-clear');
            Route::delete('/delete-all', [TimetableController::class, 'deleteAllTimetables'])->name('delete-all');
        });
    });
});


// NativePHP Universal Image Serving
// Bypasses symlinks by serving directly from storage/app/public/
Route::get('/local-image/{path}', function ($path) {
    // Prevent directory traversal
    if (strpos($path, '..') !== false) {
        abort(404);
    }
    
    $filePath = storage_path('app/public/' . $path);

    if (!file_exists($filePath)) {
        abort(404);
    }
    
    // Determine mime type
    $mimeType = File::mimeType($filePath);

    return response()->file($filePath, [
        'Content-Type' => $mimeType,
        'Cache-Control' => 'public, max-age=31536000',
    ]);
})->where('path', '.*')->name('local.image');
