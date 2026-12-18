<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\ExamSession;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Jadwal ujian lengkap per prodi (v1.62.0). */
class ExamFullScheduleTest extends TestCase
{
    use RefreshDatabase;

    private StudyProgram $ti;

    private StudyProgram $si;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
        $this->ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $this->si = StudyProgram::where('code', 'SI')->firstOrFail();
        $dosen = User::where('username', 'dosen01')->firstOrFail();
        $a = $this->kelas('F1', $period, $dosen, $this->ti);
        $b = $this->kelas('F2', $period, $dosen, $this->ti);
        $this->kelas('F3', $period, $dosen, $this->ti);
        $c = $this->kelas('F4', $period, $dosen, $this->si);
        $this->sesi($a, now()->addDays(12)->toDateString(), 480);
        $this->sesi($b, now()->addDays(10)->toDateString(), 600);
        $this->sesi($c, now()->addDays(11)->toDateString(), 480);
    }

    private function kelas(string $kode, AcademicPeriod $period, User $dosen, StudyProgram $prodi): ClassOffering
    {
        $mk = Course::create(['code' => $kode, 'name' => "MK {$kode}", 'credits' => 3, 'study_program_id' => $prodi->id]);

        return ClassOffering::create(['course_id' => $mk->id, 'period_id' => $period->id, 'lecturer_id' => $dosen->id, 'study_program_id' => $prodi->id, 'name' => 'A', 'quota' => 40]);
    }

    private function sesi(ClassOffering $k, string $tgl, int $mulai): void
    {
        ExamSession::create(['class_id' => $k->id, 'kind' => 'uts', 'exam_date' => $tgl, 'start_minute' => $mulai, 'end_minute' => $mulai + 90]);
    }

    private function masuk(string $username): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', $username)->firstOrFail());
    }

    private function kodeKelas(string $query = ''): array
    {
        return array_column($this->getJson('/api/v1/exam-sessions/full?kind=uts'.$query)->assertOk()->json('data.items'), 'courseCode');
    }

    public function test_dosen_melihat_semua_kelas_prodinya_urut_tanggal_dan_belum_terjadwal_di_akhir(): void
    {
        $this->masuk('dosen01');
        $res = $this->getJson('/api/v1/exam-sessions/full?kind=uts')->assertOk()->assertJsonPath('data.scheduledCount', 2)->assertJsonPath('data.scope.code', $this->ti->code);

        $this->assertSame(['F2', 'F1', 'F3'], array_column($res->json('data.items'), 'courseCode'));
        $this->assertNull($res->json('data.programs'));
    }

    public function test_dosen_dan_staf_prodi_tidak_bisa_memilih_prodi_lain(): void
    {
        $this->masuk('dosen01');
        $this->assertSame(['F2', 'F1', 'F3'], $this->kodeKelas('&programId='.$this->si->id));
        $this->masuk('stafprodi');
        $this->assertSame(['F2', 'F1', 'F3'], $this->kodeKelas('&programId='.$this->si->id));
    }

    public function test_staf_akademik_dan_admin_melihat_semua_atau_memilih_prodi(): void
    {
        $this->masuk('stafakademik');
        $this->assertSame(['F2', 'F4', 'F1', 'F3'], $this->kodeKelas());
        $this->assertSame(['F4'], $this->kodeKelas('&programId='.$this->si->id));
        $this->getJson('/api/v1/exam-sessions/full?kind=uts')->assertJsonCount(StudyProgram::count(), 'data.programs');

        $this->masuk('admin');
        $this->assertSame(['F4'], $this->kodeKelas('&programId='.$this->si->id));
    }

    public function test_akun_tanpa_prodi_mendapat_daftar_kosong(): void
    {
        User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-np', 'study_program_id' => null]);
        $this->masuk('dosen-np');
        $this->assertSame([], $this->kodeKelas());
    }

    public function test_mahasiswa_melihat_prodinya_sendiri_dan_tidak_bisa_memilih_prodi(): void
    {
        $this->masuk('mahasiswa01');
        $this->assertSame(['F2', 'F1', 'F3'], $this->kodeKelas());
        $this->assertSame(['F2', 'F1', 'F3'], $this->kodeKelas('&programId='.$this->si->id));
        $this->assertNull($this->getJson('/api/v1/exam-sessions/full?kind=uts')->json('data.programs'));

        User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'mhs-si', 'study_program_id' => $this->si->id]);
        $this->masuk('mhs-si');
        $this->assertSame(['F4'], $this->kodeKelas());
    }

    public function test_role_lain_ditolak_dan_jenis_ujian_wajib_valid(): void
    {
        $this->masuk('pimpinan');
        $this->getJson('/api/v1/exam-sessions/full?kind=uts')->assertForbidden();
        $this->masuk('stafakademik');
        $this->getJson('/api/v1/exam-sessions/full?kind=xx')->assertStatus(422);
    }
}
