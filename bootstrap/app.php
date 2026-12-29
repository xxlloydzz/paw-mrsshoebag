<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        // Endpoint webhook Xendit diverifikasi lewat header x-callback-token (bukan CSRF cookie browser).
        $middleware->preventRequestForgery(except: [
            'webhooks/xendit',
        ]);

        // Dipakai di routes/web.php: -> middleware('role:pemilik') atau 'role:pemilik,staf'
        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->reportable(function (\Throwable $e): bool {
            if (isset($_ENV['VERCEL']) || getenv('VERCEL')) {
                $trace = implode(' | ', array_slice(explode("\n", $e->getTraceAsString()), 0, 5));
                error_log('[VERCEL_ERROR] '.$e::class.': '.$e->getMessage().' @ '.$e->getFile().':'.$e->getLine().' || '.$trace);

                return false;
            }

            return true;
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

if (isset($_ENV['VERCEL']) || getenv('VERCEL')) {
    foreach (['/tmp/storage/framework/views', '/tmp/storage/framework/cache/data', '/tmp/storage/framework/sessions', '/tmp/storage/logs'] as $dir) {
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
    }
    $app->useStoragePath('/tmp/storage');
}

return $app;
