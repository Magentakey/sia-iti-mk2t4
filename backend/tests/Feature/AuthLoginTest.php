<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

class AuthLoginTest extends TestCase
{
    use RefreshDatabase;

    private const LOGIN = '/api/v1/auth/login';

    private function gagalLogin(string $username = 'admin', string $password = 'salah')
    {
        return $this->postJson(self::LOGIN, ['username' => $username, 'password' => $password]);
    }

    public function test_login_berhasil(): void
    {
        $this->seed();

        $this->postJson(self::LOGIN, ['username' => 'admin', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('code', 200)
            ->assertJsonStructure(['data' => ['accessToken', 'tokenType', 'expiresIn', 'user' => ['id', 'username', 'name', 'role', 'status']]]);
    }

    public function test_login_password_salah(): void
    {
        $this->seed();

        $this->gagalLogin()
            ->assertStatus(401)
            ->assertJsonPath('success', false);
    }

    public function test_me_butuh_token(): void
    {
        $this->getJson('/api/v1/me')->assertStatus(401);
    }

    public function test_me_dengan_token(): void
    {
        $this->seed();

        $token = $this->postJson(self::LOGIN, ['username' => 'admin', 'password' => 'password'])
            ->json('data.accessToken');

        $this->withToken($token)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.username', 'admin');
    }

    // ---- Kontrak respons (docs/api-conventions.md): code integer, error.type ----

    public function test_login_gagal_mengikuti_format_error_kontrak(): void
    {
        $this->seed();

        $res = $this->gagalLogin()->assertStatus(401);

        $this->assertSame(401, $res->json('code'));
        $this->assertSame('invalid_credentials', $res->json('error.type'));
        $this->assertNull($res->json('data'));
    }

    // ---- STRIDE S-01: tebak password dan credential stuffing ----

    #[Group('stride')]
    public function test_s01_pesan_error_seragam_untuk_semua_penyebab_gagal(): void
    {
        $this->seed();
        User::where('username', 'dosen01')->update(['status' => 'nonaktif']);

        $salah = $this->gagalLogin('admin', 'salah');
        $tidakAda = $this->gagalLogin('tidak-ada', 'apa-saja');
        $nonaktif = $this->gagalLogin('dosen01', 'password');

        foreach ([$salah, $tidakAda, $nonaktif] as $res) {
            $res->assertStatus(401);
            $this->assertSame('Username atau password salah.', $res->json('message'));
            $this->assertSame('invalid_credentials', $res->json('error.type'));
        }
    }

    #[Group('stride')]
    public function test_s01_lima_gagal_berturut_mengunci_akun_dengan_429(): void
    {
        $this->seed();

        for ($i = 0; $i < 5; $i++) {
            $this->gagalLogin()->assertStatus(401);
        }

        // Percobaan ke-6 ditolak walau password benar.
        $res = $this->postJson(self::LOGIN, ['username' => 'admin', 'password' => 'password'])
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        $this->assertSame(429, $res->json('code'));
        $this->assertSame('too_many_attempts', $res->json('error.type'));
        $this->assertGreaterThan(0, $res->json('error.details.retryAfter'));
    }

    #[Group('stride')]
    public function test_s01_kunci_berlaku_per_akun_bukan_seluruh_ip(): void
    {
        $this->seed();

        for ($i = 0; $i < 5; $i++) {
            $this->gagalLogin('admin')->assertStatus(401);
        }

        // Akun lain dari IP yang sama (mis. jaringan kampus) tetap bisa masuk.
        $this->postJson(self::LOGIN, ['username' => 'dosen01', 'password' => 'password'])->assertOk();
    }

    #[Group('stride')]
    public function test_s01_login_berhasil_mereset_hitungan_gagal(): void
    {
        $this->seed();

        for ($i = 0; $i < 4; $i++) {
            $this->gagalLogin()->assertStatus(401);
        }
        $this->postJson(self::LOGIN, ['username' => 'admin', 'password' => 'password'])->assertOk();

        // Hitungan mulai dari nol lagi: 4 gagal baru belum mengunci.
        for ($i = 0; $i < 4; $i++) {
            $this->gagalLogin()->assertStatus(401);
        }
        $this->postJson(self::LOGIN, ['username' => 'admin', 'password' => 'password'])->assertOk();
    }

    // ---- STRIDE I-03: respons tidak membocorkan field sensitif ----

    #[Group('stride')]
    public function test_i03_respons_login_dan_me_tidak_memuat_field_sensitif(): void
    {
        $this->seed();

        $login = $this->postJson(self::LOGIN, ['username' => 'admin', 'password' => 'password']);
        $me = $this->withToken($login->json('data.accessToken'))->getJson('/api/v1/me');

        foreach ([$login->json('data.user'), $me->json('data')] as $user) {
            $this->assertArrayNotHasKey('password', $user);
            $this->assertArrayNotHasKey('remember_token', $user);
        }
    }
}
