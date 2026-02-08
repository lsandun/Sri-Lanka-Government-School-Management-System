<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // When running as a NativePHP desktop app, force file-based drivers
        // to avoid database dependency issues during startup
        if (env('NATIVEPHP_RUNNING')) {
            config([
                'session.driver' => 'file',
                'cache.default' => 'file',
                'queue.default' => 'sync',
            ]);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('settings')) {
                $settings = \App\Models\SystemSetting::all()->pluck('value', 'key');

                if (isset($settings['mail_host'])) {
                    $config = [
                        'transport' => 'smtp',
                        'host' => $settings['mail_host'],
                        'port' => $settings['mail_port'],
                        'encryption' => $settings['mail_encryption'] ?? 'tls',
                        'username' => $settings['mail_username'],
                        'password' => $settings['mail_password'],
                        'timeout' => null,
                    ];
                    \Illuminate\Support\Facades\Config::set('mail.mailers.smtp', $config);
                }

                if (isset($settings['mail_from_address'])) {
                    \Illuminate\Support\Facades\Config::set('mail.from.address', $settings['mail_from_address']);
                    \Illuminate\Support\Facades\Config::set('mail.from.name', $settings['mail_from_name'] ?? config('app.name'));
                }
            }
        } catch (\Throwable $e) {
            // Database may not be available during build or first launch
        }
    }
}
