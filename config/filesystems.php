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

        // Lesson plan files. Private: outside every web root, no URL and not served by Laravel's
        // local file route. The only way to read one is LessonPlanController::download, which
        // checks permission on every request. Back this folder up together with the database.
        'lesson_plans' => [
            'driver' => 'local',
            'root' => storage_path('app/private/lesson-plans'),
            'serve' => false,
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        // Online registration documents (report cards, birth certificates, photos, medical
        // certificates of children). Private like lesson plans: no URL, not served; staff read one
        // only through Admissions\ApplicationController::document, which checks permission on every
        // request. Random file names under the application's id. Back this folder up with the database.
        'applications' => [
            'driver' => 'local',
            'root' => storage_path('app/private/applications'),
            'serve' => false,
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        // Sun Accounts ledger files (Account Listings, real names and balances). Private like lesson
        // plans: no URL, not served; only the Treasurer and the Admin can download one, through
        // SunLedgerController::download. pending/ holds an upload between its summary and Import
        // (deleted on Import or Cancel, expired after an hour). Back this folder up with the database.
        'fee_imports' => [
            'driver' => 'local',
            'root' => storage_path('app/private/fee-imports'),
            'serve' => false,
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        // Student photos (C9). Private like lesson plans: no URL, not served by the local file route;
        // read only through StudentPhotoController::show, which checks who may see the student on
        // every request. Random file names; pending/ holds a bulk zip between preview and Save
        // (an hour at most). Back this folder up with the database.
        // C8: an uploaded student list waits here between the preview and Import or Cancel (an hour
        // at most). Real personal data: private, no URL, never copied elsewhere.
        'student_imports' => [
            'driver' => 'local',
            'root' => storage_path('app/private/student-imports'),
            'serve' => false,
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        // DHSC results (PR B): an uploaded results template waits in pending/ between the preview
        // and Save or Cancel (an hour at most); MYUM's official result documents are kept in
        // documents/{year}/, read only through DhscUploadController. Back this folder up with the database.
        'dhsc_results' => [
            'driver' => 'local',
            'root' => storage_path('app/private/dhsc-results'),
            'serve' => false,
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        'student_photos' => [
            'driver' => 'local',
            'root' => storage_path('app/private/student-photos'),
            'serve' => false,
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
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
