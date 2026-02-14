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
    print_r($setting->value);
} else {
    echo "Not found.\n";
}

$totalStudents = Student::count();
echo "Total Students: $totalStudents\n";

if ($setting && is_array($setting->value)) {
    $activeGrades = $setting->value;
    $filteredCount = Student::whereIn('grade', $activeGrades)->count();
    echo "Filtered Students (whereIn grade): $filteredCount\n";
    
    // Check data types
    $firstStudent = Student::first();
    if ($firstStudent) {
        echo "Sample Student Grade Type: " . gettype($firstStudent->grade) . " (Value: {$firstStudent->grade})\n";
    }
}
