<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Support\Audit;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private const LOGIN = '/api/v1/auth/login';

    private function tokenAdmin(): string
    {
        return $this->postJson(self::LOGIN, ['username' => 'admin', 'password' => 'password'])->json('data.accessToken');
    }

    // ---- R-01: kejadian penting tercatat ----

    #[Group('stride')]
    public function test_r01_login_gagal_dan_berhasil_tercatat_tanpa_password(): void
    {
        $this->seed();

        $this->postJson(self::LOGIN, ['username' => 'admin', 'password' => 'rahasia-xyz-123'])->assertStatus(401);
        $this->postJson(self::LOGIN, ['username' => 'admin', 'password' => 'password'])->assertOk();

        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login_failed', 'actor_username' => 'admin']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login_success', 'actor_username' => 'admin']);

        $semua = json_encode(AuditLog::all()->toArray());
        $this->assertStringNotContainsString('rahasia-xyz-123', $semua);
    }

    #[Group('stride')]
    public function test_r01_lima_gagal_mencatat_akun_terkunci_sekali(): void
    {
        $this->seed();

        for ($i = 0; $i < 7; $i++) {
            $this->postJson(self::LOGIN, ['username' => 'admin', 'password' => 'salah']);
        }

        $this->assertSame(5, AuditLog::where('action', 'auth.login_failed')->count());
        $this->assertSame(1, AuditLog::where('action', 'auth.account_locked')->count());
    }

    #[Group('stride')]
    public function test_r01_nilai_sensitif_disaring_dari_log(): void
    {
        $log = Audit::record(
            'user.update',
            objectType: 'user',
            objectId: 'x',
            old: ['name' => 'A', 'password' => 'lama'],
            new: ['name' => 'B', 'profile' => ['refresh_token' => 'abc', 'phone' => '08']],
            reason: 'koreksi data',
        );

        $this->assertSame(['name' => 'A'], $log->fresh()->old_values);
        $this->assertSame(['name' => 'B', 'profile' => ['phone' => '08']], $log->fresh()->new_values);
    }

    // ---- R-03: append-only ----

    #[Group('stride')]
    public function test_r03_model_audit_log_tidak_bisa_diubah_atau_dihapus(): void
    {
        $log = Audit::record('test.event');

        try {
            $log->update(['action' => 'diubah']);
            $this->fail('Update seharusnya ditolak.');
        } catch (LogicException) {
            $this->assertSame('test.event', $log->fresh()->action);
        }

        $this->expectException(LogicException::class);
        $log->delete();
    }

    #[Group('stride')]
    public function test_r03_database_menolak_update_dan_delete_langsung(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Trigger append-only hanya untuk PostgreSQL.');
        }

        Audit::record('test.event');

        try {
            DB::table('audit_logs')->update(['action' => 'diubah']);
            $this->fail('UPDATE langsung seharusnya ditolak database.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }
    }

    #[Group('stride')]
    public function test_r03_database_menolak_delete_langsung(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Trigger append-only hanya untuk PostgreSQL.');
        }

        Audit::record('test.event');

        $this->expectException(QueryException::class);
        DB::table('audit_logs')->delete();
    }

    // ---- Endpoint GET /audit-logs: hanya Admin, hanya baca ----

    #[Group('stride')]
    public function test_e01_audit_log_butuh_login(): void
    {
        $this->getJson('/api/v1/audit-logs')->assertStatus(401);
    }

    /** Satu tes per role supaya tiap kasus memakai aplikasi baru (tanpa guard sisa). */
    public static function roleSelainAdmin(): array
    {
        return [
            'staf akademik' => ['stafakademik'],
            'staf prodi' => ['stafprodi'],
            'pimpinan' => ['pimpinan'],
            'dosen' => ['dosen01'],
            'mahasiswa' => ['mahasiswa01'],
        ];
    }

    #[DataProvider('roleSelainAdmin')]
    #[Group('stride')]
    public function test_e01_audit_log_ditolak_untuk_role_selain_admin(string $username): void
    {
        $this->seed();
        $token = $this->postJson(self::LOGIN, ['username' => $username, 'password' => 'password'])->json('data.accessToken');

        $this->withToken($token)->getJson('/api/v1/audit-logs')
            ->assertStatus(403)
            ->assertJsonPath('error.type', 'forbidden');
    }

    #[Group('stride')]
    public function test_e01_audit_log_boleh_dibaca_admin(): void
    {
        $this->seed();

        $this->withToken($this->tokenAdmin())->getJson('/api/v1/audit-logs')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [['id', 'createdAt', 'actorUsername', 'action']],
                'meta' => ['page', 'perPage', 'total', 'totalPages'],
            ]);
    }

    #[Group('stride')]
    public function test_e01_penolakan_akses_tercatat_di_audit_log(): void
    {
        $this->seed();
        $token = $this->postJson(self::LOGIN, ['username' => 'mahasiswa01', 'password' => 'password'])->json('data.accessToken');

        $this->withToken($token)->getJson('/api/v1/audit-logs')->assertStatus(403);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'authz.denied',
            'actor_username' => 'mahasiswa01',
            'reason' => 'audit.read',
        ]);
    }

    #[Group('stride')]
    public function test_r03_tidak_ada_endpoint_ubah_atau_hapus_audit_log(): void
    {
        $this->seed();
        $token = $this->tokenAdmin();

        foreach (['postJson', 'putJson', 'patchJson', 'deleteJson'] as $method) {
            $this->withToken($token)->{$method}('/api/v1/audit-logs')->assertStatus(405);
        }
    }

    public function test_audit_log_paginasi_dan_filter(): void
    {
        $this->seed();
        $token = $this->tokenAdmin();

        $this->withToken($token)->getJson('/api/v1/audit-logs?perPage=101')->assertStatus(422);

        $this->withToken($token)->getJson('/api/v1/audit-logs?action=auth.login_success&perPage=1')
            ->assertOk()
            ->assertJsonPath('meta.perPage', 1)
            ->assertJsonPath('data.0.action', 'auth.login_success');
    }
}
