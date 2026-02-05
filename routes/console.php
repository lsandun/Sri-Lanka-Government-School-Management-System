<?php

use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
<<<<<<< HEAD
use Illuminate\Support\Facades\Log;
=======
>>>>>>> 3970adde763a167c3f37c27ec1616522bb94eba0

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Auto-cleanup soft-deleted records older than 30 days (runs daily)
<<<<<<< HEAD
Artisan::command('cleanup:soft-deleted', function () {
    $days = 30;
    $cutoff = now()->subDays($days);

    $students = Student::onlyTrashed()->where('deleted_at', '<', $cutoff)->forceDelete();
    $teachers = Teacher::onlyTrashed()->where('deleted_at', '<', $cutoff)->forceDelete();

    if ($students > 0 || $teachers > 0) {
        $this->info("Deleted {$students} students and {$teachers} teachers from recycle bin.");
        Log::info("Cleanup: Permanently deleted {$students} students and {$teachers} teachers.");
    } else {
        $this->info("No records older than {$days} days found in recycle bin.");
    }
})->purpose('Permanently delete soft-deleted records older than 30 days');

=======
>>>>>>> 3970adde763a167c3f37c27ec1616522bb94eba0
Schedule::command('cleanup:soft-deleted')->daily();
