<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;

class BackupController extends Controller
{
    public function reset(Request $request)
    {
        $request->validate([
            'admin_password' => 'required|string',
        ]);

        // Verify Admin Password
        if (!\Illuminate\Support\Facades\Hash::check($request->admin_password, $request->user()->password)) {
            return back()->withErrors(['admin_password' => 'Incorrect password. System reset aborted.']);
        }

        try {
            // Run migrate:fresh
            // We use --force to bypass production protection if env is production
            Artisan::call('migrate:fresh', [
                '--force' => true, 
            ]);

            // Run SPECIFIC seeder for fresh start (no demo data)
            Artisan::call('db:seed', [
                '--class' => 'FreshSeeder',
                '--force' => true,
            ]);

            // Logout the user
            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            // We need to return a JSON response so Inertia/Frontend knows to redirect
            // Or we can return an Inertia redirect, but since session is killed, 
            // a standard redirect via Inertia location is best.
            return inertia()->location(route('login'));

        } catch (\Exception $e) {
            return back()->withErrors(['admin_password' => 'Reset failed: ' . $e->getMessage()]);
        }
    }

    public function download()
    {
        $dbPath = database_path('database.sqlite');

        if (!file_exists($dbPath)) {
            abort(404, 'Database file not found.');
        }

        $backupName = 'school_backup_' . date('Y-m-d_H-i-s') . '.sqlite';

        return response()->download($dbPath, $backupName, [
            'Content-Type' => 'application/x-sqlite3',
        ]);
    }

    public function restore(Request $request)
    {
        $request->validate([
            'backup_file' => 'required|file|max:51200', // 50MB max
            'admin_password' => 'required|string',
        ]);

        // Verify Admin Password
        if (!\Illuminate\Support\Facades\Hash::check($request->admin_password, $request->user()->password)) {
            return back()->withErrors(['admin_password' => 'Incorrect password. Database restore aborted.']);
        }

        $dbPath = database_path('database.sqlite');
        $uploaded = $request->file('backup_file');

        // Validate it's a valid SQLite file
        $contents = file_get_contents($uploaded->getRealPath(), false, null, 0, 16);
        if (strpos($contents, 'SQLite format') === false) {
            return back()->withErrors(['backup_file' => 'Invalid SQLite database file.']);
        }

        // Create a safety backup before restoring
        $safetyBackup = database_path('database_pre_restore_' . date('Y-m-d_H-i-s') . '.sqlite');
        copy($dbPath, $safetyBackup);

        // Replace database
        copy($uploaded->getRealPath(), $dbPath);

        return back()->with('success', 'Database restored successfully. A safety backup was created.');
    }
}
