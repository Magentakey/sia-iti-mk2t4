<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * STRIDE E-01 / I-03: matriks izin diuji sel demi sel, default tolak.
 */
class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    /** Route terautentikasi yang sengaja tanpa izin khusus (cukup login). */
    private const LOGIN_ONLY = ['GET api/v1/me', 'PATCH api/v1/me', 'POST api/v1/auth/logout-all', 'GET api/v1/me/photo', 'POST api/v1/me/photo', 'DELETE api/v1/me/photo', 'GET api/v1/demo/accounts', 'POST api/v1/demo/switch'];   // dua terakhir: fitur sementara demo, hapus bersama DemoSwitchController

    private function userDenganRole(Role $role): User
    {
        return User::factory()->create(['role' => $role, 'username' => 'u-'.$role->value]);
    }

    #[Group('stride')]
    public function test_e01_setiap_sel_matriks_izin_sesuai_konfigurasi(): void
    {
        $matriks = config('permissions');
        $this->assertNotEmpty($matriks);

        foreach (array_keys($matriks) as $izin) {
            Route::middleware(['auth:sanctum', 'permission:'.$izin])
                ->get('api/v1/_probe/'.$izin, fn () => ApiResponse::success());
        }

        foreach (Role::cases() as $role) {
            Sanctum::actingAs($this->userDenganRole($role));

            foreach ($matriks as $izin => $diizinkan) {
                $res = $this->getJson('/api/v1/_probe/'.$izin);

                in_array($role->value, $diizinkan, true)
                    ? $res->assertOk()
                    : $res->assertStatus(403)->assertJsonPath('error.type', 'forbidden');
            }

            $this->app['auth']->forgetGuards();
            User::query()->delete();
        }
    }

    #[Group('stride')]
    public function test_e01_izin_tidak_dikenal_ditolak_untuk_semua_role(): void
    {
        Route::middleware(['auth:sanctum', 'permission:tidak.ada'])
            ->get('api/v1/_probe/tidak-ada', fn () => ApiResponse::success());

        foreach (Role::cases() as $role) {
            Sanctum::actingAs($this->userDenganRole($role));
            $this->getJson('/api/v1/_probe/tidak-ada')->assertStatus(403);

            $this->app['auth']->forgetGuards();
            User::query()->delete();
        }
    }

    #[Group('stride')]
    public function test_e01_matriks_hanya_memuat_role_yang_valid(): void
    {
        $valid = array_map(fn (Role $r) => $r->value, Role::cases());

        foreach (config('permissions') as $izin => $roles) {
            $this->assertNotEmpty($roles, "Izin {$izin} tanpa role.");
            $this->assertSame([], array_diff($roles, $valid), "Role tidak dikenal pada izin {$izin}.");
        }
    }

    #[Group('stride')]
    public function test_e01_route_terautentikasi_wajib_punya_izin_kecuali_daftar_login_saja(): void
    {
        $tanpaIzin = [];

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }

            $middleware = $route->gatherMiddleware();

            if (! in_array('auth:sanctum', $middleware, true)) {
                continue; // route publik dijaga RouteAccessTest
            }

            $punyaIzin = collect($middleware)->contains(fn ($m) => is_string($m) && str_starts_with($m, 'permission:'));

            foreach ($route->methods() as $method) {
                $id = $method.' '.$route->uri();

                if (! in_array($method, ['HEAD', 'OPTIONS'], true) && ! $punyaIzin && ! in_array($id, self::LOGIN_ONLY, true)) {
                    $tanpaIzin[] = $id;
                }
            }
        }

        $this->assertSame([], $tanpaIzin, 'Route login tanpa middleware permission: '.implode(', ', $tanpaIzin));
    }

    // ---- I-03: header keamanan dan versi PHP ----

    #[Group('stride')]
    public function test_i03_header_keamanan_ada_dan_versi_php_tersembunyi(): void
    {
        $this->getJson('/api/v1/health-check')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeaderMissing('X-Powered-By');
    }

    #[Group('stride')]
    public function test_i03_error_tidak_membocorkan_detail_internal(): void
    {
        $res = $this->getJson('/api/v1/rute-yang-tidak-ada')->assertStatus(404);

        $this->assertSame('not_found', $res->json('error.type'));
        $this->assertStringNotContainsString('vendor', $res->getContent());
        $this->assertStringNotContainsString('.php', $res->getContent());
    }
}
