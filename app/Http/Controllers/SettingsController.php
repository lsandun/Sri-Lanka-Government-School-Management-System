<?php

namespace App\Http\Controllers;

use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Hash;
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
        // Debug Log
        \Illuminate\Support\Facades\Log::info('Settings Update Payload:', $request->all());

        try {
            $validated = $request->validate([
                'school_name' => 'required|string|max:255',
                'school_address' => 'nullable|string',
                'school_phone' => 'nullable|string',
                'logo' => 'nullable|image|max:2048',
                'active_grades' => 'nullable|array',
                'school_timing_config' => 'nullable',
                'period_structure_config' => 'nullable',
            ]);

            // 1. Text Fields
            SystemSetting::updateOrCreate(['key' => 'school_name'], ['value' => trim($validated['school_name'])]);
            SystemSetting::updateOrCreate(['key' => 'school_address'], ['value' => trim($request->school_address ?? '')]);
            SystemSetting::updateOrCreate(['key' => 'school_phone'], ['value' => trim($request->school_phone ?? '')]);

            // 2. Timings (Explicit JSON Handling)
            if ($request->has('school_timing_config')) {
                $timings = $request->school_timing_config;
                // Fix boolean conversion from FormData (e.g., "true" -> true)
                if (isset($timings['same_time_all_week'])) {
                    $timings['same_time_all_week'] = filter_var($timings['same_time_all_week'], FILTER_VALIDATE_BOOLEAN);
                }
                // Check deep nested days active status if they are strings
                if (isset($timings['days'])) {
                    foreach ($timings['days'] as $day => $config) {
                        if (isset($config['active'])) {
                            $timings['days'][$day]['active'] = filter_var($config['active'], FILTER_VALIDATE_BOOLEAN);
                        }
                    }
                }
                
                SystemSetting::updateOrCreate(['key' => 'school_timing_config'], ['value' => $timings]);
            }

            // 3. Active Grades (Ensure Integers)
            if ($request->has('active_grades')) {
                $grades = $request->active_grades;
                if (is_array($grades)) {
                    $grades = array_values(array_unique(array_map('intval', $grades)));
                } else {
                    $grades = [];
                }
                SystemSetting::updateOrCreate(['key' => 'active_grades'], ['value' => $grades]);
            }

            // 4. Period Structure
            if ($request->has('period_structure_config')) {
                $pConfig = $request->period_structure_config;
                 // Fix booleans for special assembly
                if (isset($pConfig['special_assembly']['active'])) {
                    $pConfig['special_assembly']['active'] = filter_var($pConfig['special_assembly']['active'], FILTER_VALIDATE_BOOLEAN);
                }
                SystemSetting::updateOrCreate(['key' => 'period_structure_config'], ['value' => $pConfig]);
            }

            // 5. Logo Upload or Removal
            if ($request->boolean('remove_logo')) {
                // User wants to remove the logo
                $oldLogo = SystemSetting::where('key', 'school_logo')->value('value');
                if ($oldLogo) {
                     $relativePath = str_replace('storage/', '', $oldLogo);
                     if (Storage::disk('public')->exists($relativePath)) {
                        Storage::disk('public')->delete($relativePath);
                     }
                }
                SystemSetting::where('key', 'school_logo')->delete();
            } elseif ($request->hasFile('logo')) {
                $oldLogo = SystemSetting::where('key', 'school_logo')->value('value');
                if ($oldLogo) {
                     $relativePath = str_replace('storage/', '', $oldLogo);
                     if (Storage::disk('public')->exists($relativePath)) {
                        Storage::disk('public')->delete($relativePath);
                     }
                }
                $path = $request->file('logo')->store('settings', 'public');
                SystemSetting::updateOrCreate(['key' => 'school_logo'], ['value' => 'storage/' . $path]);
            }

            // 6. Sidebar Display Mode
            if ($request->has('sidebar_display_mode')) {
                SystemSetting::updateOrCreate(['key' => 'sidebar_display_mode'], ['value' => $request->sidebar_display_mode]);
            }

            // 6. Regenerate Timetable
            try {
                TimeSlotGenerator::generate();
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error("TimeSlot Regeneration Failed: " . $e->getMessage());
                // We do NOT stop the request, settings are saved.
            }

            return redirect()->back()->with('success', 'System settings updated successfully.');

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error("Settings Update Failed: " . $e->getMessage());
            return redirect()->back()->with('error', 'Failed to update settings: ' . $e->getMessage());
        }
    }


    public function updatePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => 'required|current_password',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $request->user()->update([
            'password' => \Illuminate\Support\Facades\Hash::make($validated['password']),
        ]);

        return redirect()->back()->with('success', 'Password updated successfully.');
    }

    public function updateEmailSettings(Request $request)
    {
        $validated = $request->validate([
            'mail_host' => 'required|string',
            'mail_port' => 'required|numeric',
            'mail_username' => 'nullable|string',
            'mail_password' => 'nullable|string',
            'mail_encryption' => 'nullable|in:tls,ssl,null',
            'mail_from_address' => 'required|email',
            'mail_from_name' => 'required|string',
        ]);

        foreach ($validated as $key => $value) {
            SystemSetting::updateOrCreate(['key' => $key], ['value' => $value]);
        }

        return redirect()->back()->with('success', 'Email settings updated successfully.');
    }
}
