<?php

return [

    'default' => env('FILESYSTEM_DISK', 'local'),

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        'legacy_uploads' => [
            'driver' => 'local',
            'root' => env('LEGACY_UPLOADS_PATH') ?: storage_path('app/legacy-uploads'),
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        'gowan' => [
            'driver' => 'sftp',
            'host' => env('GOWAN_SFTP_HOST'),
            'username' => env('GOWAN_SFTP_USERNAME'),
            'password' => env('GOWAN_SFTP_PASSWORD'),
            'privateKey' => env('GOWAN_SFTP_PRIVATE_KEY'),
            'passphrase' => env('GOWAN_SFTP_PASSPHRASE'),
            'hostFingerprint' => env('GOWAN_SFTP_HOST_FINGERPRINT'),
            'port' => (int) env('GOWAN_SFTP_PORT', 22),
            'root' => env('GOWAN_SFTP_ROOT', '/'),
            'timeout' => 30,
            'throw' => true,
        ],
        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
