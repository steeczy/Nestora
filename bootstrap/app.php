<?php

use App\Http\Controllers\AuthController;
use App\Http\Middleware\EnsureRole;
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
        $middleware->alias([
            'role' => EnsureRole::class,
        ]);

        // Webhook Midtrans publik dan diautentikasi lewat signature payload,
        // bukan token CSRF/session pengguna. Hanya path ini yang dikecualikan.
        $middleware->preventRequestForgery(except: [
            'midtrans/notification',
        ]);

        // Pengguna yang sudah login dan membuka /login diarahkan ke area
        // sesuai role-nya, bukan ke landing publik.
        $middleware->redirectUsersTo(
            fn (Request $request) => AuthController::homeFor($request->user()?->role)
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
