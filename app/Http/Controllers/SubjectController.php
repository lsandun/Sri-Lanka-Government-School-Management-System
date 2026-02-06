<?php

namespace App\Http\Controllers;

use App\Models\Subject;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SubjectController extends Controller
{
    public function index()
    {
        return Inertia::render('Settings/Subjects', [
            'subjects' => Subject::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|unique:subjects,name|max:255',
        ]);

        Subject::create([
            'name' => $validated['name'],
            'code' => strtoupper(substr($validated['name'], 0, 4)),
            'color' => '#' . str_pad(dechex(mt_rand(0, 0xFFFFFF)), 6, '0', STR_PAD_LEFT),
            'category' => 'other',
            'category_label' => 'Other',
            'is_custom' => true,
        ]);

        return redirect()->back()->with('success', 'Subject created successfully.');
    }

    public function update(Request $request, Subject $subject)
    {
        // Only allow editing name for now. System subjects rename is risky but user asked for improvements.
        // Let's restrict renaming system subjects unless forced? 
        // For safely, let's allow renaming any subject, but warn in UI.
        
        $validated = $request->validate([
            'name' => 'required|string|unique:subjects,name,' . $subject->id . '|max:255',
            'code' => 'nullable|string|max:10',
        ]);

        $subject->update([
            'name' => $validated['name'],
            'code' => $validated['code'] ?? $subject->code,
        ]);

        return redirect()->back()->with('success', 'Subject updated successfully.');
    }

    public function destroy(Subject $subject)
    {
        if (!$subject->is_custom) {
            return redirect()->back()->with('error', 'System default subjects cannot be deleted.');
        }

        $subject->delete();

        return redirect()->back()->with('success', 'Subject deleted successfully.');
    }
}
