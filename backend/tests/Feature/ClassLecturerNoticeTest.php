<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\Krs;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Notifikasi pergantian dosen pengampu kelas (v1.58.0). */
class ClassLecturerNoticeTest extends TestCase
{
    use RefreshDatabase;

    private User $lama;

    private User $baru;

    private User $mhs;

    private ClassOffering $kelas;

    private AcademicPeriod $periode;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->periode = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
        $ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $this->lama = User::where('username', 'dosen01')->firstOrFail();
        $this->baru = User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-baru', 'study_program_id' => $ti->id]);
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        $mk = Course::create(['code' => 'PG1', 'name' => 'MK Pengampu', 'credits' => 3, 'study_program_id' => $ti->id]);
        $this->kelas = ClassOffering::create(['course_id' => $mk->id, 'period_id' => $this->periode->id, 'lecturer_id' => $this->lama->id, 'study_program_id' => $ti->id, 'name' => 'A', 'quota' => 40]);
        $this->ikutKrs($this->mhs, 'disetujui');
    }

    private function ikutKrs(User $mhs, string $status): void
    {
        $krs = Krs::create(['student_id' => $mhs->id, 'period_id' => $this->periode->id, 'status' => $status]);
        DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $this->kelas->id]);
    }

    private function masuk(string $username): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', $username)->firstOrFail());
    }

    private function notif(User $u)
    {
        return UserNotification::where('user_id', $u->id)->where('kind', 'pembelajaran');
    }

    public function test_ganti_pengampu_memberi_tahu_peserta_dosen_lama_dan_dosen_baru(): void
    {
        $this->masuk('stafakademik');
        $this->patchJson("/api/v1/class-offerings/{$this->kelas->id}", ['lecturerId' => $this->baru->id])->assertOk();

        $m = $this->notif($this->mhs)->sole();
        $this->assertSame('Dosen pengampu berubah: PG1', $m->title);
        $this->assertStringContainsString($this->baru->name, $m->body);
        $this->assertStringContainsString($this->lama->name, $m->body);
        $this->assertSame('Pengampu kelas dialihkan: PG1', $this->notif($this->lama)->sole()->title);
        $this->assertSame('Anda menjadi pengampu: PG1', $this->notif($this->baru)->sole()->title);
    }

    public function test_krs_yang_belum_menahan_kursi_tidak_diberi_tahu(): void
    {
        $draf = User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'mhs-draf', 'study_program_id' => $this->mhs->study_program_id]);
        $this->ikutKrs($draf, 'draf');

        $this->masuk('stafakademik');
        $this->patchJson("/api/v1/class-offerings/{$this->kelas->id}", ['lecturerId' => $this->baru->id])->assertOk();

        $this->assertSame(0, $this->notif($draf)->count());
        $this->assertSame(1, $this->notif($this->mhs)->count());
    }

    public function test_ubah_kuota_saja_tidak_mengirim_notifikasi(): void
    {
        $this->masuk('stafakademik');
        $this->patchJson("/api/v1/class-offerings/{$this->kelas->id}", ['quota' => 35])->assertOk();

        $this->assertSame(0, UserNotification::where('kind', 'pembelajaran')->count());
    }

    public function test_pengampu_sama_tidak_mengirim_notifikasi(): void
    {
        $this->masuk('stafakademik');
        $this->patchJson("/api/v1/class-offerings/{$this->kelas->id}", ['lecturerId' => $this->lama->id])->assertOk();

        $this->assertSame(0, UserNotification::where('kind', 'pembelajaran')->count());
    }

    public function test_pergantian_ditolak_tidak_mengirim_notifikasi(): void
    {
        $this->kelas->forceFill(['grades_locked_at' => now(), 'grades_locked_by' => $this->lama->id])->save();
        $this->masuk('stafakademik');

        $this->patchJson("/api/v1/class-offerings/{$this->kelas->id}", ['lecturerId' => $this->baru->id])->assertStatus(409);

        $this->assertSame(0, UserNotification::where('kind', 'pembelajaran')->count());
        $this->assertSame($this->lama->id, $this->kelas->fresh()->lecturer_id);
    }
}
