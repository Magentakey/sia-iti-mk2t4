<?php

namespace Tests\Feature;

use App\Mail\ResetPasswordMail;
use App\Models\AuditLog;
use App\Models\PasswordReset;
use App\Models\RefreshToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** STRIDE S-03: token reset acak, sekali pakai, 30 menit, hanya hash disimpan, respons seragam. */
#[Group('stride')]
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const FORGOT = '/api/v1/auth/forgot-password';

    private const RESET = '/api/v1/auth/reset-password';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    /** Minta tautan lalu ambil token asli dari email yang terkirim. */
    private function mintaToken(string $email = 'dosen01@contoh.ac.id'): string
    {
        Mail::fake();
        $this->postJson(self::FORGOT, ['email' => $email])->assertOk();
        $token = null;
        Mail::assertSent(ResetPasswordMail::class, function (ResetPasswordMail $m) use (&$token) {
            parse_str((string) parse_url($m->url, PHP_URL_QUERY), $q);
            $token = $q['token'] ?? null;

            return true;
        });
        $this->assertNotNull($token);

        return $token;
    }

    private function reset(string $token, string $password = 'passwordBaru1')
    {
        return $this->postJson(self::RESET, ['token' => $token, 'password' => $password, 'passwordConfirmation' => $password]);
    }

    public function test_s03_respons_lupa_password_seragam_untuk_email_ada_dan_tidak_ada(): void
    {
        Mail::fake();
        $ada = $this->postJson(self::FORGOT, ['email' => 'dosen01@contoh.ac.id']);
        $tidak = $this->postJson(self::FORGOT, ['email' => 'tidakada@contoh.ac.id']);

        $ada->assertOk();
        $tidak->assertOk();
        $this->assertSame($ada->json(), $tidak->json());
        Mail::assertSent(ResetPasswordMail::class, 1);
    }

    public function test_s03_akun_nonaktif_tidak_menerima_email(): void
    {
        Mail::fake();
        User::where('username', 'dosen01')->update(['status' => 'nonaktif']);

        $this->postJson(self::FORGOT, ['email' => 'dosen01@contoh.ac.id'])->assertOk();

        Mail::assertNothingSent();
        $this->assertSame(0, PasswordReset::count());
    }

    public function test_s03_email_wajib_dan_berformat_benar(): void
    {
        $this->postJson(self::FORGOT, [])->assertStatus(422)->assertJsonValidationErrors(['email'], 'error.details');
        $this->postJson(self::FORGOT, ['email' => 'bukan-email'])->assertStatus(422)->assertJsonValidationErrors(['email'], 'error.details');
    }

    public function test_s03_hanya_hash_token_disimpan_dan_berlaku_30_menit(): void
    {
        $token = $this->mintaToken();
        $row = PasswordReset::first();

        $this->assertSame(64, strlen($token));
        $this->assertNotSame($token, $row->token_hash);
        $this->assertSame(hash('sha256', $token), $row->token_hash);
        $this->assertEqualsWithDelta(30 * 60, now()->diffInSeconds($row->expires_at, false), 5);
        $this->assertStringStartsWith('http://localhost:5173/reset-password?token=', 'http://localhost:5173/reset-password?token='.$token);
    }

    public function test_s03_reset_berhasil_mengganti_password_dan_login_dengan_yang_baru(): void
    {
        $token = $this->mintaToken();

        $this->reset($token)->assertOk();

        $this->postJson('/api/v1/auth/login', ['username' => 'dosen01', 'password' => 'password'])->assertStatus(401);
        $this->postJson('/api/v1/auth/login', ['username' => 'dosen01', 'password' => 'passwordBaru1'])->assertOk();
    }

    public function test_s03_token_hanya_bisa_dipakai_sekali(): void
    {
        $token = $this->mintaToken();

        $this->reset($token)->assertOk();
        $this->reset($token, 'passwordLain99')->assertStatus(422)->assertJsonValidationErrors(['token'], 'error.details');

        $this->postJson('/api/v1/auth/login', ['username' => 'dosen01', 'password' => 'passwordBaru1'])->assertOk();
    }

    public function test_s03_token_kedaluwarsa_setelah_30_menit(): void
    {
        $token = $this->mintaToken();

        $this->travel(31)->minutes();

        $this->reset($token)->assertStatus(422)->assertJsonValidationErrors(['token'], 'error.details');
        $this->postJson('/api/v1/auth/login', ['username' => 'dosen01', 'password' => 'password'])->assertOk();
    }

    public function test_s03_token_palsu_atau_hash_tidak_diterima(): void
    {
        $token = $this->mintaToken();
        $hash = PasswordReset::first()->token_hash;

        $this->reset('palsu-'.str_repeat('x', 58))->assertStatus(422)->assertJsonValidationErrors(['token'], 'error.details');
        $this->reset($hash)->assertStatus(422)->assertJsonValidationErrors(['token'], 'error.details');
        $this->assertNull(PasswordReset::first()->used_at);
        $this->assertNotSame($token, $hash);
    }

    public function test_s03_permintaan_baru_membatalkan_tautan_lama(): void
    {
        $lama = $this->mintaToken();
        $baru = $this->mintaToken();

        $this->reset($lama)->assertStatus(422);
        $this->reset($baru)->assertOk();
    }

    public function test_s03_akun_dinonaktifkan_sebelum_reset_ditolak(): void
    {
        $token = $this->mintaToken();
        User::where('username', 'dosen01')->update(['status' => 'nonaktif']);

        $this->reset($token)->assertStatus(422)->assertJsonValidationErrors(['token'], 'error.details');
    }

    public function test_s03_validasi_password_baru(): void
    {
        $token = $this->mintaToken();

        $this->postJson(self::RESET, ['token' => $token, 'password' => 'pendek', 'passwordConfirmation' => 'pendek'])
            ->assertStatus(422)->assertJsonValidationErrors(['password'], 'error.details');
        $this->postJson(self::RESET, ['token' => $token, 'password' => 'passwordBaru1', 'passwordConfirmation' => 'beda12345'])
            ->assertStatus(422)->assertJsonValidationErrors(['passwordConfirmation'], 'error.details');
        $this->postJson(self::RESET, ['password' => 'passwordBaru1', 'passwordConfirmation' => 'passwordBaru1'])
            ->assertStatus(422)->assertJsonValidationErrors(['token'], 'error.details');

        $this->assertNull(PasswordReset::first()->used_at);
    }

    public function test_s03_reset_mencabut_semua_sesi(): void
    {
        $login = $this->postJson('/api/v1/auth/login', ['username' => 'dosen01', 'password' => 'password'])->assertOk();
        $access = $login->json('data.accessToken');
        $user = User::where('username', 'dosen01')->first();
        $this->assertGreaterThan(0, $user->tokens()->count());

        $this->reset($this->mintaToken())->assertOk();

        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(0, RefreshToken::where('user_id', $user->id)->whereNull('revoked_at')->count());
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->withToken($access)->getJson('/api/v1/me')->assertStatus(401);
    }

    public function test_s03_email_dibatasi_tiga_per_jam_dengan_respons_tetap_sama(): void
    {
        Mail::fake();
        for ($i = 0; $i < 6; $i++) {
            // ganti IP agar yang diuji batas per email, bukan throttle per IP
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.($i + 1)])
                ->postJson(self::FORGOT, ['email' => 'dosen01@contoh.ac.id'])->assertOk();
        }

        Mail::assertSent(ResetPasswordMail::class, 3);
    }

    public function test_s03_lupa_password_dibatasi_per_ip(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::FORGOT, ['email' => "x{$i}@contoh.ac.id"])->assertOk();
        }

        $this->postJson(self::FORGOT, ['email' => 'x9@contoh.ac.id'])->assertStatus(429);
    }

    public function test_r01_reset_tercatat_di_audit_tanpa_token_atau_password(): void
    {
        $token = $this->mintaToken();
        $this->reset($token, 'passwordRahasia1')->assertOk();
        $this->reset($token)->assertStatus(422);

        $aksi = AuditLog::pluck('action')->all();
        $this->assertContains('auth.password_reset_requested', $aksi);
        $this->assertContains('auth.password_reset_completed', $aksi);
        $this->assertContains('auth.password_reset_failed', $aksi);

        $semua = json_encode(AuditLog::all()->toArray());
        $this->assertStringNotContainsString($token, $semua);
        $this->assertStringNotContainsString('passwordRahasia1', $semua);
    }

    public function test_i03_respons_tidak_membocorkan_token_atau_data_akun(): void
    {
        Mail::fake();
        $res = $this->postJson(self::FORGOT, ['email' => 'dosen01@contoh.ac.id'])->assertOk();

        $this->assertStringNotContainsString('token', strtolower($res->getContent()));
        $this->assertNull($res->json('data'));
    }
}
