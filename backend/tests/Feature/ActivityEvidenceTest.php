<?php

namespace Tests\Feature;

use App\Models\ActivityEvidence;
use App\Models\AuditLog;
use App\Models\StudentActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Banyak berkas bukti per pengajuan SKKM, maksimal 3, minimal satu untuk disetujui (v1.75.1). */
#[Group('stride')]
class ActivityEvidenceTest extends TestCase
{
    use RefreshDatabase;

    private User $mhs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function aktivitas(string $status = 'diajukan'): StudentActivity
    {
        return StudentActivity::create(['student_id' => $this->mhs->id, 'category' => 'organisasi', 'title' => 'Pengurus Himpunan', 'level' => 'kampus', 'role_name' => 'Sekretaris', 'activity_date' => '2026-01-10', 'status' => $status, 'points' => 0]);
    }

    private function unggah(string $id, ?UploadedFile $f = null)
    {
        return $this->post("/api/v1/activities/$id/evidences", ['file' => $f ?? UploadedFile::fake()->create('Sertifikat (1).pdf', 100, 'application/pdf')], ['Accept' => 'application/json']);
    }

    public function test_unggah_sampai_tiga_berkas_dan_nama_di_disk_dibuat_server(): void
    {
        $a = $this->aktivitas();
        $this->masuk($this->mhs);

        $res = $this->unggah($a->id)->assertCreated()->assertJsonPath('data.file.name', 'Sertifikat (1).pdf')->assertJsonPath('data.file.mime', 'application/pdf');
        $this->assertArrayNotHasKey('path', $res->json('data.file'));
        $path = ActivityEvidence::firstOrFail()->file_path;
        $this->assertStringStartsWith("evidence/activity/{$this->mhs->id}/", $path);
        $this->assertStringNotContainsString('Sertifikat', $path);
        Storage::disk('local')->assertExists($path);

        $this->unggah($a->id, UploadedFile::fake()->image('foto.jpg', 200, 200))->assertCreated();
        $this->unggah($a->id, UploadedFile::fake()->image('surat.png', 200, 200))->assertCreated()->assertJsonCount(3, 'data.files');
        $this->unggah($a->id)->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['file']]]);
        $this->assertSame(3, ActivityEvidence::count());

        $this->getJson('/api/v1/activities/mine')->assertOk()->assertJsonCount(3, 'data.items.0.files')->assertJsonPath('data.items.0.files.1.name', 'foto.jpg');
        $log = AuditLog::where('action', 'activity.file_upload')->firstOrFail();
        $this->assertStringNotContainsString('evidence/', json_encode($log->new_values));
    }

    public function test_jenis_berbahaya_dan_berkas_terlalu_besar_ditolak(): void
    {
        $a = $this->aktivitas();
        $this->masuk($this->mhs);
        $this->unggah($a->id, UploadedFile::fake()->create('shell.php', 10, 'application/x-php'))->assertStatus(422);
        $this->unggah($a->id, UploadedFile::fake()->create('palsu.pdf', 10, 'text/x-php'))->assertStatus(422);
        $this->unggah($a->id, UploadedFile::fake()->create('besar.pdf', 5121, 'application/pdf'))->assertStatus(422);
        $this->assertSame(0, ActivityEvidence::count());
    }

    public function test_hapus_satu_berkas_membersihkan_disk_dan_memberi_ruang_baru(): void
    {
        $a = $this->aktivitas();
        $this->masuk($this->mhs);
        foreach (range(1, 3) as $i) {
            $this->unggah($a->id)->assertCreated();
        }
        $e = ActivityEvidence::orderBy('id')->first();

        $this->deleteJson("/api/v1/activities/{$a->id}/evidences/{$e->id}")->assertOk()->assertJsonCount(2, 'data.files');
        Storage::disk('local')->assertMissing($e->file_path);
        $this->deleteJson("/api/v1/activities/{$a->id}/evidences/{$e->id}")->assertNotFound();
        $this->unggah($a->id)->assertCreated()->assertJsonCount(3, 'data.files');
        $this->assertSame(1, AuditLog::where('action', 'activity.file_delete')->count());
    }

    public function test_menghapus_pengajuan_menghapus_semua_berkasnya(): void
    {
        $a = $this->aktivitas();
        $this->masuk($this->mhs);
        $this->unggah($a->id)->assertCreated();
        $this->unggah($a->id)->assertCreated();
        $paths = ActivityEvidence::pluck('file_path')->all();

        $this->deleteJson("/api/v1/activities/{$a->id}")->assertOk();
        $this->assertSame(0, ActivityEvidence::count());
        foreach ($paths as $p) {
            Storage::disk('local')->assertMissing($p);
        }
    }

    public function test_yang_disetujui_terkunci_dan_yang_ditolak_boleh_diubah(): void
    {
        $setuju = $this->aktivitas('disetujui');
        $tolak = $this->aktivitas('ditolak');
        $e = ActivityEvidence::create(['activity_id' => $setuju->id, 'file_path' => 'evidence/activity/x/a.pdf', 'file_name' => 'a.pdf', 'file_mime' => 'application/pdf', 'file_size' => 1]);
        $this->masuk($this->mhs);
        $this->unggah($setuju->id)->assertStatus(409);
        $this->deleteJson("/api/v1/activities/{$setuju->id}/evidences/{$e->id}")->assertStatus(409);
        $this->unggah($tolak->id)->assertCreated();
    }

    public function test_hanya_pemilik_mengubah_berkas(): void
    {
        $a = $this->aktivitas();
        $lain = User::factory()->create(['role' => 'mahasiswa', 'username' => 'mhs_z', 'study_program_id' => $this->mhs->study_program_id]);
        $this->masuk($lain);
        $this->unggah($a->id)->assertNotFound();
        foreach (['dosen01', 'stafpka', 'stafakademik', 'stafprodi'] as $u) {
            $this->masuk($u);
            $this->unggah($a->id)->assertForbidden();
        }
    }

    public function test_tanpa_bukti_tidak_bisa_disetujui_atau_dikonfirmasi_dosen(): void
    {
        $this->masuk($this->mhs);
        $id = $this->postJson('/api/v1/activities', ['category' => 'lomba', 'title' => 'Lomba Desain Poster', 'level' => 'kampus', 'role_name' => 'Peserta', 'activity_date' => '2026-01-10', 'lecturer_id' => User::where('username', 'dosen01')->value('id')])->assertCreated()->json('data.id');

        $this->masuk('dosen01');
        $this->postJson("/api/v1/activities/$id/confirm", ['decision' => 'setuju'])->assertStatus(409)->assertJsonPath('error.type', 'evidence_required');
        $this->masuk('stafpka');
        $this->postJson("/api/v1/activities/$id/decision", ['decision' => 'setuju'])->assertStatus(409)->assertJsonPath('error.type', 'evidence_required');

        $this->masuk($this->mhs);
        $this->unggah($id)->assertCreated();
        $this->masuk('dosen01');
        $this->postJson("/api/v1/activities/$id/confirm", ['decision' => 'setuju'])->assertOk();
        $this->masuk('stafpka');
        $this->postJson("/api/v1/activities/$id/decision", ['decision' => 'setuju'])->assertOk()->assertJsonPath('data.points', 8);
    }

    public function test_penolakan_tidak_butuh_bukti(): void
    {
        $a = $this->aktivitas();
        $this->masuk('stafpka');
        $this->postJson("/api/v1/activities/{$a->id}/decision", ['decision' => 'tolak', 'note' => 'Bukti tidak ada'])->assertOk()->assertJsonPath('data.status', 'ditolak');
    }

    public function test_pembaca_berkas_pemilik_staf_dan_dosen_terkait_saja(): void
    {
        $a = $this->aktivitas();
        $a->update(['lecturer_id' => User::where('username', 'dosen01')->value('id'), 'lecturer_status' => 'menunggu']);
        $this->masuk($this->mhs);
        $this->unggah($a->id)->assertCreated();
        $e = ActivityEvidence::firstOrFail();
        $url = "/api/v1/activities/{$a->id}/evidences/{$e->id}/file";

        foreach (['mahasiswa01', 'dosen01', 'stafpka', 'stafprodi', 'stafakademik'] as $u) {
            $this->masuk($u);
            $res = $this->get($url)->assertOk();
            $this->assertStringContainsString('attachment', (string) $res->headers->get('Content-Disposition'));
            $res->assertHeader('X-Content-Type-Options', 'nosniff');
        }
        $this->masuk(User::factory()->create(['role' => 'mahasiswa', 'username' => 'mhs_y', 'study_program_id' => $this->mhs->study_program_id]));
        $this->get($url)->assertNotFound();
        $this->masuk('stafkeuangan');
        $this->get($url)->assertForbidden();

        $this->masuk('mahasiswa01');
        $this->get("/api/v1/activities/{$a->id}/evidences/tidak-ada/file")->assertNotFound();
        Storage::disk('local')->delete($e->file_path);
        $this->get($url)->assertNotFound();
    }

    public function test_nama_tabel_model_sama_dengan_hasil_migrasi(): void
    {
        $this->assertSame('activity_evidences', (new ActivityEvidence)->getTable());
        $this->assertTrue(Schema::hasTable((new ActivityEvidence)->getTable()));
    }
}
