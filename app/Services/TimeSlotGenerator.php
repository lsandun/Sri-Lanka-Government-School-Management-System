<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\TimeSlot;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TimeSlotGenerator
{
    public static function generate()
    {
        Log::info("Starting TimeSlot Generation...");

        // 1. Fetch Settings
        $timingConfig = SystemSetting::where('key', 'school_timing_config')->first();
        $periodConfig = SystemSetting::where('key', 'period_structure_config')->first();

        // Defaults
        $startTimeStr = '07:30';
        $periodDuration = 40;
        $assemblyDuration = 0;
        $breaks = [];

        // Parse Timing (School Start)
        if ($timingConfig && $timingConfig->value) {
            $data = is_string($timingConfig->value) ? json_decode($timingConfig->value, true) : $timingConfig->value;
            if (isset($data['global']['start'])) {
                $startTimeStr = $data['global']['start'];
            }
        }

        // Parse Period Structure (Duration, Assembly, Breaks)
        if ($periodConfig && $periodConfig->value) {
            $data = is_string($periodConfig->value) ? json_decode($periodConfig->value, true) : $periodConfig->value;
            
            $periodDuration = intval($data['duration_minutes'] ?? 40);
            $assemblyDuration = intval($data['assembly_minutes'] ?? 0);
            
            if (isset($data['breaks']) && is_array($data['breaks'])) {
                $breaks = $data['breaks'];
            }
        }

        Log::info("Settings Loaded: Start=$startTimeStr, Period=$periodDuration, Assembly=$assemblyDuration");

        // 2. Logic to Generate Slots
        $slotsToInsert = [];
        $currentTime = Carbon::createFromTimeString($startTimeStr);
        $slotCounter = 1;

        // A. ASSEMBLY
        if ($assemblyDuration > 0) {
            $endTime = $currentTime->copy()->addMinutes($assemblyDuration);
            $slotsToInsert[] = [
                'slot_number' => 0, // Special ID for assembly? Or just 0.
                'start_time' => $currentTime->format('H:i:s'),
                'end_time' => $endTime->format('H:i:s'),
                'is_break' => false,
                'is_assembly' => true,
                'label' => 'Morning Assembly',
                'created_at' => now(), 
                'updated_at' => now()
            ];
            $currentTime = $endTime;
        }

        // B. PERIODS (Standard 8 periods + Breaks logic)
        // We need to check if a break starts at the current time before adding a period.
        
        // Sort breaks by start time to be safe, though usually user ordered.
        // Simple logic: We iterate for 8 periods. Inside loop, checks for breaks.
        // NOTE: Does Settings explicitly say "Break at 10:30"? Yes.
        // So we just check if "Current Time" matches a "Break Start Time".

        for ($i = 1; $i <= 8; $i++) {
            
            // Check for Break
            $currentHnM = $currentTime->format('H:i');
            foreach ($breaks as $brk) {
                if (isset($brk['start']) && substr($brk['start'], 0, 5) === $currentHnM) {
                    // It's a break!
                    $breakEnd = isset($brk['end']) ? Carbon::createFromTimeString($brk['end']) : $currentTime->copy()->addMinutes(20);
                    // Or calculate from duration if start/end logic differs, but UI saves 'start' and 'end'.
                    
                    // Safety: re-parse break end
                    $breakEndObj = Carbon::createFromTimeString($brk['end']);
                    
                    $slotsToInsert[] = [
                        'slot_number' => 90 + $i, // Avoiding collision
                        'start_time' => $currentTime->format('H:i:s'),
                        'end_time' => $breakEndObj->format('H:i:s'),
                        'is_break' => true,
                        'is_assembly' => false,
                        'label' => $brk['name'] ?? 'Interval',
                        'created_at' => now(), 
                        'updated_at' => now()
                    ];
                    $currentTime = $breakEndObj;
                    // Update currentHnM after break to ensure next checks work if needed, 
                    // though usually break is followed by period.
                    $currentHnM = $currentTime->format('H:i'); 
                }
            }

            // Create Period
            $endTime = $currentTime->copy()->addMinutes($periodDuration);
            $slotsToInsert[] = [
                'slot_number' => $i,
                'start_time' => $currentTime->format('H:i:s'),
                'end_time' => $endTime->format('H:i:s'),
                'is_break' => false,
                'is_assembly' => false,
                'label' => "Period $i",
                'created_at' => now(), 
                'updated_at' => now()
            ];
            $currentTime = $endTime;
        }

        // 3. Database Transaction
        DB::transaction(function () use ($slotsToInsert) {
             // Truncate
             DB::table('time_slots')->truncate();
             
             // Insert
             DB::table('time_slots')->insert($slotsToInsert);
        });

        Log::info("TimeSlots Generated: " . count($slotsToInsert));
    }
}
