<?php
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

// Dump subjects with their category and basket_group from subjects table
$grade = App\Models\Grade::where('name', 'like', '%10%')->first();
$class = $grade->classes()->first();

$allocs = App\Models\ClassSubjectTeacher::where('class_id', $class->id)
    ->with('subject')
    ->get();

$output = "Grade: {$grade->name} (ID: {$grade->id})\n";
$output .= "Class: {$class->name} (ID: {$class->id})\n\n";
$output .= "=== SUBJECT TABLE DATA ===\n";

foreach ($allocs as $a) {
    $s = $a->subject;
    $output .= "alloc_id={$a->id} | subject_id={$s->id} | name={$s->name} | category={$s->category} | basket_group={$s->basket_group} | default_periods={$s->default_periods} | category_label={$s->category_label}\n";
}

$output .= "\nTotal allocs: " . $allocs->count() . "\n";

// Also check what TimetableService sends to frontend
$service = app(App\Services\TimetableService::class);
$data = $service->getTimetableForClass($class->id);

$output .= "\n=== ALLOCATIONS FROM SERVICE ===\n";
if (isset($data['allocations'])) {
    foreach ($data['allocations'] as $a) {
        $output .= "id={$a->id} | name=" . ($a->subject->name ?? '?') . " | subject_category=" . ($a->subject_category ?? 'NULL') . " | basket_group=" . ($a->basket_group ?? 'NULL') . " | saved_periods=" . ($a->saved_periods ?? 'NULL') . "\n";
    }
} else {
    $output .= "No allocations key in service data\n";
    $output .= "Keys: " . implode(', ', array_keys($data)) . "\n";
}

file_put_contents(__DIR__ . '/grade10_dump.txt', $output);
echo "Done\n";
