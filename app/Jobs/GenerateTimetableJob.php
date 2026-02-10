<?php

namespace App\Jobs;

use App\Services\TimetableService;
use App\Models\SystemSetting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class GenerateTimetableJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;
    public int $tries = 1;

    private string $mode;
    private int $targetId;
    private array $subjectPeriods;
    private bool $allowOverAllocation;
    private ?int $academicYearId;
    private string $jobKey;

    /**
     * @param string $mode 'class' or 'grade'
     * @param int $targetId Class ID or Grade ID depending on mode
     */
    public function __construct(
        string $mode,
        int $targetId,
        array $subjectPeriods = [],
        bool $allowOverAllocation = false,
        ?int $academicYearId = null
    ) {
        $this->mode = $mode;
        $this->targetId = $targetId;
        $this->subjectPeriods = $subjectPeriods;
        $this->allowOverAllocation = $allowOverAllocation;
        $this->academicYearId = $academicYearId;
        $this->jobKey = "timetable_generation_{$mode}_{$targetId}";
    }

    public function handle(TimetableService $service): void
    {
        Cache::put($this->jobKey, [
            'status' => 'running',
            'started_at' => now()->toISOString(),
            'message' => 'Timetable generation in progress...',
        ], 3600);

        try {
            if ($this->mode === 'grade') {
                $result = $service->autoGenerateGrade(
                    $this->targetId,
                    $this->subjectPeriods,
                    $this->allowOverAllocation,
                    $this->academicYearId
                );
            } else {
                $result = $service->autoGenerate(
                    $this->targetId,
                    $this->subjectPeriods,
                    $this->allowOverAllocation,
                    $this->academicYearId
                );
            }

            Cache::put($this->jobKey, [
                'status' => 'completed',
                'completed_at' => now()->toISOString(),
                'result' => $result,
            ], 3600);

            Log::info("Timetable generation completed: {$this->mode} #{$this->targetId}");
        } catch (\Throwable $e) {
            Log::error("Timetable generation failed: {$e->getMessage()}");

            Cache::put($this->jobKey, [
                'status' => 'failed',
                'failed_at' => now()->toISOString(),
                'error' => $e->getMessage(),
            ], 3600);

            throw $e;
        }
    }

    /**
     * Get the cache key for polling job status.
     */
    public static function statusKey(string $mode, int $targetId): string
    {
        return "timetable_generation_{$mode}_{$targetId}";
    }
}
