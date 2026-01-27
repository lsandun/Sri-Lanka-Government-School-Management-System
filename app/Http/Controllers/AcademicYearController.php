<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AcademicYearController extends Controller
{
    public function index()
    {
        return Inertia::render('AcademicYear/Index', [
            'years' => AcademicYear::orderByDesc('year')->orderByDesc('id')->get(),
            'currentYear' => AcademicYear::current(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:50',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
        ]);

        $year = AcademicYear::create($validated);

        return back()->with('success', 'Academic year created.');
    }

    public function setActive(AcademicYear $academicYear)
    {
        // Deactivate all others
        AcademicYear::where('is_current', true)->update(['is_current' => false]);
        $academicYear->update(['is_current' => true]);

        return back()->with('success', "Academic year '{$academicYear->name}' is now active.");
    }

    public function updateTerm(Request $request, AcademicYear $academicYear)
    {
        $request->validate(['term' => 'required|integer|min:1|max:3']);
        $academicYear->update(['current_term' => $request->term]);

        return back()->with('success', "Term updated to Term {$request->term}.");
    }

    public function destroy(AcademicYear $academicYear)
    {
        if ($academicYear->is_current) {
            return back()->withErrors(['error' => 'Cannot delete the active academic year.']);
        }
        $academicYear->delete();
        return back()->with('success', 'Academic year deleted.');
    }
}
