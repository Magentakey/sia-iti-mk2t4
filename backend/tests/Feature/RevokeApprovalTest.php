<?php

namespace Tests\Feature;

use App\Models\ActivityEvidence;
use App\Models\AuditLog;
use App\Models\StudentActivity;
use App\Models\SupportActivity;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RevokeApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $mhs;

    private User $dosen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function aktivitasDisetujui(): StudentActivity
    {
        $a = StudentActivity::create(['student_id' => $this->mhs->id, 'category' => 'organisasi', 'title' => 'Pengurus Himpunan', 'level' => 'nasional', 'role_name' => 'Sekretaris', 'activity_date' => '2026-01-10', 'status' => 'diajukan', 'points' => 0]);
        ActivityEvidence::create(['activity_id' => $a->id, 'file_path' => "evidence/activity/x/{$a->id}.pdf", 'file_name' => 'bukti.pdf', 'file_mime' => 'application/pdf', 'file_size' => 10]);
        $this->masuk('stafpka');
        $this->postJson("/api/v1/activities/{$a->id}/decision", ['decision' => 'setuju'])->assertOk()->assertJsonPath('data.status', 'disetujui');

        return $a->refresh();
    }

    private function kegiatan(string $status): SupportActivity
    {
        return SupportActivity::create(['student_id' => $this->mhs->id, 'supervisor_id' => $status === 'diajukan' ? null : $this->dosen->id, 'type' => 'kkn', 'title' => 'KKN Desa A', 'institution' => 'Desa A', 'start_date' => '2026-01-01', 'end_date' => '2026-02-01', 'status' => $status]);
    }

    public function test_aktivitas_dikembalikan_ke_diajukan_poin_direset_dan_tercatat(): void
    {
        $a = $this->aktivitasDisetujui();
        $this->assertGreaterThan(0, $a->points);
        $poinLama = $a->points;

        $this->masuk('stafpka');
        $this->postJson("/api/v1/activities/{$a->id}/revoke", ['action' => 'kembalikan', 'note' => 'Salah tingkat, seharusnya provinsi'])->assertOk()
            ->assertJsonPath('data.status', 'diajukan')->assertJsonPath('data.points', 0)->assertJsonPath('data.note', null);

        $this->assertSame(0, StudentActivity::whereKey($a->id)->value('points'));
        $log = AuditLog::where('action', 'activity.revoke')->firstOrFail();
        $this->assertSame($poinLama, $log->old_values['points']);
        $this->assertSame('Salah tingkat, seharusnya provinsi', $log->reason);
        $this->assertSame(1, UserNotification::where('user_id', $this->mhs->id)->where('kind', 'aktivitas')->where('title', 'Persetujuan aktivitas dibatalkan')->count());

        $this->masuk($this->mhs);
        $this->getJson('/api/v1/activities/mine')->assertOk()->assertJsonPath('data.totalPoints', 0);
        $this->putJson("/api/v1/activities/{$a->id}", ['category' => 'organisasi', 'title' => 'Pengurus Himpunan', 'level' => 'regional', 'role_name' => 'Sekretaris', 'activity_date' => '2026-01-10'])->assertOk();
    }

    public function test_aktivitas_bisa_ditolak_dengan_alasan_tersimpan(): void
    {
        $a = $this->aktivitasDisetujui();
        $this->postJson("/api/v1/activities/{$a->id}/revoke", ['action' => 'tolak', 'note' => 'Sertifikat tidak sah'])->assertOk()
            ->assertJsonPath('data.status', 'ditolak')->assertJsonPath('data.points', 0)->assertJsonPath('data.note', 'Sertifikat tidak sah');
    }

    public function test_alasan_wajib_dan_aksi_harus_valid(): void
    {
        $a = $this->aktivitasDisetujui();
        $this->postJson("/api/v1/activities/{$a->id}/revoke", ['action' => 'tolak'])->assertStatus(422);
        $this->postJson("/api/v1/activities/{$a->id}/revoke", ['action' => 'tolak', 'note' => '  '])->assertStatus(422);
        $this->postJson("/api/v1/activities/{$a->id}/revoke", ['action' => 'hapus', 'note' => 'Salah'])->assertStatus(422);
        $this->assertSame('disetujui', $a->refresh()->status);
    }

    public function test_hanya_aktivitas_disetujui_yang_bisa_dibatalkan(): void
    {
        $a = $this->aktivitasDisetujui();
        $this->postJson("/api/v1/activities/{$a->id}/revoke", ['action' => 'kembalikan', 'note' => 'Salah input'])->assertOk();
        $this->postJson("/api/v1/activities/{$a->id}/revoke", ['action' => 'kembalikan', 'note' => 'Salah input'])->assertStatus(409);
    }

    public function test_peran_lain_tidak_boleh_membatalkan(): void
    {
        $a = $this->aktivitasDisetujui();
        $k = $this->kegiatan('disetujui');
        foreach (['stafakademik', 'stafprodi'] as $staf) {
            $this->masuk($staf);
            $this->postJson("/api/v1/activities/{$a->id}/revoke", ['action' => 'tolak', 'note' => 'Coba'])->assertForbidden();   // sejak v1.75.0 hanya Staf PKA
        }
        foreach ([$this->mhs, $this->dosen, User::where('username', 'stafkeuangan')->firstOrFail()] as $user) {
            $this->masuk($user);
            $this->postJson("/api/v1/activities/{$a->id}/revoke", ['action' => 'tolak', 'note' => 'Coba'])->assertForbidden();
            $this->postJson("/api/v1/support-activities/{$k->id}/revoke", ['action' => 'tolak', 'note' => 'Coba'])->assertForbidden();
        }
        $this->assertSame('disetujui', $a->refresh()->status);
    }

    public function test_kegiatan_dikembalikan_menghapus_pembimbing_dan_dinotifikasi(): void
    {
        $k = $this->kegiatan('disetujui');
        $this->masuk('stafprodi');
        $this->postJson("/api/v1/support-activities/{$k->id}/revoke", ['action' => 'kembalikan', 'note' => 'Pembimbing salah tunjuk'])->assertOk()->assertJsonPath('data.status', 'diajukan');

        $this->assertNull($k->refresh()->supervisor_id);
        $this->assertSame('Pembimbing salah tunjuk', AuditLog::where('action', 'support.revoke')->firstOrFail()->reason);
        $this->assertSame(1, UserNotification::where('user_id', $this->mhs->id)->where('kind', 'kegiatan')->where('title', 'like', 'Persetujuan KKN dibatalkan')->count());
    }

    public function test_kegiatan_ditolak_dan_yang_selesai_atau_diajukan_tidak_bisa_dibatalkan(): void
    {
        $k = $this->kegiatan('disetujui');
        $this->masuk('stafakademik');
        $this->postJson("/api/v1/support-activities/{$k->id}/revoke", ['action' => 'tolak', 'note' => 'Dokumen tidak lengkap'])->assertOk()
            ->assertJsonPath('data.status', 'ditolak')->assertJsonPath('data.note', 'Dokumen tidak lengkap');

        foreach (['selesai', 'diajukan', 'ditolak'] as $status) {
            $x = $this->kegiatan($status);
            $this->postJson("/api/v1/support-activities/{$x->id}/revoke", ['action' => 'tolak', 'note' => 'Coba'])->assertStatus(409);
        }
    }
}
