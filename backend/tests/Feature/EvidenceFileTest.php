<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\StudentActivity;
use App\Models\SupportActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EvidenceFileTest extends TestCase
{
    use RefreshDatabase;

    private User $mhs;

    private User $dosen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function orangLain(Role $role, string $username): User
    {
        return User::create(['study_program_id' => $this->mhs->study_program_id, 'name' => $username, 'email' => "$username@contoh.ac.id", 'password' => 'password', 'role' => $role, 'status' => 'aktif', 'username' => $username]);
    }

    private function aktivitas(string $status = 'diajukan'): StudentActivity
    {
        return StudentActivity::create(['student_id' => $this->mhs->id, 'category' => 'lomba', 'title' => 'Juara Hackathon', 'level' => 'nasional', 'role_name' => 'Peserta', 'activity_date' => '2026-01-10', 'status' => $status, 'points' => 0]);
    }

    private function kegiatan(string $status = 'diajukan'): SupportActivity
    {
        return SupportActivity::create(['student_id' => $this->mhs->id, 'supervisor_id' => $this->dosen->id, 'type' => 'kkn', 'title' => 'KKN Desa A', 'institution' => 'Desa A', 'start_date' => '2026-01-01', 'end_date' => '2026-02-01', 'status' => $status]);
    }

    private function unggah(string $jalur, string $id, UploadedFile $f)
    {
        return $this->post("/api/v1/$jalur/$id/file", ['file' => $f], ['Accept' => 'application/json']);
    }

    private function pdf(string $nama = 'Sertifikat Juara (1).pdf', int $kb = 100): UploadedFile
    {
        return UploadedFile::fake()->create($nama, $kb, 'application/pdf');
    }

    public function test_mahasiswa_mengunggah_bukti_dan_nama_di_disk_dibuat_server(): void
    {
        $a = $this->aktivitas();
        $this->masuk($this->mhs);

        $res = $this->unggah('activities', $a->id, $this->pdf())->assertOk()
            ->assertJsonPath('data.file.name', 'Sertifikat Juara (1).pdf')->assertJsonPath('data.file.mime', 'application/pdf');
        $this->assertArrayNotHasKey('path', $res->json('data.file'));

        $path = $a->refresh()->file_path;
        $this->assertStringStartsWith("evidence/activity/{$this->mhs->id}/", $path);
        $this->assertStringNotContainsString('Sertifikat', $path);
        Storage::disk('local')->assertExists($path);

        $this->getJson('/api/v1/activities/mine')->assertOk()->assertJsonPath('data.items.0.file.name', 'Sertifikat Juara (1).pdf');
        $log = AuditLog::where('action', 'activity.file_upload')->firstOrFail();
        $this->assertStringNotContainsString('evidence/', json_encode($log->new_values));
    }

    public function test_bukti_kegiatan_pendukung_bisa_diunggah_saat_diajukan(): void
    {
        $k = $this->kegiatan();
        $this->masuk($this->mhs);
        $this->unggah('support-activities', $k->id, UploadedFile::fake()->image('surat.jpg', 200, 200))->assertOk()->assertJsonPath('data.file.mime', 'image/jpeg');
        $this->getJson('/api/v1/support-activities/mine')->assertOk()->assertJsonPath('data.0.file.name', 'surat.jpg');
        $this->assertSame(1, AuditLog::where('action', 'support.file_upload')->count());
    }

    public function test_jenis_berbahaya_dan_berkas_terlalu_besar_ditolak(): void
    {
        $a = $this->aktivitas();
        $this->masuk($this->mhs);
        $this->unggah('activities', $a->id, UploadedFile::fake()->create('shell.php', 10, 'application/x-php'))->assertStatus(422);
        $this->unggah('activities', $a->id, UploadedFile::fake()->create('palsu.pdf', 10, 'text/x-php'))->assertStatus(422);
        $this->unggah('activities', $a->id, $this->pdf('besar.pdf', 5121))->assertStatus(422);
        $this->assertNull($a->refresh()->file_path);
    }

    public function test_mengganti_dan_menghapus_bukti_membersihkan_disk(): void
    {
        $a = $this->aktivitas();
        $this->masuk($this->mhs);
        $this->unggah('activities', $a->id, $this->pdf('lama.pdf'))->assertOk();
        $lama = $a->refresh()->file_path;

        $this->unggah('activities', $a->id, $this->pdf('baru.pdf'))->assertOk();
        $baru = $a->refresh()->file_path;
        $this->assertNotSame($lama, $baru);
        Storage::disk('local')->assertMissing($lama);
        Storage::disk('local')->assertExists($baru);

        $this->deleteJson("/api/v1/activities/{$a->id}/file")->assertOk()->assertJsonPath('data.file', null);
        Storage::disk('local')->assertMissing($baru);
        $this->deleteJson("/api/v1/activities/{$a->id}/file")->assertNotFound();
        $this->assertSame(1, AuditLog::where('action', 'activity.file_delete')->count());
    }

    public function test_menghapus_aktivitas_atau_membatalkan_kegiatan_menghapus_berkasnya(): void
    {
        $a = $this->aktivitas();
        $k = $this->kegiatan();
        $this->masuk($this->mhs);
        $this->unggah('activities', $a->id, $this->pdf())->assertOk();
        $this->unggah('support-activities', $k->id, $this->pdf())->assertOk();
        $pa = $a->refresh()->file_path;
        $pk = $k->refresh()->file_path;

        $this->deleteJson("/api/v1/activities/{$a->id}")->assertOk();
        $this->postJson("/api/v1/support-activities/{$k->id}/cancel")->assertOk();
        Storage::disk('local')->assertMissing($pa);
        Storage::disk('local')->assertMissing($pk);
    }

    public function test_data_yang_sudah_diputuskan_terkunci_untuk_berkas(): void
    {
        $a = $this->aktivitas('disetujui');
        $k = $this->kegiatan('disetujui');
        $this->masuk($this->mhs);
        $this->unggah('activities', $a->id, $this->pdf())->assertStatus(409);
        $this->unggah('support-activities', $k->id, $this->pdf())->assertStatus(409);

        $ditolak = $this->aktivitas('ditolak');
        $this->unggah('activities', $ditolak->id, $this->pdf())->assertOk();
    }

    public function test_hanya_pemilik_yang_mengubah_berkas(): void
    {
        $a = $this->aktivitas();
        $this->masuk($this->orangLain(Role::Mahasiswa, 'mahasiswa99'));
        $this->unggah('activities', $a->id, $this->pdf())->assertNotFound();
        $this->masuk($this->dosen);
        $this->unggah('activities', $a->id, $this->pdf())->assertForbidden();
        $this->masuk('stafprodi');
        $this->unggah('activities', $a->id, $this->pdf())->assertForbidden();
    }

    public function test_pembaca_aktivitas_adalah_pemilik_dan_staf_saja(): void
    {
        $a = $this->aktivitas();
        $this->masuk($this->mhs);
        $this->unggah('activities', $a->id, $this->pdf('bukti.pdf'))->assertOk();

        foreach (['mahasiswa01', 'stafprodi', 'stafakademik'] as $akun) {
            $this->masuk($akun);
            $res = $this->get("/api/v1/activities/{$a->id}/file")->assertOk();
            $this->assertStringContainsString('attachment', (string) $res->headers->get('Content-Disposition'));
            $res->assertHeader('X-Content-Type-Options', 'nosniff');
        }

        $this->masuk($this->orangLain(Role::Mahasiswa, 'mahasiswa99'));
        $this->get("/api/v1/activities/{$a->id}/file")->assertNotFound();
        $this->masuk($this->dosen);
        $this->get("/api/v1/activities/{$a->id}/file")->assertNotFound();
        $this->masuk('stafkeuangan');
        $this->get("/api/v1/activities/{$a->id}/file")->assertForbidden();
    }

    public function test_pembaca_kegiatan_termasuk_dosen_pembimbing_saja(): void
    {
        $k = $this->kegiatan();
        $this->masuk($this->mhs);
        $this->unggah('support-activities', $k->id, $this->pdf('laporan.pdf'))->assertOk();

        foreach (['dosen01', 'stafprodi', 'stafakademik'] as $akun) {
            $this->masuk($akun);
            $this->get("/api/v1/support-activities/{$k->id}/file")->assertOk();
        }

        $this->masuk($this->orangLain(Role::Dosen, 'dosen99'));
        $this->get("/api/v1/support-activities/{$k->id}/file")->assertNotFound();
    }

    public function test_unduh_tanpa_berkas_atau_berkas_hilang_di_disk_dijawab_404(): void
    {
        $a = $this->aktivitas();
        $this->masuk($this->mhs);
        $this->get("/api/v1/activities/{$a->id}/file")->assertNotFound();

        $this->unggah('activities', $a->id, $this->pdf())->assertOk();
        Storage::disk('local')->delete($a->refresh()->file_path);
        $this->get("/api/v1/activities/{$a->id}/file")->assertNotFound();
    }
}
