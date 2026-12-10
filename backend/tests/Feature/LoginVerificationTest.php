<?php

namespace Tests\Feature;

use App\Mail\NotificationMail;
use App\Models\AuditLog;
use App\Models\RefreshToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Verifikasi login lewat kode email, semua role (S-01, S-02, E-02, R-02). */
#[Group('stride')]
class LoginVerificationTest extends TestCase
{
    use RefreshDatabase;

    private ?string $lastCode = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['login_verification.enabled' => true, 'login_verification.resend_seconds' => 0]);
        Mail::fake();
    }

    public static function semuaAkun(): array
    {
        return array_map(fn ($u) => [$u], ['admin', 'stafakademik', 'stafprodi', 'pimpinan', 'stafkeuangan', 'dosen01', 'mahasiswa01']);
    }

    private function login(string $username = 'mahasiswa01', string $password = 'password'): TestResponse
    {
        return $this->postJson('/api/v1/auth/login', ['username' => $username, 'password' => $password]);
    }

    /** Kode yang dikirim lewat email terakhir (diambil dari isi email). */
    private function kode(): string
    {
        $mails = Mail::sent(NotificationMail::class);
        $this->assertNotEmpty($mails);
        preg_match('/(\d{6})/', $mails->last()->render(), $m);

        return $m[1];
    }

    public function test_password_benar_mengirim_kode_dan_belum_membuat_sesi(): void
    {
        $res = $this->login()->assertOk()->assertJsonPath('data.emailVerification', true);
        $this->assertArrayNotHasKey('accessToken', $res->json('data'));
        $this->assertSame(0, RefreshToken::count());
        $this->assertSame(0, PersonalAccessToken::count());
        Mail::assertSent(NotificationMail::class, fn ($m) => $m->hasTo('mahasiswa01@contoh.ac.id'));
        $this->assertStringContainsString('ma*', $res->json('data.emailHint'));
        $this->assertStringNotContainsString('mahasiswa01@', $res->json('data.emailHint'));
    }

    #[DataProvider('semuaAkun')]
    public function test_semua_role_masuk_dengan_kode_email(string $username): void
    {
        $ch = $this->login($username)->json('data.challenge');
        $this->postJson('/api/v1/auth/verify-email', ['challenge' => $ch, 'code' => $this->kode()])->assertOk()
            ->assertJsonPath('data.user.username', $username)->assertJsonStructure(['data' => ['accessToken']]);
    }

    public function test_password_salah_tidak_mengirim_email(): void
    {
        $this->login('mahasiswa01', 'salah')->assertStatus(401);
        Mail::assertNothingSent();
    }

    public function test_kode_salah_ditolak_dan_tantangan_hangus_setelah_lima_kali(): void
    {
        $ch = $this->login()->json('data.challenge');
        $benar = $this->kode();
        $salah = $benar === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/verify-email', ['challenge' => $ch, 'code' => $salah])->assertStatus(422)->assertJsonPath('error.type', 'invalid_code');
        }
        $this->postJson('/api/v1/auth/verify-email', ['challenge' => $ch, 'code' => $benar])->assertStatus(401)->assertJsonPath('error.type', 'challenge_expired');
        $this->assertSame(5, AuditLog::where('action', 'auth.login_code_failed')->count());
    }

    public function test_kode_sekali_pakai_dan_format_tidak_valid_ditolak(): void
    {
        $ch = $this->login()->json('data.challenge');
        $kode = $this->kode();
        foreach (['', 'abcdef', '12345', '1234567'] as $bad) {
            $this->postJson('/api/v1/auth/verify-email', ['challenge' => $ch, 'code' => $bad])->assertStatus(in_array($bad, ['']) ? 422 : 422);
        }
        $this->postJson('/api/v1/auth/verify-email', ['challenge' => $ch, 'code' => $kode])->assertOk();
        $this->postJson('/api/v1/auth/verify-email', ['challenge' => $ch, 'code' => $kode])->assertStatus(401);   // tantangan sudah dipakai
    }

    public function test_kode_akun_lain_atau_tantangan_asing_tidak_berlaku(): void
    {
        $chA = $this->login('mahasiswa01')->json('data.challenge');
        $kodeA = $this->kode();
        $chB = $this->login('dosen01')->json('data.challenge');
        $this->postJson('/api/v1/auth/verify-email', ['challenge' => $chB, 'code' => $kodeA])->assertStatus(422);   // kode A bukan untuk tantangan B
        $this->postJson('/api/v1/auth/verify-email', ['challenge' => 'ngawur', 'code' => $kodeA])->assertStatus(401);
        $this->postJson('/api/v1/auth/verify-email', ['challenge' => $chA, 'code' => $kodeA])->assertOk()->assertJsonPath('data.user.username', 'mahasiswa01');
    }

    public function test_kirim_ulang_membuat_kode_baru_dan_mematikan_yang_lama_dengan_batas(): void
    {
        $ch = $this->login()->json('data.challenge');
        $lama = $this->kode();
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/v1/auth/resend-code', ['challenge' => $ch])->assertOk();
        }
        $this->postJson('/api/v1/auth/resend-code', ['challenge' => $ch])->assertStatus(429)->assertJsonPath('error.type', 'resend_limited');
        $baru = $this->kode();
        if ($lama !== $baru) {
            $this->postJson('/api/v1/auth/verify-email', ['challenge' => $ch, 'code' => $lama])->assertStatus(422);
        }
        $this->postJson('/api/v1/auth/verify-email', ['challenge' => $ch, 'code' => $baru])->assertOk();
        $this->postJson('/api/v1/auth/resend-code', ['challenge' => 'ngawur'])->assertStatus(401);
    }

    public function test_jeda_kirim_ulang_dihormati(): void
    {
        config(['login_verification.resend_seconds' => 60]);
        $ch = $this->login()->json('data.challenge');
        $this->postJson('/api/v1/auth/resend-code', ['challenge' => $ch])->assertStatus(429);
    }

    public function test_batas_percobaan_per_akun_bertahan_walau_login_ulang(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $ch = $this->login()->json('data.challenge');
            $this->postJson('/api/v1/auth/verify-email', ['challenge' => $ch, 'code' => '000000']);
        }
        $ch = $this->login()->json('data.challenge');
        $this->postJson('/api/v1/auth/verify-email', ['challenge' => $ch, 'code' => '000000'])->assertStatus(429)->assertJsonPath('error.type', 'too_many_attempts');
    }

    public function test_akun_tanpa_email_tidak_bisa_masuk_dan_tidak_ada_sesi(): void
    {
        User::where('username', 'mahasiswa01')->update(['email' => null]);
        $this->login()->assertStatus(403)->assertJsonPath('error.type', 'no_email');
        $this->assertSame(0, RefreshToken::count());
    }

    public function test_gagal_kirim_email_menggagalkan_login_tanpa_sesi(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP mati'));
        $this->login()->assertStatus(503)->assertJsonPath('error.type', 'mail_failed');
        $this->assertSame(0, RefreshToken::count());
    }

    public function test_akun_dinonaktifkan_saat_tantangan_berjalan_ditolak(): void
    {
        $ch = $this->login()->json('data.challenge');
        $kode = $this->kode();
        User::where('username', 'mahasiswa01')->update(['status' => 'nonaktif']);
        $this->postJson('/api/v1/auth/verify-email', ['challenge' => $ch, 'code' => $kode])->assertStatus(401);
    }

    public function test_fitur_dimatikan_login_langsung(): void
    {
        config(['login_verification.enabled' => false]);
        $this->login()->assertOk()->assertJsonStructure(['data' => ['accessToken']]);
        Mail::assertNothingSent();
    }

    public function test_perintah_kode_dev_hanya_di_lingkungan_lokal(): void
    {
        $this->artisan('login:code', ['username' => 'mahasiswa01'])->assertExitCode(1);
    }
}
