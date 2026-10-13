<?php

use App\Http\Middleware\AuditLogMiddleware;
use App\Http\Middleware\CacheApiResponse;
use App\Http\Middleware\CompressResponse;
use App\Http\Middleware\FlushApiCacheOnWrite;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Support\Env;

// Apache on Windows runs PHP in threads, and putenv()/getenv() are shared by every request
// in the process. A request can see another request's .env values, skip loading its own,
// and then lose them when that other request ends. It then runs on the defaults (production,
// an empty local SQLite file), cannot find the caller's token and answers 401, which signs
// the user out. Measured at about 2% of requests with 8 arriving at once. Keeping .env out of
// the process environment makes every request self-contained. Other runtimes are unaffected.
if (PHP_SAPI === 'apache2handler') {
    Env::disablePutenv();
}

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands()
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(HandleCors::class);
        $middleware->append(CompressResponse::class);
        $middleware->api(append: [FlushApiCacheOnWrite::class]);
        $middleware->alias([
            'audit.log' => AuditLogMiddleware::class,
            'cache.api' => CacheApiResponse::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
