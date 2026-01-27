<?php

use App\Http\Controllers\StudentController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

Route::get('/', function () {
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

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();
            return redirect()->intended('dashboard');
        }

        throw ValidationException::withMessages([
            'email' => 'The provided credentials do not match our records.',
        ]);
    });
});

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', function () {
        return Inertia::render('Dashboard');
    })->name('dashboard');

    Route::post('/logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/');
    })->name('logout');

    // PDF Export Route (Must be before resource route to avoid ID conflict)
    Route::get('/students/export-pdf', [StudentController::class, 'exportPdf'])->name('students.pdf');

    // resource route for students
    Route::patch('/students/{student}/leave', [StudentController::class, 'markAsLeft'])->name('students.leave');
    Route::resource('students', StudentController::class);
    
    // Teachers
    Route::get('/teachers/export-pdf', [\App\Http\Controllers\TeacherController::class, 'exportPdf'])->name('teachers.pdf');
    Route::resource('teachers', \App\Http\Controllers\TeacherController::class);

    // Settings Routes
    Route::get('/settings', [\App\Http\Controllers\SettingsController::class, 'edit'])->name('settings.edit');
    Route::post('/settings', [\App\Http\Controllers\SettingsController::class, 'update'])->name('settings.update');

    // Allocations
    // Allocations
    Route::prefix('allocations')->name('allocations.')->group(function () {
        Route::get('/', [\App\Http\Controllers\AllocationController::class, 'index'])->name('index');
    
        // API Data Endpoints
        Route::get('/page-data', [\App\Http\Controllers\AllocationController::class, 'getPageData'])->name('page-data');
        Route::get('/matrix', [\App\Http\Controllers\AllocationController::class, 'getMatrix'])->name('matrix');
        Route::get('/suggest-teachers', [\App\Http\Controllers\AllocationController::class, 'suggestTeachers'])->name('suggest-teachers');
        Route::get('/teachers-for-subject', [\App\Http\Controllers\AllocationController::class, 'getTeachersForSubject'])->name('teachers-for-subject');
        
        // Actions
        Route::post('/assign', [\App\Http\Controllers\AllocationController::class, 'assignTeacher'])->name('assign');
        Route::delete('/assignment', [\App\Http\Controllers\AllocationController::class, 'removeAssignment'])->name('assignment');
        
        // Batch Operations
        Route::post('/batch-assign-classes', [\App\Http\Controllers\AllocationController::class, 'batchAssignToClasses'])->name('batch-assign-classes');
        Route::post('/batch-assign-grade', [\App\Http\Controllers\AllocationController::class, 'batchAssignToGrade'])->name('batch-assign-grade');
        Route::post('/auto-assign-grade', [\App\Http\Controllers\AllocationController::class, 'autoAssignGrade'])->name('auto-assign-grade');
        Route::post('/clear-grade', [\App\Http\Controllers\AllocationController::class, 'clearGrade'])->name('clear-grade');
        Route::post('/add-subject', [AllocationController::class, 'addSubject'])->name('add-subject'); // Modified line
        
        // Class Management
        Route::post('/class', [\App\Http\Controllers\AllocationController::class, 'storeClass'])->name('class.store');
        Route::put('/class/{id}', [\App\Http\Controllers\AllocationController::class, 'updateClassName'])->name('class.update');
        Route::delete('/class/{id}', [\App\Http\Controllers\AllocationController::class, 'deleteClass'])->name('class.delete');
    });

    // Timetable
    // Timetable Routes
    Route::middleware(['auth'])->prefix('timetable')->name('timetable.')->group(function () {
        Route::get('/', [\App\Http\Controllers\TimetableController::class, 'index'])->name('index');
        Route::get('/page-data', [\App\Http\Controllers\TimetableController::class, 'getPageData'])->name('page-data');
        Route::get('/class', [\App\Http\Controllers\TimetableController::class, 'getTimetable'])->name('class');
        Route::get('/check-conflicts', [\App\Http\Controllers\TimetableController::class, 'checkConflicts']);
        
        Route::post('/entry', [\App\Http\Controllers\TimetableController::class, 'addEntry'])->name('entry');
        Route::delete('/entry', [\App\Http\Controllers\TimetableController::class, 'removeEntry'])->name('remove-entry');
        Route::post('/auto-generate', [\App\Http\Controllers\TimetableController::class, 'autoGenerate'])->name('auto-generate');
        Route::get('/print-view', [\App\Http\Controllers\PrintController::class, 'printView'])->name('print-view');
        Route::delete('/bulk-clear', [\App\Http\Controllers\TimetableController::class, 'bulkClear'])->name('bulk-clear');
    });
});
