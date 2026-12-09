<?php

use Illuminate\Support\Env;

/*
|--------------------------------------------------------------------------
| TimeCapsule settings
|--------------------------------------------------------------------------
|
| Everything the app needs comes from environment variables (.env), so the
| same code runs on a laptop, in Docker and on a server.
| Read these values with config('timecapsule.xxx'), never with env() directly:
| after "php artisan config:cache" env() returns null outside config files.
|
*/

$uploadDir = env('UPLOAD_DIR');

return [

    // false = no login at all: every visitor is the built-in "Guest" user (id 1).
    'auth_enabled' => (bool) env('AUTH_ENABLED', true),

    // How long the fake "email sending" takes when a capsule is created (imitates a slow SMTP server).
    'mail_delay_seconds' => (int) env('MAIL_DELAY_SECONDS', 3),

    // Lab 7: background jobs. With EVENTS_TOPIC_ARN set, sealing a capsule only publishes
    // capsule.sealed to SNS (the mailer Lambda writes the notification), and capsules are
    // opened by the opener Lambda on a schedule instead of during web requests.
    // Empty = the old behaviour: send in the request and open on every request.
    'events_topic_arn' => env('EVENTS_TOPIC_ARN'),
    'aws_region' => env('AWS_DEFAULT_REGION', 'eu-central-1'),

    // Folder on the local disk where uploaded attachments are saved.
    // Empty = storage/app/uploads. A relative path is relative to the project folder.
    'upload_dir' => match (true) {
        empty($uploadDir) => storage_path('app/uploads'),
        // Absolute: "/var/uploads" (Linux, macOS) or "C:\\uploads" (Windows).
        (bool) preg_match('#^([A-Za-z]:)?[\\\\/]#', $uploadDir) => $uploadDir,
        default => base_path($uploadDir),
    },

    // Maximum attachment size in megabytes.
    // PHP's own limits (upload_max_filesize / post_max_size in php.ini) must be a bit larger.
    'max_upload_mb' => (int) env('MAX_UPLOAD_MB', 5),
    // Parameter names are literal strings, including names like "null" that env() would coerce.
    'upload_limit_parameter' => Env::getRepository()->get('TIMECAPSULE_UPLOAD_LIMIT_PARAMETER'),

];
