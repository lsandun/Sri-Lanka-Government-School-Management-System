<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application Version
    |--------------------------------------------------------------------------
    */
    'version' => env('NATIVEPHP_APP_VERSION', '1.0.2'), // ⚠️ Version eka increase kala

    /*
    |--------------------------------------------------------------------------
    | Application Icon (IMPORTANT FIX)
    |--------------------------------------------------------------------------
    */
    'icon' => base_path('icon.ico'), // ✅ resource_path() wenuwata base_path()

    /*
    |--------------------------------------------------------------------------
    | Application ID
    |--------------------------------------------------------------------------
    */
    'app_id' => env('NATIVEPHP_APP_ID', 'com.school.management'),

    'deeplink_scheme' => env('NATIVEPHP_DEEPLINK_SCHEME'),

    'author' => env('NATIVEPHP_APP_AUTHOR'),

    'copyright' => env('NATIVEPHP_APP_COPYRIGHT'),

    'description' => env(
        'NATIVEPHP_APP_DESCRIPTION',
        'Sri Lanka Government School Management System'
    ),

    'website' => env('NATIVEPHP_APP_WEBSITE', 'https://nativephp.com'),

    'provider' => \App\Providers\NativeAppServiceProvider::class,

    'cleanup_env_keys' => [
        'AWS_*',
        'AZURE_*',
        'GITHUB_*',
        'DO_SPACES_*',
        '*_SECRET',
        'ZEPHPYR_*',
        'NATIVEPHP_UPDATER_PATH',
        'NATIVEPHP_APPLE_ID',
        'NATIVEPHP_APPLE_ID_PASS',
        'NATIVEPHP_APPLE_TEAM_ID',
        'NATIVEPHP_AZURE_PUBLISHER_NAME',
        'NATIVEPHP_AZURE_ENDPOINT',
        'NATIVEPHP_AZURE_CERTIFICATE_PROFILE_NAME',
        'NATIVEPHP_AZURE_CODE_SIGNING_ACCOUNT_NAME',
    ],

    'cleanup_exclude_files' => [
        'temp',
        'content',
        'node_modules',
        '*/tests',
        '.git',
        '.github',
        '.env.example',
        'build_log.txt',
        'README.md',
        'phpunit.xml',
        '.editorconfig',
    ],

    'updater' => [
        'enabled' => env('NATIVEPHP_UPDATER_ENABLED', false),
        'default' => env('NATIVEPHP_UPDATER_PROVIDER', 'github'),

        'providers' => [
            'github' => [
                'driver' => 'github',
                'repo' => env('GITHUB_REPO'),
                'owner' => env('GITHUB_OWNER'),
                'token' => env('GITHUB_TOKEN'),
                'vPrefixedTagName' => env('GITHUB_V_PREFIXED_TAG_NAME', true),
                'private' => env('GITHUB_PRIVATE', false),
                'channel' => env('GITHUB_CHANNEL', 'latest'),
                'releaseType' => env('GITHUB_RELEASE_TYPE', 'draft'),
            ],
        ],
    ],

    'queue_workers' => [],

    'prebuild' => [
        'npm run build',
    ],

    'postbuild' => [],

    'binary_path' => env('NATIVEPHP_PHP_BINARY_PATH', null),
];
