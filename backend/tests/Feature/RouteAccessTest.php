<?php

namespace Tests\Feature;

use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * STRIDE E-01 (default tolak): semua route API wajib login kecuali yang
 * sengaja didaftarkan publik di bawah. Route baru yang lupa dilindungi
 * membuat test ini gagal.
 */
class RouteAccessTest extends TestCase
{
    private const PUBLIC_ROUTES = [
        'GET api/v1/health-check',
        'POST api/v1/auth/login',
        'POST api/v1/auth/refresh',
        'POST api/v1/auth/logout',
        'POST api/v1/auth/verify-email',
        'POST api/v1/auth/resend-code',
        'POST api/v1/auth/forgot-password',
        'POST api/v1/auth/reset-password',
        'GET api/v1/public/letters/verify/{code}',
    ];

    #[Group('stride')]
    public function test_e01_semua_route_api_kecuali_daftar_publik_butuh_login(): void
    {
        $tanpaLogin = [];

        /** @var LaravelRoute $route */
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }

            foreach ($route->methods() as $method) {
                if (in_array($method, ['HEAD', 'OPTIONS'], true)) {
                    continue;
                }

                $id = $method.' '.$route->uri();
                $dilindungi = in_array('auth:sanctum', $route->gatherMiddleware(), true);

                if (! $dilindungi && ! in_array($id, self::PUBLIC_ROUTES, true)) {
                    $tanpaLogin[] = $id;
                }
            }
        }

        $this->assertSame([], $tanpaLogin, 'Route API tanpa auth:sanctum dan tidak ada di daftar publik: '.implode(', ', $tanpaLogin));
    }

    #[Group('stride')]
    public function test_e01_daftar_publik_tidak_memuat_route_yang_sudah_tidak_ada(): void
    {
        $ada = [];
        foreach (Route::getRoutes() as $route) {
            foreach ($route->methods() as $method) {
                $ada[] = $method.' '.$route->uri();
            }
        }

        foreach (self::PUBLIC_ROUTES as $id) {
            $this->assertContains($id, $ada, "Entri publik usang: $id");
        }
    }
}
