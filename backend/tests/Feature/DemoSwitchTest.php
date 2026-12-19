<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\RefreshToken;
use App\Models\User;
use App\Support\Sessions;
use Database\Seeders\DemoSeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Fitur sementara demo: pindah akun tanpa login ulang (docs/demo-switch.md). Hapus berkas ini bersama fiturnya.
 * Taruhannya besar karena melewati password dan kode login, jadi pengamannya diuji satu per satu (E-01, S-01, R-02).
 */
#[Group('stride')]
class DemoSwitchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->seed(MasterDataSeeder::class);
        $this->seed(DemoSeeder::class);
    }

    private function nyalakan(): void
    {
        config(['demo.switch_enabled' => true]);
    }

    private function masuk(string $username): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', $username)->firstOrFail());
    }

    public function test_bawaan_mati_dan_dijawab_404_untuk_akun_demo(): void
    {
        // Bawaan berkas config dibaca dari teksnya, supaya tes tidak bergantung pada .env mesin yang menjalankannya.
        $this->assertStringContainsString("env('DEMO_ACCOUNT_SWITCH', false)", file_get_contents(config_path('demo.php')));
        config(['demo.switch_enabled' => false]);
        $this->masuk('admin');
        $this->getJson('/api/v1/demo/accounts')->assertStatus(404);
        $this->postJson('/api/v1/demo/switch', ['username' => 'dosen01'])->assertStatus(404);
        $this->assertSame(0, AuditLog::where('action', 'demo.switch')->count());
    }

    public function test_butuh_login(): void
    {
        $this->nyalakan();
        $this->getJson('/api/v1/demo/accounts')->assertStatus(401);
        $this->postJson('/api/v1/demo/switch', ['username' => 'dosen01'])->assertStatus(401);
    }

    public function test_akun_non_demo_tidak_bisa_memakainya_walau_fitur_menyala(): void
    {
        $this->nyalakan();
        $asli = User::factory()->create(['role' => Role::Admin, 'username' => 'admin.asli']);
        $this->masuk($asli->username);
        $this->getJson('/api/v1/demo/accounts')->assertStatus(404);
        $this->postJson('/api/v1/demo/switch', ['username' => 'dosen01'])->assertStatus(404);
    }

    public function test_daftar_akun_demo_tanpa_data_sensitif(): void
    {
        $this->nyalakan();
        $this->masuk('mahasiswa01');
        $res = $this->getJson('/api/v1/demo/accounts')->assertOk();
        $rows = $res->json('data');
        $this->assertCount(26, $rows);
        $this->assertSame(['username', 'name', 'role', 'current'], array_keys($rows[0]));
        $this->assertSame(['mahasiswa01'], array_column(array_filter($rows, fn ($r) => $r['current']), 'username'));
        $this->assertSame('admin', $rows[0]['username']);
    }

    public function test_daftar_menyembunyikan_akun_nonaktif(): void
    {
        $this->nyalakan();
        User::where('username', 'dosen05')->update(['status' => 'nonaktif']);
        $this->masuk('admin');
        $this->assertNotContains('dosen05', array_column($this->getJson('/api/v1/demo/accounts')->json('data'), 'username'));
    }

    public function test_berpindah_akun_membuat_sesi_baru_dan_mencabut_sesi_asal(): void
    {
        $this->nyalakan();
        $asal = User::where('username', 'mahasiswa01')->firstOrFail();
        [$tokenAsal] = Sessions::start($asal, Request::create('/'));

        $this->app['auth']->forgetGuards();
        $res = $this->withToken($tokenAsal)->postJson('/api/v1/demo/switch', ['username' => 'dosen01'])->assertOk();
        $res->assertJsonPath('data.user.username', 'dosen01')->assertJsonPath('data.tokenType', 'Bearer');
        $res->assertCookie(config('session_tokens.cookie_name', 'refresh_token'));
        $tokenBaru = $res->json('data.accessToken');

        // Sesi akun asal tercabut, sesi baru milik akun tujuan.
        $this->assertSame(0, RefreshToken::where('user_id', $asal->id)->whereNull('revoked_at')->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($tokenAsal)->getJson('/api/v1/me')->assertStatus(401);
        $this->app['auth']->forgetGuards();
        $this->withToken($tokenBaru)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.username', 'dosen01');

        $log = AuditLog::where('action', 'demo.switch')->firstOrFail();
        $this->assertSame($asal->id, $log->user_id);
        $this->assertSame('mahasiswa01', $log->actor_username);
    }

    public function test_perpindahan_dicatat_dengan_asal_dan_tujuan(): void
    {
        $this->nyalakan();
        $this->masuk('admin');
        $this->postJson('/api/v1/demo/switch', ['username' => 'mahasiswa04'])->assertOk();
        $log = AuditLog::where('action', 'demo.switch')->firstOrFail();
        $this->assertSame(['from' => 'admin', 'to' => 'mahasiswa04'], $log->new_values);
    }

    public function test_tujuan_di_luar_daftar_demo_ditolak(): void
    {
        $this->nyalakan();
        User::factory()->create(['role' => Role::Admin, 'username' => 'admin.asli']);
        $this->masuk('mahasiswa01');
        $this->postJson('/api/v1/demo/switch', ['username' => 'admin.asli'])->assertStatus(422);
        $this->postJson('/api/v1/demo/switch', ['username' => 'tidak.ada'])->assertStatus(422);
        $this->postJson('/api/v1/demo/switch', [])->assertStatus(422);
        $this->assertSame(0, AuditLog::where('action', 'demo.switch')->count());
    }

    public function test_tujuan_nonaktif_atau_akun_sendiri_ditolak(): void
    {
        $this->nyalakan();
        User::where('username', 'dosen01')->update(['status' => 'nonaktif']);
        $this->masuk('mahasiswa01');
        $this->postJson('/api/v1/demo/switch', ['username' => 'dosen01'])->assertStatus(422);
        $this->postJson('/api/v1/demo/switch', ['username' => 'mahasiswa01'])->assertStatus(422);
    }

    public function test_semua_akun_demo_ada_di_seeder(): void
    {
        $this->assertSame([], array_values(array_diff(config('demo.accounts'), User::pluck('username')->all())), 'daftar config/demo.php harus sama dengan akun seeder');
    }
}
