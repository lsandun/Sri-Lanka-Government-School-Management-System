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
        try {
            $this->initializeDatabase();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Desktop app database init failed: ' . $e->getMessage());
        }

        Window::open()
            ->width(1280)
            ->height(800)
            ->minWidth(1024)
            ->minHeight(600)
            ->title('Sri Lanka Government School Management System')
            ->rememberState();
    }

    /**
     * Initialize the SQLite database on first launch.
     */
    protected function initializeDatabase(): void
    {
        $databasePath = \Native\Laravel\Facades\Storage::databasePath('database.sqlite');

        if (!file_exists($databasePath)) {
            $directory = dirname($databasePath);
            if (!is_dir($directory)) {
                mkdir($directory, 0755, true);
            }

            touch($databasePath);

            // Run migrations
            \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);

            // Seed with fresh data (admin users + settings only, no demo data)
            \Illuminate\Support\Facades\Artisan::call('db:seed', [
                '--class' => 'Database\\Seeders\\FreshSeeder',
                '--force' => true,
            ]);
        } else {
            // Run any pending migrations on app update
            \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
        }
    }

    /**
     * Return an array of php.ini directives to be set.
     */
    public function phpIni(): array
    {
        return [
            'memory_limit' => '512M',
            'post_max_size' => '100M',
            'upload_max_filesize' => '100M',
            'max_execution_time' => '300',
        ];
    }
}
