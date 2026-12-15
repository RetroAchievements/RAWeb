<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application. Just store away!
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Here you may configure as many filesystem "disks" as you wish, and you
    | may even configure multiple disks of the same driver. Defaults have
    | been set up for each driver as an example of the required values.
    |
    | Supported Drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app'),
            'throw' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL') . '/storage',
            'visibility' => 'public',
            'throw' => false,
        ],

        'media' => [
            'driver' => 'local',
            'root' => storage_path('app/media'),
            'url' => env('MEDIA_URL', env('APP_URL') . '/media'),
            'visibility' => 'public',
            'throw' => false,
        ],

        'static' => [
            'driver' => 'local',
            'root' => storage_path('app/static'),
            'url' => env('ASSET_URL'),
            'visibility' => 'public',
            'throw' => false,
        ],

        'livewire-tmp' => [
            'driver' => 'local',
            'root' => storage_path('app/livewire-tmp'),
            'url' => env('APP_URL') . '/storage/livewire-tmp',
            'visibility' => 'private',
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('APP_ENV') === 'local' && env('LARAVEL_SAIL') ? 'http://minio:9000' : env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('APP_ENV') === 'local' && env('LARAVEL_SAIL') ? true : env('AWS_MINIO', env('AWS_USE_PATH_STYLE_ENDPOINT', false)),
            'throw' => false,
            'options' => [
                'CacheControl' => 'max-age=2628000, no-transform, public',
            ],
            // enable minio as aws s3 drop-in replacement
            'minio' => env('APP_ENV') === 'local' && env('LARAVEL_SAIL') ? true : env('AWS_MINIO', env('AWS_USE_PATH_STYLE_ENDPOINT', false)),
        ],

        /*
         * Private bucket for user file attachments. It has no public domain.
         * The server client uses "endpoint". Browsers upload to and download from
         * URLs signed against "presign_endpoint", which under Sail must be the
         * MinIO port forwarded to the host rather than the container hostname.
         * Path-style URLs keep the signed URL's origin equal to the endpoint's
         * origin, which the content security policy allows.
         */
        'attachments' => [
            'driver' => 's3',
            'key' => env('ATTACHMENTS_ACCESS_KEY_ID'),
            'secret' => env('ATTACHMENTS_SECRET_ACCESS_KEY'),
            'region' => env('ATTACHMENTS_DEFAULT_REGION', 'auto'),
            'bucket' => env('ATTACHMENTS_BUCKET'),
            'endpoint' => env('APP_ENV') === 'local' && env('LARAVEL_SAIL') ? 'http://minio:9000' : env('ATTACHMENTS_ENDPOINT'),
            'presign_endpoint' => env('APP_ENV') === 'local' && env('LARAVEL_SAIL') ? 'http://localhost:' . env('FORWARD_MINIO_PORT', 9000) : env('ATTACHMENTS_ENDPOINT'),
            'use_path_style_endpoint' => true,
            'throw' => true,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('assets') => storage_path('app/static/assets'),
        public_path('fi-build') => storage_path('app/static/fi-build'),
        public_path('storage') => storage_path('app/public'),

        /*
         * re-link public assets and vendor folders in reverse - will be served through static host on production server
         * these do not carry over between deployments
         */
        storage_path('app/static/vendor') => public_path('vendor'),
        storage_path('app/static/docs') => base_path('docs/dist'),

        // legacy
        public_path('Badge') => storage_path('app/media/Badge'),
        public_path('Images') => storage_path('app/media/Images'),
        public_path('bin') => storage_path('app/media/bin'),
        public_path('UserPic') => storage_path('app/media/UserPic'),
        public_path('LatestIntegration.html') => storage_path('app/LatestIntegration.html'),

        /*
         * replace linked default user avatar
         * Note: should be safe images that can be displayed well in emulator
         */
        storage_path('app/media/UserPic/_User.png') => public_path('assets/images/user/avatar-safe.png'),
        storage_path('app/media/Images/000001.png') => public_path('assets/images/game/icon-safe.png'),
        storage_path('app/media/Badge/00000.png') => public_path('assets/images/achievement/badge.png'),
        storage_path('app/media/Badge/00000_lock.png') => public_path('assets/images/achievement/badge-locked.png'),
    ],

];
