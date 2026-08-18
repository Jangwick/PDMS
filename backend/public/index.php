<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

// Capture any fatal errors and print them for debugging
try {
    define('LARAVEL_START', microtime(true));

    // Ensure writable directories exist (for Vercel/serverless where /tmp is ephemeral)
    $tmpDirs = [
        '/tmp/storage/framework/views',
        '/tmp/storage/framework/cache',
        '/tmp/storage/framework/cache/data',
        '/tmp/storage/framework/sessions',
        '/tmp/storage/logs',
        '/tmp/views',
    ];
    foreach ($tmpDirs as $dir) {
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
    }

    // Ensure storage symlink exists and points to a valid /tmp/storage
    $storageLink = __DIR__.'/../storage';
    $storageTarget = '/tmp/storage';
    $currentTarget = @readlink($storageLink);
    if ($currentTarget === false || $currentTarget !== $storageTarget || !is_dir($storageTarget)) {
        @unlink($storageLink);
        @symlink($storageTarget, $storageLink);
    }

    // Determine if the application is in maintenance mode...
    if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
        require $maintenance;
    }

    // Register the Composer autoloader...
    require __DIR__.'/../vendor/autoload.php';

    // Bootstrap Laravel and handle the request...
    /** @var Application $app */
    $app = require_once __DIR__.'/../bootstrap/app.php';

    $app->handleRequest(Request::capture());
} catch (\Throwable $e) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "FATAL ERROR\n";
    echo "Message: ".$e->getMessage()."\n";
    echo "File: ".$e->getFile()."\n";
    echo "Line: ".$e->getLine()."\n";
    echo "Trace:\n".$e->getTraceAsString()."\n";
    exit(1);
}
