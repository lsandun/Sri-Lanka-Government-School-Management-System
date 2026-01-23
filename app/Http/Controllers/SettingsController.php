<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Storage;

class SettingsController extends Controller
{
    public function edit()
    {
        // Fetch all settings as key-value pairs
        $settings = Setting::all()->pluck('value', 'key');

        return Inertia::render('Settings/Edit', [
            'settings' => $settings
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
        Setting::updateOrCreate(['key' => 'school_name'], ['value' => $validated['school_name']]);
        Setting::updateOrCreate(['key' => 'school_address'], ['value' => $request->school_address]);
        Setting::updateOrCreate(['key' => 'school_phone'], ['value' => $request->school_phone]);

        // Update Timing Config
        if ($request->has('school_timing_config')) {
            Setting::updateOrCreate(
                ['key' => 'school_timing_config'], 
                ['value' => json_encode($request->school_timing_config)]
            );
        }

        // Update Period Structure Config
        if ($request->has('period_structure_config')) {
            Setting::updateOrCreate(
                ['key' => 'period_structure_config'], 
                ['value' => json_encode($request->period_structure_config)]
            );
        }

        // Handle Logo Upload
        if ($request->hasFile('logo')) {
            // Get old logo path
            $oldLogo = Setting::where('key', 'school_logo')->value('value');
            if ($oldLogo) {
                // Delete old logo file
                 $relativePath = str_replace('storage/', '', $oldLogo);
                 Storage::disk('public')->delete($relativePath);
            }

            // Store new logo
            // Store in storage/app/public/settings
            $path = $request->file('logo')->store('settings', 'public');
            $fullPath = 'storage/' . $path;

            Setting::updateOrCreate(['key' => 'school_logo'], ['value' => $fullPath]);
        }

        return redirect()->back()->with('success', 'System settings updated successfully.');
    }
}
