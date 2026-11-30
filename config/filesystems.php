<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    'profile_photos_disk' => env('PROFILE_PHOTOS_DISK', 's3'),

    // Imágenes de los grupos (T-17): también en el bucket privado, con URL firmada. Sin valor propio usan
    // el mismo disco que las fotos de perfil (en local sin S3, `PROFILE_PHOTOS_DISK=local` basta para las tres).
    'group_images_disk' => env('GROUP_IMAGES_DISK', env('PROFILE_PHOTOS_DISK', 's3')),

    // Imágenes del chat (T-15): bucket privado y URL firmada, solo para los dos del match.
    'chat_images_disk' => env('CHAT_IMAGES_DISK', env('PROFILE_PHOTOS_DISK', 's3')),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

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

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            // Carpeta dentro del bucket. Sirve para que dos entornos compartan bucket sin mezclar archivos
            // (producción usa `produccion`). Vacía, los archivos van a la raíz, como hasta ahora.
            'root' => env('AWS_ROOT', ''),
            'visibility' => 'private',
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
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
        public_path('storage') => storage_path('app/public'),
    ],

];
