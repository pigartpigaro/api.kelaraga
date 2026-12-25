<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'business.context' => \App\Shared\Middleware\ResolveBusinessContext::class,
            'permission' => \App\Shared\Middleware\RequirePermission::class,
            'super.admin' => \App\Shared\Middleware\RequireSuperAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Pesan error API standar dalam Bahasa Indonesia
        $json = fn (string $message, int $status) => response()->json(['success' => false, 'message' => $message], $status);

        $exceptions->render(fn (\Illuminate\Auth\AuthenticationException $e, Request $r) => $r->is('api/*')
            ? $json('Sesi Anda telah berakhir. Silakan login kembali.', 401) : null);
        $exceptions->render(fn (\Illuminate\Database\Eloquent\ModelNotFoundException $e, Request $r) => $r->is('api/*')
            ? $json('Data yang diminta tidak ditemukan.', 404) : null);
        $exceptions->render(fn (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, Request $r) => $r->is('api/*')
            ? $json('Data atau halaman yang diminta tidak ditemukan.', 404) : null);
        $exceptions->render(fn (\Illuminate\Auth\Access\AuthorizationException $e, Request $r) => $r->is('api/*')
            ? $json('Anda tidak memiliki izin untuk melakukan tindakan ini.', 403) : null);
        $exceptions->render(fn (\Illuminate\Http\Exceptions\ThrottleRequestsException $e, Request $r) => $r->is('api/*')
            ? $json('Terlalu banyak percobaan. Mohon tunggu sebentar lalu coba lagi.', 429) : null);

        $exceptions->render(function (\Illuminate\Database\UniqueConstraintViolationException $e, Request $r) use ($json) {
            if (! $r->is('api/*')) {
                return null;
            }
            $msg = $e->getMessage();
            if (str_contains($msg, 'users_email_unique')) {
                return $json('Email tersebut sudah terdaftar pada akun lain.', 422);
            }
            if (str_contains($msg, 'users_username_unique')) {
                return $json('Username tersebut sudah digunakan. Silakan pilih username lain.', 422);
            }
            if (str_contains($msg, 'sports_business_id_slug_unique')) {
                return $json('Kategori olahraga tersebut sudah ada.', 422);
            }
            if (str_contains($msg, 'business_customers_business_id_customer_id_unique')) {
                return $json('Pelanggan sudah terdaftar di tempat usaha ini.', 422);
            }
            return $json('Data yang sama sudah terdaftar di sistem.', 422);
        });
    })->create();
