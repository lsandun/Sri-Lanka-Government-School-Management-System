<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Subject;
use App\Models\ClassSubjectTeacher;

$out = '';

$basketSubjects = Subject::where('category', 'basket')->get(['id', 'name', 'basket_group']);
$out .= "Basket subjects: " . $basketSubjects->count() . "\n";
foreach ($basketSubjects as $s) {
    $out .= "  ID:{$s->id} Name:{$s->name} Group:{$s->basket_group}\n";
}

$basketAllocs = ClassSubjectTeacher::whereIn('subject_id', $basketSubjects->pluck('id'))->count();
$out .= "\nBasket allocations (ClassSubjectTeacher): {$basketAllocs}\n";

// Check log entries about Phase 1
$logFile = storage_path('logs/laravel.log');
if (file_exists($logFile)) {
    $lines = file($logFile);
    $relevant = array_filter($lines, function($l) {
        return strpos($l, 'Phase 1') !== false
            || strpos($l, 'Super-Slot') !== false
            || strpos($l, 'Bottleneck') !== false
            || strpos($l, 'basket') !== false;
    });
    $out .= "\nRelevant log entries (last 30):\n";
    foreach (array_slice($relevant, -30) as $line) {
        $out .= "  " . trim($line) . "\n";
    }
}

file_put_contents(__DIR__ . '/basket_check_results.txt', $out);
echo $out;
