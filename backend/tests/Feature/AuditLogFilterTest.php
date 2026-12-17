<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Filter tambahan GET /audit-logs untuk halaman Audit log Admin (v1.35.0) dan daftar kelas Dosen. */
class AuditLogFilterTest extends TestCase
{
    use RefreshDatabase;

    private function masuk(string $username): void
    {
        $this->seed();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', $username)->firstOrFail());
    }

    private function catat(string $action, string $actor, ?string $objectType, string $waktuUtc): void
    {
        $log = new AuditLog([
            'actor_username' => $actor,
            'action' => $action,
            'object_type' => $objectType,
            'ip_address' => '127.0.0.1',
        ]);
        $log->created_at = $waktuUtc;
        $log->save();
    }

    private function aksi(string $query): array
    {
        return collect($this->getJson('/api/v1/audit-logs?perPage=100&'.$query)->assertOk()->json('data'))
            ->pluck('action')->all();
    }

    public function test_filter_jenis_objek(): void
    {
        $this->masuk('admin');
        $this->catat('uji.satu', 'budi', 'uji_objek_a', '2026-12-10 03:00:00');
        $this->catat('uji.dua', 'budi', 'uji_objek_b', '2026-12-10 03:00:00');

        $this->assertSame(['uji.satu'], $this->aksi('objectType=uji_objek_a'));
    }

    public function test_filter_pelaku_sebagian_dan_tidak_peka_huruf(): void
    {
        $this->masuk('admin');
        $this->catat('uji.satu', 'Sitiaminah', null, '2026-12-10 03:00:00');
        $this->catat('uji.dua', 'rudi', null, '2026-12-10 03:00:00');

        $this->assertSame(['uji.satu'], $this->aksi('actor=tiAMi'));
    }

    public function test_pelaku_dengan_karakter_wildcard_tidak_cocok_semua(): void
    {
        $this->masuk('admin');
        $this->catat('uji.satu', 'rudi', null, '2026-12-10 03:00:00');

        $this->assertSame([], $this->aksi('actor=%25'));
    }

    public function test_filter_tanggal_dibaca_sebagai_hari_wib(): void
    {
        $this->masuk('admin');
        // 2026-12-10 17:30 UTC = 11 Des 00:30 WIB (di luar 10 Des); 2026-12-10 16:30 UTC = 10 Des 23:30 WIB.
        $this->catat('uji.sudah_11_wib', 'budi', null, '2026-12-10 17:30:00');
        $this->catat('uji.masih_10_wib', 'budi', null, '2026-12-10 16:30:00');

        $this->assertSame(['uji.masih_10_wib'], $this->aksi('actor=budi&from=2026-12-10&to=2026-12-10'));
        $this->assertSame(['uji.sudah_11_wib'], $this->aksi('actor=budi&from=2026-12-11&to=2026-12-11'));
    }

    public function test_tanggal_tidak_valid_atau_terbalik_ditolak(): void
    {
        $this->masuk('admin');

        $this->getJson('/api/v1/audit-logs?from=10-12-2026')->assertStatus(422);
        $this->getJson('/api/v1/audit-logs?from=2026-12-11&to=2026-12-10')->assertStatus(422);
    }

    public function test_filter_baru_tetap_hanya_untuk_admin(): void
    {
        $this->masuk('stafakademik');

        $this->getJson('/api/v1/audit-logs?actor=budi&from=2026-12-10')->assertStatus(403);
    }

    public function test_dosen_melihat_kelas_yang_diampunya_lewat_filter_dosen(): void
    {
        $this->masuk('dosen01');
        $dosen = User::where('username', 'dosen01')->firstOrFail();

        $res = $this->getJson('/api/v1/class-offerings?perPage=100&lecturerId='.$dosen->id)->assertOk();

        $this->assertNotEmpty($res->json('data'));
        foreach ($res->json('data') as $kelas) {
            $this->assertSame($dosen->id, $kelas['lecturerId']);
        }
    }
}
