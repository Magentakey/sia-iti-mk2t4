<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\RefreshToken;
use App\Models\User;
use App\Support\Totp;
use App\Support\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Verifikasi dua langkah TOTP wajib semua role (S-01, S-02, E-02, R-02). */
#[Group('stride')]
class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['two_factor.enforced' => true]);
        RateLimiter::clear('x');
    }

    public static function semuaAkun(): array
    {
        return array_map(fn ($u) => [$u], ['admin', 'stafakademik', 'stafprodi', 'pimpinan', 'stafkeuangan', 'dosen01', 'mahasiswa01']);
    }

    private function login(string $username = 'mahasiswa01'): TestResponse
    {
        return $this->postJson('/api/v1/auth/login', ['username' => $username, 'password' => 'password']);
    }

    /** Pasang authenticator lewat alur login; mengembalikan [secret, recoveryCodes, response akhir]. */
    private function pasang(string $username = 'mahasiswa01'): array
    {
        $ch = $this->login($username)->assertOk()->assertJsonPath('data.twoFactor', 'setup')->json('data.challenge');
        $secret = $this->postJson('/api/v1/auth/2fa/setup', ['challenge' => $ch])->assertOk()->json('data.secret');
        $res = $this->postJson('/api/v1/auth/2fa/enable', ['challenge' => $ch, 'code' => Totp::code($secret, Totp::step())])->assertOk();

        return [$secret, $res->json('data.recoveryCodes'), $res];
    }

    // ---- TOTP murni ----

    public function test_totp_sesuai_vektor_uji_rfc_6238(): void
    {
        $secret = Totp::base32Encode('12345678901234567890');
        foreach ([59 => '287082', 1111111109 => '081804', 1111111111 => '050471', 1234567890 => '005924', 2000000000 => '279037'] as $time => $kode) {
            $this->assertSame($kode, Totp::code($secret, Totp::step($time)), "t={$time}");
        }
        $this->assertSame('12345678901234567890', Totp::base32Decode($secret));
    }

    public function test_verifikasi_menerima_jendela_satu_langkah_dan_menolak_ulang_dan_format_salah(): void
    {
        $secret = Totp::generateSecret();
        $t = 1700000000;
        $now = Totp::step($t);
        $this->assertSame($now, Totp::verify($secret, Totp::code($secret, $now), null, $t));
        $this->assertSame($now - 1, Totp::verify($secret, Totp::code($secret, $now - 1), null, $t));
        $this->assertNull(Totp::verify($secret, Totp::code($secret, $now - 3), null, $t));
        $this->assertNull(Totp::verify($secret, Totp::code($secret, $now), $now, $t), 'langkah yang sama tidak boleh dipakai dua kali');
        foreach (['', 'abcdef', '12345', '1234567', '12 34'] as $bad) {
            $this->assertNull(Totp::verify($secret, $bad, null, $t));
        }
        $this->assertSame(32, strlen($secret));
    }

    // ---- Login ----

    #[DataProvider('semuaAkun')]
    public function test_semua_role_wajib_memasang_lalu_masuk_dengan_kode(string $username): void
    {
        $login = $this->login($username)->assertOk()->assertJsonPath('data.twoFactor', 'setup');
        $this->assertArrayNotHasKey('accessToken', $login->json('data'));   // belum ada sesi
        $this->assertSame(0, RefreshToken::count());

        [$secret, $codes, $res] = $this->pasang($username);
        $this->assertNotEmpty($res->json('data.accessToken'));
        $this->assertCount(8, $codes);
        $this->assertTrue(TwoFactor::enabled(User::where('username', $username)->first()));

        // Login berikutnya: wajib kode. Langkah yang sudah dipakai ditolak, jadi gunakan langkah berikutnya.
        $ch = $this->login($username)->assertJsonPath('data.twoFactor', 'required')->json('data.challenge');
        $this->postJson('/api/v1/auth/2fa/verify', ['challenge' => $ch, 'code' => Totp::code($secret, Totp::step() + 1)])->assertOk()
            ->assertJsonPath('data.user.username', $username);
        $this->assertTrue(AuditLog::where('action', 'auth.2fa_enabled')->exists());
    }

    public function test_kode_salah_ditolak_dan_tantangan_hangus_setelah_lima_kali(): void
    {
        [$secret] = $this->pasang();
        $ch = $this->login()->json('data.challenge');
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/v1/auth/2fa/verify', ['challenge' => $ch, 'code' => '000000'])->assertStatus(422)->assertJsonPath('error.type', 'invalid_code');
        }
        $this->postJson('/api/v1/auth/2fa/verify', ['challenge' => $ch, 'code' => '000000'])->assertStatus(422);
        // Tantangan sudah hangus: kode benar pun tidak menolong, harus login ulang dengan password.
        $this->postJson('/api/v1/auth/2fa/verify', ['challenge' => $ch, 'code' => Totp::code($secret, Totp::step() + 1)])->assertStatus(401)->assertJsonPath('error.type', 'challenge_expired');
        $this->assertSame(5, AuditLog::where('action', 'auth.2fa_failed')->count());
    }

    public function test_kode_yang_sama_tidak_bisa_dipakai_dua_kali(): void
    {
        [$secret] = $this->pasang();
        $kode = Totp::code($secret, Totp::step() + 1);
        $ch = $this->login()->json('data.challenge');
        $this->postJson('/api/v1/auth/2fa/verify', ['challenge' => $ch, 'code' => $kode])->assertOk();
        $ch2 = $this->login()->json('data.challenge');
        $this->postJson('/api/v1/auth/2fa/verify', ['challenge' => $ch2, 'code' => $kode])->assertStatus(422);
    }

    public function test_tantangan_tidak_valid_atau_milik_langkah_lain_ditolak(): void
    {
        $this->postJson('/api/v1/auth/2fa/verify', ['challenge' => 'ngawur', 'code' => '123456'])->assertStatus(401);
        $this->postJson('/api/v1/auth/2fa/enable', ['challenge' => 'ngawur', 'code' => '123456'])->assertStatus(401);

        // Tantangan 'setup' tidak bisa dipakai untuk verify (melewati kode), dan sebaliknya.
        $setup = $this->login()->json('data.challenge');
        $this->postJson('/api/v1/auth/2fa/verify', ['challenge' => $setup, 'code' => '123456'])->assertStatus(401);
        $this->pasang();
        $required = $this->login()->json('data.challenge');
        $this->postJson('/api/v1/auth/2fa/setup', ['challenge' => $required])->assertStatus(401);
        $this->postJson('/api/v1/auth/2fa/enable', ['challenge' => $required, 'code' => '123456'])->assertStatus(401);
    }

    public function test_enable_tanpa_setup_dan_dengan_kode_salah_ditolak(): void
    {
        $ch = $this->login()->json('data.challenge');
        $this->postJson('/api/v1/auth/2fa/enable', ['challenge' => $ch, 'code' => '123456'])->assertStatus(409);
        $this->postJson('/api/v1/auth/2fa/setup', ['challenge' => $ch])->assertOk();
        $this->postJson('/api/v1/auth/2fa/enable', ['challenge' => $ch, 'code' => '000000'])->assertStatus(422);
        $this->assertFalse(TwoFactor::enabled(User::where('username', 'mahasiswa01')->first()));
    }

    public function test_batas_percobaan_per_akun_bertahan_walau_login_ulang(): void
    {
        $this->pasang();
        for ($i = 0; $i < 10; $i++) {
            $ch = $this->login()->json('data.challenge');
            $this->postJson('/api/v1/auth/2fa/verify', ['challenge' => $ch, 'code' => '000000']);
        }
        $ch = $this->login()->json('data.challenge');
        $this->postJson('/api/v1/auth/2fa/verify', ['challenge' => $ch, 'code' => '000000'])->assertStatus(429)->assertJsonPath('error.type', 'too_many_attempts');
    }

    public function test_rahasia_tidak_pernah_bocor_di_api(): void
    {
        [$secret, $codes] = $this->pasang();
        $user = User::where('username', 'mahasiswa01')->first();
        $this->assertStringNotContainsString($secret, json_encode($user->toArray()));
        $this->assertNotSame($secret, DB::table('users')->where('id', $user->id)->value('two_factor_secret'), 'rahasia tersimpan terenkripsi');

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($user);
        $this->getJson('/api/v1/me')->assertOk();
        $this->assertStringNotContainsString($secret, $this->getJson('/api/v1/me')->getContent());
        $json = $this->getJson('/api/v1/me/2fa')->assertOk()->assertJsonPath('data.enabled', true)->assertJsonPath('data.recoveryRemaining', 8)->getContent();
        $this->assertStringNotContainsString($secret, $json);
        $this->assertStringNotContainsString($codes[0], $json);
    }

    // ---- Kode pemulihan ----

    public function test_kode_pemulihan_sekali_pakai(): void
    {
        [, $codes] = $this->pasang();
        $ch = $this->login()->json('data.challenge');
        $this->postJson('/api/v1/auth/2fa/verify', ['challenge' => $ch, 'recoveryCode' => strtoupper($codes[0])])->assertOk()->assertJsonPath('data.recoveryRemaining', 7);
        $ch = $this->login()->json('data.challenge');
        $this->postJson('/api/v1/auth/2fa/verify', ['challenge' => $ch, 'recoveryCode' => $codes[0]])->assertStatus(422);
        $this->postJson('/api/v1/auth/2fa/verify', ['challenge' => $ch, 'recoveryCode' => $codes[1]])->assertOk();
        $this->assertSame(2, AuditLog::where('action', 'auth.2fa_recovery_used')->count());
    }

    public function test_kode_pemulihan_baru_butuh_password_dan_kode_dan_mematikan_yang_lama(): void
    {
        [$secret, $codes] = $this->pasang();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', 'mahasiswa01')->first());
        $kode = fn (int $plus) => Totp::code($secret, Totp::step() + $plus);

        $this->postJson('/api/v1/me/2fa/recovery-codes', ['password' => 'salah', 'code' => $kode(1)])->assertStatus(422);
        $this->postJson('/api/v1/me/2fa/recovery-codes', ['password' => 'password', 'code' => '000000'])->assertStatus(422);
        $baru = $this->postJson('/api/v1/me/2fa/recovery-codes', ['password' => 'password', 'code' => $kode(1)])->assertOk()->json('data.recoveryCodes');
        $this->assertCount(8, $baru);

        $this->app['auth']->forgetGuards();
        $ch = $this->login()->json('data.challenge');
        $this->postJson('/api/v1/auth/2fa/verify', ['challenge' => $ch, 'recoveryCode' => $codes[0]])->assertStatus(422);
        $this->postJson('/api/v1/auth/2fa/verify', ['challenge' => $ch, 'recoveryCode' => $baru[0]])->assertOk();
    }

    // ---- Penegakan ----

    public function test_refresh_sesi_lama_tanpa_2fa_dicabut_saat_wajib(): void
    {
        config(['two_factor.enforced' => false]);
        $this->withCredentials();
        $login = $this->login()->assertOk();
        $this->assertNotEmpty($login->json('data.accessToken'));   // sebelum wajib: login biasa
        $cookie = $login->getCookie(config('session_tokens.cookie.name'), false)->getValue();

        config(['two_factor.enforced' => true]);
        $this->defaultCookies = [];
        $this->withCredentials()->withUnencryptedCookie(config('session_tokens.cookie.name'), $cookie);
        $this->postJson('/api/v1/auth/refresh', [], ['Origin' => 'http://localhost:5173'])->assertStatus(401);
        $this->assertSame(0, RefreshToken::whereNull('revoked_at')->count());
    }

    public function test_akun_dengan_2fa_sukarela_tetap_butuh_kode_walau_tidak_wajib(): void
    {
        [$secret] = $this->pasang();
        config(['two_factor.enforced' => false]);
        $this->login()->assertOk()->assertJsonPath('data.twoFactor', 'required');
        $this->login('dosen01')->assertOk()->assertJsonPath('data.user.username', 'dosen01');
    }

    public function test_password_salah_tidak_membuka_tantangan(): void
    {
        $this->postJson('/api/v1/auth/login', ['username' => 'mahasiswa01', 'password' => 'salah'])->assertStatus(401);
        $this->assertNull(Cache::get('2fa:challenge:x'));
    }

    // ---- Admin ----

    public function test_admin_mengatur_ulang_2fa_akun_lain_dengan_alasan_dan_sesi_dicabut(): void
    {
        $this->pasang();
        $mhs = User::where('username', 'mahasiswa01')->first();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', 'admin')->first());

        $this->deleteJson("/api/v1/users/{$mhs->id}/2fa", [])->assertStatus(422);
        $this->deleteJson("/api/v1/users/{$mhs->id}/2fa", ['reason' => 'Ponsel hilang'])->assertOk();
        $this->assertFalse(TwoFactor::enabled($mhs->fresh()));
        $this->assertSame(0, RefreshToken::where('user_id', $mhs->id)->whereNull('revoked_at')->count());
        $this->assertTrue(AuditLog::where('action', 'user.2fa.reset')->where('reason', 'Ponsel hilang')->exists());
        $this->deleteJson('/api/v1/users/'.User::where('username', 'admin')->value('id').'/2fa', ['reason' => 'tes diri'])->assertStatus(422);

        $this->login()->assertJsonPath('data.twoFactor', 'setup');   // harus memasang ulang
    }

    #[DataProvider('bukanAdmin')]
    public function test_selain_admin_tidak_boleh_mengatur_ulang_2fa(string $username): void
    {
        $mhs = User::where('username', 'mahasiswa01')->first();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', $username)->first());
        $this->deleteJson("/api/v1/users/{$mhs->id}/2fa", ['reason' => 'coba coba'])->assertStatus(403);
    }

    public static function bukanAdmin(): array
    {
        return array_map(fn ($u) => [$u], ['stafakademik', 'stafprodi', 'pimpinan', 'stafkeuangan', 'dosen01', 'mahasiswa01']);
    }

    public function test_perintah_kode_demo_hanya_di_lingkungan_lokal(): void
    {
        $this->artisan('2fa:code', ['username' => 'mahasiswa01'])->assertExitCode(1);   // environment testing
    }
}
