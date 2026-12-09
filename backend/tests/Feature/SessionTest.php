<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\RefreshToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** STRIDE S-02: refresh token dirotasi, di-hash, cookie httpOnly, deteksi pemakaian ulang, logout. */
#[Group('stride')]
class SessionTest extends TestCase
{
    use RefreshDatabase;

    private const COOKIE = 'refresh_token';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    /** Request JSON baru membawa cookie bila withCredentials() aktif, seperti fetch dengan credentials: 'include'. */
    private function bersihkanCookie(): void
    {
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->withCredentials();
    }

    /** @return array{0: string, 1: string} [access token, nilai cookie refresh] */
    private function masuk(string $username = 'dosen01', string $password = 'password'): array
    {
        $this->bersihkanCookie();
        $res = $this->postJson('/api/v1/auth/login', ['username' => $username, 'password' => $password])->assertOk();
        $cookie = $res->getCookie(self::COOKIE, false);
        $this->assertNotNull($cookie, 'Login harus mengirim cookie refresh token');

        return [$res->json('data.accessToken'), $cookie->getValue()];
    }

    private function refresh(?string $cookie, array $headers = [])
    {
        $this->bersihkanCookie();
        if ($cookie !== null) {
            $this->withUnencryptedCookie(self::COOKIE, $cookie);
        }

        return $this->postJson('/api/v1/auth/refresh', [], $headers);
    }

    private function keluar(?string $cookie, array $headers = [])
    {
        $this->bersihkanCookie();
        if ($cookie !== null) {
            $this->withUnencryptedCookie(self::COOKIE, $cookie);
        }

        return $this->postJson('/api/v1/auth/logout', [], $headers);
    }

    private function me(string $token)
    {
        $this->app['auth']->forgetGuards();
        $res = $this->withToken($token)->getJson('/api/v1/me');
        $this->flushHeaders();

        return $res;
    }

    // ---- Penerbitan ----

    public function test_s02_login_mengirim_cookie_httponly_dan_hanya_hash_disimpan(): void
    {
        config(['session_tokens.cookie.secure' => true]);
        $this->bersihkanCookie();
        $res = $this->postJson('/api/v1/auth/login', ['username' => 'dosen01', 'password' => 'password'])->assertOk();

        $cookie = $res->getCookie(self::COOKIE, false);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertTrue($cookie->isSecure());
        $this->assertSame('strict', $cookie->getSameSite());
        $this->assertSame('/api/v1/auth', $cookie->getPath());
        $this->assertGreaterThan(now()->addDays(6)->getTimestamp(), $cookie->getExpiresTime());

        // Nilai refresh token tidak ada di body, dan di database hanya hash-nya.
        $this->assertStringNotContainsString($cookie->getValue(), $res->getContent());
        $this->assertArrayNotHasKey('refreshToken', $res->json('data'));

        $row = RefreshToken::firstOrFail();
        $this->assertNotSame($cookie->getValue(), $row->token_hash);
        $this->assertSame(hash('sha256', $cookie->getValue()), $row->token_hash);
        $this->assertSame(64, strlen($cookie->getValue()));
    }

    public function test_s02_pengaturan_sesi_sesuai_rancangan(): void
    {
        $this->assertFalse((bool) config('session_tokens.cookie.secure'), 'Di lingkungan testing cookie tidak Secure (produksi: Secure)');
        $this->assertSame('strict', config('session_tokens.cookie.same_site'));
        $this->assertSame(15, config('session_tokens.access_ttl_minutes'));
        $this->assertSame(7, config('session_tokens.refresh_ttl_days'));
    }

    // ---- Rotasi ----

    public function test_s02_refresh_merotasi_token_dan_mencabut_access_token_lama(): void
    {
        [$a1, $c1] = $this->masuk();

        $res = $this->refresh($c1)->assertOk()->assertJsonPath('data.user.username', 'dosen01')->assertJsonPath('data.expiresIn', 900);
        $a2 = $res->json('data.accessToken');
        $c2 = $res->getCookie(self::COOKIE, false)->getValue();

        $this->assertNotSame($c1, $c2);
        $this->assertNotSame($a1, $a2);
        $this->me($a2)->assertOk()->assertJsonPath('data.username', 'dosen01');
        $this->me($a1)->assertStatus(401);

        $this->assertSame(2, RefreshToken::count());
        $this->assertNotNull(RefreshToken::where('token_hash', hash('sha256', $c1))->firstOrFail()->used_at);
        $this->assertSame(1, RefreshToken::whereNull('used_at')->count());
    }

    public function test_s02_rantai_sesi_berlanjut_selama_dipakai_dan_dibatasi_30_hari(): void
    {
        [, $cookie] = $this->masuk();

        for ($i = 0; $i < 4; $i++) {
            $this->travel(6)->days();
            $cookie = $this->refresh($cookie)->assertOk()->getCookie(self::COOKIE, false)->getValue();
        }

        $this->travel(5)->days(); // hari ke-29
        $cookie = $this->refresh($cookie)->assertOk()->getCookie(self::COOKIE, false)->getValue();

        $this->travel(2)->days(); // hari ke-31: melewati batas mutlak walau belum 7 hari sejak refresh terakhir
        $this->refresh($cookie)->assertStatus(401);
    }

    public function test_s02_refresh_kedaluwarsa_setelah_7_hari(): void
    {
        [, $cookie] = $this->masuk();

        $this->travel(8)->days();

        $this->refresh($cookie)->assertStatus(401);
    }

    // ---- Pemakaian ulang ----

    public function test_s02_pemakaian_ulang_token_lama_mencabut_seluruh_rantai(): void
    {
        [, $c1] = $this->masuk();
        $res = $this->refresh($c1)->assertOk();
        $a2 = $res->json('data.accessToken');
        $c2 = $res->getCookie(self::COOKIE, false)->getValue();

        $this->travel(11)->seconds();

        $reuse = $this->refresh($c1)->assertStatus(401);
        $this->assertTrue($reuse->getCookie(self::COOKIE, false)->isCleared());

        // Token baru milik rantai yang sama ikut tidak berlaku, access token juga.
        $this->refresh($c2)->assertStatus(401);
        $this->me($a2)->assertStatus(401);
        $this->assertSame(0, RefreshToken::whereNull('revoked_at')->count());

        $log = AuditLog::where('action', 'auth.refresh_reuse_detected')->firstOrFail();
        $this->assertSame('dosen01', $log->actor_username);
    }

    public function test_s02_permintaan_ganda_dalam_jeda_singkat_tidak_mencabut_rantai(): void
    {
        [, $c1] = $this->masuk();
        $c2 = $this->refresh($c1)->assertOk()->getCookie(self::COOKIE, false)->getValue();

        // Tab kedua mengirim cookie lama beberapa detik kemudian: ditolak, tetapi tanpa menghapus cookie baru.
        $dup = $this->refresh($c1)->assertStatus(401);
        $this->assertNull($dup->getCookie(self::COOKIE, false));
        $this->assertSame(0, AuditLog::where('action', 'auth.refresh_reuse_detected')->count());

        $this->refresh($c2)->assertOk();
    }

    public function test_s02_cookie_tidak_ada_atau_tidak_dikenal_ditolak(): void
    {
        $this->refresh(null)->assertStatus(401)->assertJsonPath('error.type', 'unauthenticated');

        $res = $this->refresh(str_repeat('a', 64))->assertStatus(401);
        $this->assertTrue($res->getCookie(self::COOKIE, false)->isCleared());
    }

    public function test_s02_hash_token_tidak_bisa_dipakai_sebagai_token(): void
    {
        [, $cookie] = $this->masuk();
        $hash = RefreshToken::firstOrFail()->token_hash;

        $this->refresh($hash)->assertStatus(401);
        $this->refresh($cookie)->assertOk();
    }

    // ---- Akun nonaktif ----

    public function test_s02_akun_nonaktif_tidak_bisa_refresh(): void
    {
        [, $cookie] = $this->masuk();
        User::where('username', 'dosen01')->update(['status' => 'nonaktif']);

        $this->refresh($cookie)->assertStatus(401);
        $this->assertSame(0, RefreshToken::whereNull('revoked_at')->count());
    }

    public function test_s02_ubah_role_nonaktif_dan_reset_password_oleh_admin_mencabut_refresh_token(): void
    {
        [, $cMahasiswa] = $this->masuk('mahasiswa01');
        [, $cPimpinan] = $this->masuk('pimpinan');
        [, $cProdi] = $this->masuk('stafprodi');
        [, $cDosen] = $this->masuk('dosen01');

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', 'admin')->firstOrFail());

        $id = fn (string $u) => User::where('username', $u)->firstOrFail()->id;
        $this->patchJson('/api/v1/users/'.$id('mahasiswa01'), ['role' => 'dosen'])->assertOk();
        $this->patchJson('/api/v1/users/'.$id('pimpinan'), ['status' => 'nonaktif'])->assertOk();
        $this->putJson('/api/v1/users/'.$id('stafprodi').'/password', ['password' => 'sandi-baru-9'])->assertOk();

        $this->refresh($cMahasiswa)->assertStatus(401);
        $this->refresh($cPimpinan)->assertStatus(401);
        $this->refresh($cProdi)->assertStatus(401);
        // Akun yang tidak disentuh tetap berjalan.
        $this->refresh($cDosen)->assertOk();
    }

    public function test_s02_ganti_password_mencabut_sesi_perangkat_lain_tetapi_bukan_yang_dipakai(): void
    {
        [$aA, $cA] = $this->masuk('dosen01');
        [$aB, $cB] = $this->masuk('dosen01');

        $this->app['auth']->forgetGuards();
        $this->withToken($aA)->patchJson('/api/v1/me', ['currentPassword' => 'password', 'newPassword' => 'sandi-baru-9'])->assertOk();
        $this->flushHeaders();

        $this->refresh($cB)->assertStatus(401);
        $this->me($aB)->assertStatus(401);
        $this->me($aA)->assertOk();
        $this->refresh($cA)->assertOk();
    }

    // ---- Logout ----

    public function test_s02_logout_mencabut_rantai_dan_menghapus_cookie(): void
    {
        [$a1, $c1] = $this->masuk();

        $res = $this->keluar($c1)->assertOk();
        $this->assertTrue($res->getCookie(self::COOKIE, false)->isCleared());

        $this->refresh($c1)->assertStatus(401);
        $this->me($a1)->assertStatus(401);
        $this->assertSame(1, AuditLog::where('action', 'auth.logout')->count());
    }

    public function test_s02_logout_cukup_dengan_cookie_walau_access_token_kedaluwarsa(): void
    {
        [, $c1] = $this->masuk();

        $this->travel(20)->minutes(); // access token 15 menit sudah habis

        $this->keluar($c1)->assertOk();
        $this->refresh($c1)->assertStatus(401);
    }

    public function test_s02_logout_satu_perangkat_tidak_mengeluarkan_perangkat_lain(): void
    {
        [, $cA] = $this->masuk();
        [, $cB] = $this->masuk();

        $this->keluar($cA)->assertOk();

        $this->refresh($cA)->assertStatus(401);
        $this->refresh($cB)->assertOk();
    }

    public function test_s02_logout_tanpa_cookie_tetap_200(): void
    {
        $this->keluar(null)->assertOk();
        $this->keluar(str_repeat('b', 64))->assertOk();
    }

    public function test_s02_logout_semua_perangkat(): void
    {
        [$aA, $cA] = $this->masuk();
        [, $cB] = $this->masuk();

        $this->bersihkanCookie();
        $this->postJson('/api/v1/auth/logout-all')->assertStatus(401);

        $this->app['auth']->forgetGuards();
        $res = $this->withToken($aA)->postJson('/api/v1/auth/logout-all')->assertOk();
        $this->flushHeaders();
        $this->assertTrue($res->getCookie(self::COOKIE, false)->isCleared());

        $this->refresh($cA)->assertStatus(401);
        $this->refresh($cB)->assertStatus(401);
        $this->assertSame(0, User::where('username', 'dosen01')->firstOrFail()->tokens()->count());
        $this->assertSame(1, AuditLog::where('action', 'auth.logout_all')->count());
    }

    // ---- Asal permintaan (lapisan tambahan di samping SameSite) ----

    public function test_s02_asal_tidak_dikenal_ditolak_tanpa_memakai_token(): void
    {
        [, $cookie] = $this->masuk();

        $this->refresh($cookie, ['Origin' => 'http://situs-jahat.example'])->assertStatus(403)->assertJsonPath('error.type', 'forbidden');
        $this->keluar($cookie, ['Origin' => 'http://situs-jahat.example'])->assertStatus(403);

        // Token tidak terpakai dan rantai tidak tercabut.
        $this->assertNull(RefreshToken::firstOrFail()->used_at);
        $this->refresh($cookie, ['Origin' => 'http://localhost:5173'])->assertOk();
    }
}
