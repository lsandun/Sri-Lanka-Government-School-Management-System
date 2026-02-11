<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\SchoolClass;
use App\Models\ClassSubjectTeacher;

$className = '10-B';
$class = SchoolClass::where('name', $className)->whereHas('grade', function($q){$q->where('level', 10);})->first();

if (!$class) {
    echo "Class {$className} not found for Grade 10.\n";
    exit;
}

echo "Allocations for Grade 10-{$className} (ID: {$class->id})\n";
echo "--------------------------------------------------------\n";

$allocs = ClassSubjectTeacher::with('subject', 'teacher')->where('class_id', $class->id)->get();
$totalPeriods = 0;
$basketGroups = [];

foreach ($allocs as $alloc) {
    $subjName = $alloc->subject->name;
    $cat = $alloc->subject->category; // OR from allocation directly? Schema says subject_id -> subjects.category
    // Wait, allocation table has 'subject_id'. Subject table has 'category'.
    // BUT previous code looked at `a.subject_category`. Is that a morphed attribute or just passed in JSON?
    // Let's check `Subject` model category.
    
    $isBasket = $alloc->subject->category === 'basket';
    $periods = $alloc->periods ?? 0; // If saved in pivot?? No, it's usually dynamic in Vue.
    // Wait, Vue `localAllocations` computes periods based on `saved_periods` or `ministry_recommended`.
    // We need to know if `saved_periods` is set in DB.
    // ClassSubjectTeacher model might not have `periods`. 
    // migration usually has `periods_per_week`? No, `timetable_entries` has slots.
    // Wait, `ClassSubjectTeacher` has `periods`. 
    // Let's check if the model has it.
    
    // In strict counting, basket subjects count as 3 per GROUP.
    
    echo "ID:{$alloc->id} | Subj: {$subjName} | Cat: {$alloc->subject->category} | BasketGroup: {$alloc->subject->basket_group} | Periods: {$alloc->periods} \n";
}
