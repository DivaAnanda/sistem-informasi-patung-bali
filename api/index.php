<?php

/*
 * Entry point for the vercel-php runtime (serverless, no container). Only /tmp is writable there, so every
 * cache Laravel writes points into it, and the settings Dockerfile.vercel bakes into the image are defaults here.
 */

$defaults = [
    'APP_ENV' => 'production',
    'APP_DEBUG' => 'false',
    'APP_LOCALE' => 'id',
    'APP_FALLBACK_LOCALE' => 'id',
    'LOG_CHANNEL' => 'stderr',
    'DB_CONNECTION' => 'pgsql',
    'DB_SSLMODE' => 'require',
    'SUPABASE_S3_ENDPOINT' => 'https://nfjqpgbtublbdggvczvu.storage.supabase.co/storage/v1/s3',
    'SUPABASE_STORAGE_PUBLIC_URL' => 'https://nfjqpgbtublbdggvczvu.supabase.co/storage/v1/object/public/patung',
    'SESSION_DRIVER' => 'cookie',
    'SESSION_LIFETIME' => '43200',
    'SESSION_SECURE_COOKIE' => 'true',
    'CACHE_STORE' => 'array',
    'QUEUE_CONNECTION' => 'sync',
    'LARAVEL_STORAGE_PATH' => '/tmp/storage',
    'VIEW_COMPILED_PATH' => '/tmp/storage/framework/views',
    'APP_CONFIG_CACHE' => '/tmp/config.php',
    'APP_EVENTS_CACHE' => '/tmp/events.php',
    'APP_PACKAGES_CACHE' => '/tmp/packages.php',
    'APP_ROUTES_CACHE' => '/tmp/routes.php',
    'APP_SERVICES_CACHE' => '/tmp/services.php',
];

foreach ($defaults as $name => $value) {
    if (getenv($name) === false) {
        putenv("{$name}={$value}");
        $_ENV[$name] = $_SERVER[$name] = $value;
    }
}

foreach (['framework/views', 'framework/cache/data', 'logs'] as $dir) {
    if (! is_dir("/tmp/storage/{$dir}")) {
        mkdir("/tmp/storage/{$dir}", 0755, true);
    }
}

require __DIR__.'/../public/index.php';
