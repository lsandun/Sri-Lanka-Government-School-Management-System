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
        // 1. Get the TRUE active database path from the running connection
        // In NativePHP, this will point to %APPDATA%/.../database.sqlite
        // config() might point to the read-only placeholder in resources
        $activeDbPath = DB::connection()->getDatabaseName();

        if (!file_exists($activeDbPath)) {
            abort(404, 'Active database file not found at: ' . $activeDbPath);
        }

        // 2. Create a temporary copy to avoid file locking issues during download
        $tempBackupPath = storage_path('app/temp_backup.sqlite');
        
        try {
            copy($activeDbPath, $tempBackupPath);
        } catch (\Exception $e) {
            abort(500, 'Failed to create temporary backup file: ' . $e->getMessage());
        }

        $backupName = 'school_backup_' . date('Y-m-d_H-i-s') . '.sqlite';

        // 3. Download the COPY and delete it afterwards
        return response()->download($tempBackupPath, $backupName, [
            'Content-Type' => 'application/x-sqlite3',
        ])->deleteFileAfterSend(true);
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

        // 1. Get the TRUE active database path
        $activeDbPath = DB::connection()->getDatabaseName();
        $uploaded = $request->file('backup_file');

        // 2. Validate it's a valid SQLite file
        $contents = file_get_contents($uploaded->getRealPath(), false, null, 0, 16);
        if (strpos($contents, 'SQLite format') === false) {
            return back()->withErrors(['backup_file' => 'Invalid SQLite database file.']);
        }

        // 3. Create a safety backup of the CURRENT active DB
        $safetyBackup = $activeDbPath . '_pre_restore_' . date('Y-m-d_H-i-s') . '.bak';
        
        try {
            copy($activeDbPath, $safetyBackup);
        } catch (\Exception $e) {
            return back()->withErrors(['backup_file' => 'Failed to create safety backup. Restore aborted.']);
        }

        // 4. Overwrite the ACTIVE database file
        try {
            // We use copy() to overwrite. 
            // Note: In some high-concurrency scenarios, you might need to close connections,
            // but for a single-user NativePHP app, this usually works fine.
            // If PDO locks the file, we might need to disconnect first, but NativePHP 
            // doesn't expose an easy "restart app" command yet.
            // Let's try direct overwrite.
            copy($uploaded->getRealPath(), $activeDbPath);
            
            // Optional: You might want to purge config cache if strictly necessary, 
            // but for SQLite data replacement, it's instant.
            
            // Force a new connection to ensure we see new data?
            DB::reconnect();
            
        } catch (\Exception $e) {
             return back()->withErrors(['backup_file' => 'Failed to restore database: ' . $e->getMessage()]);
        }

        return back()->with('success', 'Database restored successfully. A safety backup was created at ' . basename($safetyBackup));
    }
}
