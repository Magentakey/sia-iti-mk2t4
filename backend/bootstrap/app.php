<?php

use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\SecurityHeaders;
use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        api: __DIR__.'/../routes/api.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['permission' => EnsurePermission::class]);
        $middleware->append(SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (ValidationException $e, Request $r) {
            if ($r->is('api/*')) {
                return ApiResponse::error('Validasi gagal', 422, 'validation_error', $e->errors());
            }
        });
        $exceptions->render(function (AuthenticationException $e, Request $r) {
            if ($r->is('api/*')) {
                return ApiResponse::error('Belum login', 401, 'unauthenticated');
            }
        });
        // Laravel mengubah AuthorizationException menjadi AccessDeniedHttpException sebelum callback dijalankan.
        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $e, Request $r) {
            if ($r->is('api/*')) {
                return ApiResponse::error('Anda tidak memiliki akses ke sumber daya ini.', 403, 'forbidden');
            }
        });
        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $r) {
            if ($r->is('api/*')) {
                return ApiResponse::error('Data tidak ditemukan', 404, 'not_found');
            }
        });
    })->create();
