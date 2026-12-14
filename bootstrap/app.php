<?php

use App\Http\Middleware\DropArrayQueryParameters;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['role' => EnsureRole::class]);
        $middleware->redirectGuestsTo('/login');

        // Berlaku di semua halaman: parameter URL berbentuk array dibuang (dulu memicu error 500),
        // dan pengguna yang dinonaktifkan owner langsung dikeluarkan dari sesi.
        $middleware->web(append: [
            DropArrayQueryParameters::class,
            EnsureUserIsActive::class,
        ]);

        // Aplikasi berjalan di belakang Nginx Proxy Manager (jaringan internal):
        // percayai header X-Forwarded-* dari alamat privat agar URL https & IP pengunjung benar.
        $middleware->trustProxies(at: ['127.0.0.1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
