<?php

use App\Models\SystemSetting;
use App\Models\Student;

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$setting = SystemSetting::where('key', 'active_grades')->first();
echo "Active Grades Setting:\n";
if ($setting) {
    if (is_array($setting->value)) {
        echo "Type: Array\nValues: " . implode(', ', $setting->value) . "\n";
    } else {
        echo "Type: " . gettype($setting->value) . "\nValues: " . json_encode($setting->value) . "\n";
    }
} else {
    echo "Setting 'active_grades' NOT FOUND.\n";
}

$totalStudents = Student::count();
echo "Total Students in DB: $totalStudents\n";

if ($setting && is_array($setting->value)) {
    $activeGrades = $setting->value;
    
    // Check filtered by grade only
    $filteredCount = Student::whereIn('grade', $activeGrades)->count();
    echo "Filtered Students (active_grades only): $filteredCount\n";
    
    // Check filtered by grade AND status=Active
    $activeStatusCount = Student::whereIn('grade', $activeGrades)->where('status', 'Active')->count();
    echo "Filtered Students (active_grades + Active status): $activeStatusCount\n";
    
    // Check mismatch
    $mismatch = Student::whereIn('grade', $activeGrades)->where('status', '!=', 'Active')->get();
    if ($mismatch->count() > 0) {
        echo "Found {$mismatch->count()} students inactive in active grades:\n";
        foreach ($mismatch as $s) {
            echo "- {$s->full_name} ({$s->index_number}): {$s->status}\n";
        }
    }
} else {
    echo "Skipping filtered count check due to missing/invalid settings.\n";
}
