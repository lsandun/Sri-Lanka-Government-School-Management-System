<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Services\TimetableService;
use App\Models\Grade;
use App\Models\TimetableEntry;
use Illuminate\Support\Facades\DB;

$service = new TimetableService();

// Find Grade 10
$grade = Grade::where('level', 10)->first();
if (!$grade) {
    echo "Grade 10 not found.\n";
    exit;
}

echo "Testing Parallel Schedule for Grade {$grade->level} (ID: {$grade->id})\n";

// Clear existing entries for Grade 10 classes to test "Phase 0" isolation
$classIds = $grade->classes->pluck('id')->toArray();
TimetableEntry::whereIn('class_id', $classIds)->delete();
echo "Cleared existing entries for Grade 10.\n";

// Use Reflection to call private method scheduleGradeWideBaskets
$reflection = new ReflectionClass($service);
$method = $reflection->getMethod('scheduleGradeWideBaskets');
$method->setAccessible(true);

echo "Invoking scheduleGradeWideBaskets...\n";
try {
    $method->invoke($service, $grade->id, null);
} catch (\Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString();
    exit;
}

// Verify Results
echo "Verifying Parallel Slots...\n";

// 1. Get all entries for Grade 10
$entries = TimetableEntry::with(['subject', 'schoolClass'])
    ->whereIn('class_id', $classIds)
    ->whereHas('subject', function($q){ $q->where('category', 'basket'); })
    ->get();

if ($entries->isEmpty()) {
    echo "FAILED: No basket entries found.\n";
    exit;
}

// Group by Time Slot
$slots = $entries->groupBy(function($e) {
    return $e->week_day_id . '-' . $e->time_slot_id;
});

$mistakes = 0;
foreach ($slots as $key => $slotEntries) {
    // Check if ALL classes have the SAME basket group
    $groups = $slotEntries->map(function($e) {
        return $e->subject->basket_group;
    })->unique();

    if ($groups->count() > 1) {
        echo "ERROR at Slot {$key}: Mixed Basket Groups found: " . $groups->implode(', ') . "\n";
        $mistakes++;
    } else {
        echo "Slot {$key}: All classes doing Basket Group " . $groups->first() . " (Count: " . $slotEntries->count() . ")\n";
    }
}

if ($mistakes == 0) {
    echo "SUCCESS: All basket slots are perfectly parallel aligned!\n";
} else {
    echo "FAILED: Found {$mistakes} non-parallel slots.\n";
}
