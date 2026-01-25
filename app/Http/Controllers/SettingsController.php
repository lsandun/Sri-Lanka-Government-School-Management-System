<?php

namespace App\Http\Controllers;

use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Storage;
use App\Services\TimeSlotGenerator;

class SettingsController extends Controller
{
    public function edit()
    {
        return Inertia::render('Settings/Edit', [
            'settings' => SystemSetting::all()->pluck('value', 'key'),
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'school_name' => 'required|string|max:255',
            'school_address' => 'nullable|string',
            'school_phone' => 'nullable|string',
            'logo' => 'nullable|image|max:2048', // 2MB Max
        ]);

        // Update Text Fields
        // Update Text Fields
        SystemSetting::updateOrCreate(['key' => 'school_name'], ['value' => $validated['school_name']]);
        SystemSetting::updateOrCreate(['key' => 'school_address'], ['value' => $request->school_address]);
        SystemSetting::updateOrCreate(['key' => 'school_phone'], ['value' => $request->school_phone]);

        // Update Timing Config
        if ($request->has('school_timing_config')) {
            SystemSetting::updateOrCreate(
                ['key' => 'school_timing_config'], 
                ['value' => $request->school_timing_config] // Cast handles json_encode
            );
        }

        // Active Grades
        if ($request->has('active_grades')) {
            $grades = $request->active_grades;
            // Ensure strictly unique array of integers
            if (is_array($grades)) {
                 $grades = array_values(array_unique(array_map('intval', $grades)));
            }
            
            SystemSetting::updateOrCreate(
                ['key' => 'active_grades'],
                ['value' => $grades] // Cast handles json_encode
            );
        }

        // Update Period Structure Config
        if ($request->has('period_structure_config')) {
            SystemSetting::updateOrCreate(
                ['key' => 'period_structure_config'], 
                ['value' => $request->period_structure_config] // Cast handles json_encode
            );
        }

        // Handle Logo Upload
        if ($request->hasFile('logo')) {
            // Get old logo path
            $oldLogo = SystemSetting::where('key', 'school_logo')->value('value');
            if ($oldLogo) {
                // Delete old logo file
                 $relativePath = str_replace('storage/', '', $oldLogo);
                 Storage::disk('public')->delete($relativePath);
            }

            // Store new logo
            // Store in storage/app/public/settings
            $path = $request->file('logo')->store('settings', 'public');
            $fullPath = 'storage/' . $path;

            SystemSetting::updateOrCreate(['key' => 'school_logo'], ['value' => $fullPath]);
        }

        // Regenerate Time Slots
        try {
            TimeSlotGenerator::generate();
        } catch (\Exception $e) {
            // Log but don't fail the request completely
            \Illuminate\Support\Facades\Log::error("TimeSlot Gen Failed: " . $e->getMessage());
        }

        return redirect()->back()->with('success', 'System settings updated and timetable regenerated.');
    }
}
