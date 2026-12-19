<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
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

    public function test_mahasiswa_mengunggah_bukti_kegiatan_dan_nama_di_disk_dibuat_server(): void
    {
        $k = $this->kegiatan();
        $this->masuk($this->mhs);

        $res = $this->unggah('support-activities', $k->id, $this->pdf())->assertOk()
            ->assertJsonPath('data.file.name', 'Sertifikat Juara (1).pdf')->assertJsonPath('data.file.mime', 'application/pdf');
        $this->assertArrayNotHasKey('path', $res->json('data.file'));

        $path = $k->refresh()->file_path;
        $this->assertStringStartsWith("evidence/support/{$this->mhs->id}/", $path);
        $this->assertStringNotContainsString('Sertifikat', $path);
        Storage::disk('local')->assertExists($path);
        $log = AuditLog::where('action', 'support.file_upload')->firstOrFail();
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
        $k = $this->kegiatan();
        $this->masuk($this->mhs);
        $this->unggah('support-activities', $k->id, UploadedFile::fake()->create('shell.php', 10, 'application/x-php'))->assertStatus(422);
        $this->unggah('support-activities', $k->id, UploadedFile::fake()->create('palsu.pdf', 10, 'text/x-php'))->assertStatus(422);
        $this->unggah('support-activities', $k->id, $this->pdf('besar.pdf', 5121))->assertStatus(422);
        $this->assertNull($k->refresh()->file_path);
    }

    public function test_mengganti_dan_menghapus_bukti_membersihkan_disk(): void
    {
        $k = $this->kegiatan();
        $this->masuk($this->mhs);
        $this->unggah('support-activities', $k->id, $this->pdf('lama.pdf'))->assertOk();
        $lama = $k->refresh()->file_path;

        $this->unggah('support-activities', $k->id, $this->pdf('baru.pdf'))->assertOk();
        $baru = $k->refresh()->file_path;
        $this->assertNotSame($lama, $baru);
        Storage::disk('local')->assertMissing($lama);
        Storage::disk('local')->assertExists($baru);

        $this->deleteJson("/api/v1/support-activities/{$k->id}/file")->assertOk()->assertJsonPath('data.file', null);
        Storage::disk('local')->assertMissing($baru);
        $this->deleteJson("/api/v1/support-activities/{$k->id}/file")->assertNotFound();
        $this->assertSame(1, AuditLog::where('action', 'support.file_delete')->count());
    }

    public function test_membatalkan_kegiatan_menghapus_berkasnya(): void
    {
        $k = $this->kegiatan();
        $this->masuk($this->mhs);
        $this->unggah('support-activities', $k->id, $this->pdf())->assertOk();
        $pk = $k->refresh()->file_path;

        $this->postJson("/api/v1/support-activities/{$k->id}/cancel")->assertOk();
        Storage::disk('local')->assertMissing($pk);
    }

    public function test_data_yang_sudah_diputuskan_terkunci_untuk_berkas(): void
    {
        $k = $this->kegiatan('disetujui');
        $this->masuk($this->mhs);
        $this->unggah('support-activities', $k->id, $this->pdf())->assertStatus(409);
    }

    public function test_hanya_pemilik_yang_mengubah_berkas(): void
    {
        $k = $this->kegiatan();
        $this->masuk($this->orangLain(Role::Mahasiswa, 'mahasiswa99'));
        $this->unggah('support-activities', $k->id, $this->pdf())->assertNotFound();
        $this->masuk($this->dosen);
        $this->unggah('support-activities', $k->id, $this->pdf())->assertForbidden();
        $this->masuk('stafprodi');
        $this->unggah('support-activities', $k->id, $this->pdf())->assertForbidden();
    }

    public function test_pembaca_kegiatan_termasuk_dosen_pembimbing_saja(): void
    {
        $k = $this->kegiatan();
        $this->masuk($this->mhs);
        $this->unggah('support-activities', $k->id, $this->pdf('laporan.pdf'))->assertOk();

        foreach (['dosen01', 'stafprodi', 'stafakademik'] as $akun) {
            $this->masuk($akun);
            $res = $this->get("/api/v1/support-activities/{$k->id}/file")->assertOk();
            $this->assertStringContainsString('attachment', (string) $res->headers->get('Content-Disposition'));
            $res->assertHeader('X-Content-Type-Options', 'nosniff');
        }

        $this->masuk($this->orangLain(Role::Dosen, 'dosen99'));
        $this->get("/api/v1/support-activities/{$k->id}/file")->assertNotFound();
        $this->masuk('stafkeuangan');
        $this->get("/api/v1/support-activities/{$k->id}/file")->assertForbidden();
    }

    public function test_unduh_tanpa_berkas_atau_berkas_hilang_di_disk_dijawab_404(): void
    {
        $k = $this->kegiatan();
        $this->masuk($this->mhs);
        $this->get("/api/v1/support-activities/{$k->id}/file")->assertNotFound();

        $this->unggah('support-activities', $k->id, $this->pdf())->assertOk();
        Storage::disk('local')->delete($k->refresh()->file_path);
        $this->get("/api/v1/support-activities/{$k->id}/file")->assertNotFound();
    }
}
