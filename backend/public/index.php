<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Ensure writable directories exist (for Vercel/serverless where /tmp is ephemeral)
$tmpDirs = [
    '/tmp/storage/framework/views',
    '/tmp/storage/framework/cache',
    '/tmp/storage/framework/sessions',
    '/tmp/storage/logs',
    '/tmp/views',
];
foreach ($tmpDirs as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
}
// Create storage symlink if it doesn't exist or is broken
$storageLink = __DIR__.'/../storage';
if (!is_link($storageLink) && !is_dir($storageLink)) {
    @symlink('/tmp/storage', $storageLink);
} elseif (is_link($storageLink) && !is_dir(readlink($storageLink))) {
    @unlink($storageLink);
    @symlink('/tmp/storage', $storageLink);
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
