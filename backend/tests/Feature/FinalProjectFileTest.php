<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\FinalProject;
use App\Models\FinalProjectStaff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FinalProjectFileTest extends TestCase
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

    private function proyek(string $status = 'disetujui'): FinalProject
    {
        $p = FinalProject::create(['student_id' => $this->mhs->id, 'title' => 'Sistem Informasi Akademik Berbasis Web', 'abstract' => str_repeat('Abstrak tugas akhir. ', 3), 'status' => $status]);
        FinalProjectStaff::create(['project_id' => $p->id, 'lecturer_id' => $this->dosen->id, 'role' => 'pembimbing_1']);

        return $p;
    }

    private function unggah(FinalProject $p, ?UploadedFile $f = null)
    {
        return $this->post("/api/v1/final-projects/{$p->id}/file", ['file' => $f ?? UploadedFile::fake()->create('Naskah Bab 1-3.pdf', 200, 'application/pdf')], ['Accept' => 'application/json']);
    }

    public function test_mahasiswa_mengunggah_naskah_dan_terlihat_di_detail(): void
    {
        $p = $this->proyek();
        $this->masuk($this->mhs);
        $res = $this->unggah($p)->assertOk()->assertJsonPath('data.file.name', 'Naskah Bab 1-3.pdf');
        $this->assertArrayNotHasKey('path', $res->json('data.file'));

        $path = $p->refresh()->file_path;
        $this->assertStringStartsWith("evidence/final/{$this->mhs->id}/", $path);
        Storage::disk('local')->assertExists($path);
        $this->getJson('/api/v1/final-project/mine')->assertOk()->assertJsonPath('data.project.file.name', 'Naskah Bab 1-3.pdf');
        $this->assertSame(1, AuditLog::where('action', 'final.file_upload')->count());

        $this->unggah($p, UploadedFile::fake()->create('shell.php', 5, 'application/x-php'))->assertStatus(422);
    }

    public function test_berkas_terkunci_setelah_hasil_sidang_tetapi_terbuka_saat_proses_dan_ditolak(): void
    {
        $p = $this->proyek('diajukan');
        $this->masuk($this->mhs);
        foreach (['diajukan', 'disetujui', 'sidang_terjadwal', 'ditolak'] as $status) {
            $p->update(['status' => $status]);
            $this->unggah($p)->assertOk();
        }
        foreach (['lulus', 'tidak_lulus'] as $status) {
            $p->update(['status' => $status]);
            $this->unggah($p)->assertStatus(409);
            $this->deleteJson("/api/v1/final-projects/{$p->id}/file")->assertStatus(409);
        }
    }

    public function test_mengganti_dan_menghapus_naskah_membersihkan_disk(): void
    {
        $p = $this->proyek();
        $this->masuk($this->mhs);
        $this->unggah($p)->assertOk();
        $lama = $p->refresh()->file_path;
        $this->unggah($p, UploadedFile::fake()->create('revisi.pdf', 50, 'application/pdf'))->assertOk();
        Storage::disk('local')->assertMissing($lama);

        $baru = $p->refresh()->file_path;
        $this->deleteJson("/api/v1/final-projects/{$p->id}/file")->assertOk()->assertJsonPath('data.file', null);
        Storage::disk('local')->assertMissing($baru);
    }

    public function test_pembaca_naskah_adalah_pemilik_staf_dosen_ditugaskan_admin_dan_dekan(): void
    {
        $p = $this->proyek();
        $this->masuk($this->mhs);
        $this->unggah($p)->assertOk();

        foreach (['mahasiswa01', 'dosen01', 'stafprodi', 'stafakademik', 'admin', 'dekan'] as $akun) {
            $this->masuk($akun);
            $this->get("/api/v1/final-projects/{$p->id}/file")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        }

        $lain = User::create(['study_program_id' => $this->mhs->study_program_id, 'name' => 'Dosen Lain', 'email' => 'dosen99@contoh.ac.id', 'password' => 'password', 'role' => Role::Dosen, 'status' => 'aktif', 'username' => 'dosen99']);
        $this->masuk($lain);
        $this->get("/api/v1/final-projects/{$p->id}/file")->assertNotFound();
        $mhs2 = User::create(['study_program_id' => $this->mhs->study_program_id, 'name' => 'Mhs Lain', 'email' => 'mahasiswa99@contoh.ac.id', 'password' => 'password', 'role' => Role::Mahasiswa, 'status' => 'aktif', 'username' => 'mahasiswa99']);
        $this->masuk($mhs2);
        $this->get("/api/v1/final-projects/{$p->id}/file")->assertNotFound();
        $this->unggah($p)->assertNotFound();
        $this->masuk('stafkeuangan');
        $this->get("/api/v1/final-projects/{$p->id}/file")->assertForbidden();
    }

    public function test_hanya_mahasiswa_yang_boleh_mengunggah_naskah(): void
    {
        $p = $this->proyek();
        foreach (['dosen01', 'stafprodi', 'admin'] as $akun) {
            $this->masuk($akun);
            $this->unggah($p)->assertForbidden();
        }
    }
}
