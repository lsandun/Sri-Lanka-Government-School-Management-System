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

$file = fopen('allocation_dump.txt', 'w');
fwrite($file, "Allocations for Grade 10-{$className} (ID: {$class->id})\n");
fwrite($file, "--------------------------------------------------------\n");

$allocs = ClassSubjectTeacher::with('subject', 'teacher')->where('class_id', $class->id)->get();

foreach ($allocs as $alloc) {
    $subjName = $alloc->subject->name;
    $cat = $alloc->subject->category ?? 'N/A';
    $basketGroup = $alloc->subject->basket_group ?? 'N/A';
    $periods = $alloc->periods ?? 0;
    
    fwrite($file, "ID:{$alloc->id} | Subj: {$subjName} | Cat: {$cat} | BasketGroup: {$basketGroup} | Periods: {$periods}\n");
}
fclose($file);
echo "Dumped to allocation_dump.txt\n";
