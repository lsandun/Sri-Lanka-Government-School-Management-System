<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BackupController extends Controller
{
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
        ]);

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
