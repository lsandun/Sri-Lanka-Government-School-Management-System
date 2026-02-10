<?php

namespace App\Providers;

use Native\Laravel\Facades\Window;
use Native\Laravel\Facades\Menu;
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
            \Illuminate\Support\Facades\Log::error('Stack trace: ' . $e->getTraceAsString());
        }

        // Remove the default Electron menu bar (File, Edit, View, etc.)
        Menu::create();

        Window::open()
            ->width(1280)
            ->height(800)
            ->minWidth(1024)
            ->minHeight(600)
            ->title('Sri Lanka Government School Management System')
            ->icon(resource_path('images/icon.png'));
    }

    /**
     * Initialize the SQLite database on first launch.
     */
    protected function initializeDatabase(): void
    {
        $databasePath = config('database.connections.sqlite.database')
            ?: database_path('database.sqlite');

        $directory = dirname($databasePath);
        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        if (!file_exists($databasePath)) {
            touch($databasePath);
        }

        // Always run pending migrations
        \Illuminate\Support\Facades\Log::info('Running migrations...');
        $migrateResult = \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
        \Illuminate\Support\Facades\Log::info('Migrations completed', ['exit_code' => $migrateResult]);

        // Seed default users if none exist (handles fresh install + empty DB from build)
        if (\App\Models\User::count() === 0) {
            \Illuminate\Support\Facades\Log::info('No users found - seeding default data...');
            $seedResult = \Illuminate\Support\Facades\Artisan::call('db:seed', [
                '--class' => 'Database\\Seeders\\FreshSeeder',
                '--force' => true,
            ]);
            \Illuminate\Support\Facades\Log::info('Database seeding completed', ['exit_code' => $seedResult]);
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
