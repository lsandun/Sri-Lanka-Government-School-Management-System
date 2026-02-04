<?php

namespace App\Console\Commands;

use App\Models\Student;
use App\Models\Teacher;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanupSoftDeleted extends Command
{
    protected $signature = 'cleanup:soft-deleted';
    protected $description = 'Permanently delete soft-deleted records older than 30 days and their associated files';

    public function handle()
    {
        $cutoff = Carbon::now()->subDays(30);

        $students = Student::onlyTrashed()->where('deleted_at', '<=', $cutoff)->get();
        $studentCount = 0;
        foreach ($students as $student) {
            if ($student->photo_path) {
                $relativePath = str_replace('storage/', '', $student->photo_path);
                if (Storage::disk('public')->exists($relativePath)) {
                    Storage::disk('public')->delete($relativePath);
                }
            }
            $student->forceDelete();
            $studentCount++;
        }

        $teachers = Teacher::onlyTrashed()->where('deleted_at', '<=', $cutoff)->get();
        $teacherCount = 0;
        foreach ($teachers as $teacher) {
            if ($teacher->photo_path) {
                $relativePath = str_replace('storage/', '', $teacher->photo_path);
                if (Storage::disk('public')->exists($relativePath)) {
                    Storage::disk('public')->delete($relativePath);
                }
            }
            $teacher->forceDelete();
            $teacherCount++;
        }

        $this->info("Cleanup complete: Permanently deleted {$studentCount} student(s) and {$teacherCount} teacher(s) older than 30 days.");

        return 0;
    }
}
