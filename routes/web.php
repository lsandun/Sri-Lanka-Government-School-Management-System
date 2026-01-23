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
    Route::get('/allocations', [\App\Http\Controllers\AllocationController::class, 'index'])->name('allocations.index');
    Route::get('/allocations/edit', [\App\Http\Controllers\AllocationController::class, 'edit'])->name('allocations.edit');
    Route::post('/allocations', [\App\Http\Controllers\AllocationController::class, 'store'])->name('allocations.store');

    // Timetable
    Route::get('/timetable', [\App\Http\Controllers\TimetableController::class, 'index'])->name('timetable.index');
    Route::post('/timetable', [\App\Http\Controllers\TimetableController::class, 'store'])->name('timetable.store');
});
