<?php

namespace App\Providers;

use Native\Laravel\Facades\Window;
use Native\Laravel\Contracts\ProvidesPhpIni;

class NativeAppServiceProvider implements ProvidesPhpIni
{
    /**
     * Executed once the native application has been booted.
     * Use this method to open windows, register global shortcuts, etc.
     */
    public function boot(): void
    {
        // Get the database path from NativePHP storage
        $databasePath = \Native\Laravel\Facades\Storage::databasePath('database.sqlite');
        
        // Check if database file exists
        if (!file_exists($databasePath)) {
            // Ensure the directory exists
            $directory = dirname($databasePath);
            if (!is_dir($directory)) {
                mkdir($directory, 0755, true);
            }
            
            // Create empty database file
            touch($databasePath);
            
            // Run migrations on first launch
            \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
            
            // Run seeders to populate default data (admin users, settings, etc.)
            \Illuminate\Support\Facades\Artisan::call('db:seed', ['--force' => true]);
        }
        
        Window::open();
    }

    /**
     * Return an array of php.ini directives to be set.
     */
    public function phpIni(): array
    {
        return [
        ];
    }
}
