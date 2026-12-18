<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\AssignmentSubmission;
use App\Models\ClassAssignment;
use App\Models\ClassMaterial;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\Krs;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Nilai tugas berbobot (v1.43.0). */
#[Group('stride')]
class AssignmentScoreTest extends TestCase
{
    use RefreshDatabase;

    private AcademicPeriod $period;

    private User $dosen;

    private User $mhs;

    private ClassOffering $kelas;

    private ClassMaterial $materi;

    private ClassAssignment $tugas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        $ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $mk = Course::create(['code' => 'KM1', 'name' => 'MK Komentar', 'credits' => 3, 'study_program_id' => $ti->id]);
        $this->kelas = ClassOffering::create(['course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => $this->dosen->id, 'study_program_id' => $ti->id, 'name' => 'A', 'quota' => 40]);
        $krs = Krs::create(['student_id' => $this->mhs->id, 'period_id' => $this->period->id, 'status' => 'disetujui']);
        DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $this->kelas->id]);
        $this->materi = ClassMaterial::create(['class_id' => $this->kelas->id, 'kind' => 'materi', 'title' => 'Materi satu', 'body' => 'x']);
        $this->tugas = ClassAssignment::create(['class_id' => $this->kelas->id, 'title' => 'Tugas satu', 'body' => 'x', 'due_at' => now()->addWeek()]);
    }

    private function masuk(User|string $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function nilai(ClassAssignment $task, int $score): void
    {
        AssignmentSubmission::create(['assignment_id' => $task->id, 'student_id' => $this->mhs->id, 'body' => 'x', 'submitted_at' => now(), 'score' => $score, 'graded_at' => now()]);
    }

    private function ambil()
    {
        $this->masuk($this->dosen);

        return $this->getJson("/api/v1/class-offerings/{$this->kelas->id}/assignment-scores")->assertOk();
    }

    private function tugasKedua(array $data = []): ClassAssignment
    {
        return ClassAssignment::create($data + ['class_id' => $this->kelas->id, 'title' => 'Tugas dua', 'body' => 'x', 'due_at' => now()->addWeek(), 'weight' => 9]);
    }

    public function test_nilai_dirata_rata_menurut_bobot(): void
    {
        $this->tugas->update(['weight' => 3]);
        $this->nilai($this->tugas, 80);
        $this->nilai($this->tugasKedua(), 90);

        $this->ambil()->assertJsonPath('data.0.score', 87.5)->assertJsonPath('data.0.provisional', false);
    }

    public function test_tidak_mengumpulkan_bernilai_nol_hanya_bila_tertutup(): void
    {
        $this->nilai($this->tugas, 80);
        $kedua = $this->tugasKedua(['weight' => 1, 'allow_late' => true, 'due_at' => now()->subDay()]);
        $this->ambil()->assertJsonPath('data.0.score', 80)->assertJsonPath('data.0.provisional', true);

        $kedua->update(['allow_late' => false]);
        $this->ambil()->assertJsonPath('data.0.score', 40)->assertJsonPath('data.0.provisional', false);
    }

    public function test_dosen_lain_ditolak(): void
    {
        $this->kelas->update(['lecturer_id' => $this->mhs->id]);
        $this->masuk($this->dosen);
        $this->getJson("/api/v1/class-offerings/{$this->kelas->id}/assignment-scores")->assertNotFound();
    }

    public function test_tugas_berbobot_nol_tidak_masuk_nilai_dan_tidak_membuat_sementara(): void
    {
        $this->nilai($this->tugas, 80);
        // Tugas bobot 0 belum dinilai dan masih terbuka: tidak boleh menandai nilai sebagai sementara.
        $this->tugasKedua(['weight' => 0]);
        $this->ambil()->assertJsonPath('data.0.score', 80)->assertJsonPath('data.0.provisional', false);

        // Dinilai pun tidak mengubah rata-rata.
        $nol = $this->tugasKedua(['weight' => 0, 'title' => 'Tugas tiga']);
        $this->nilai($nol, 10);
        $this->ambil()->assertJsonPath('data.0.score', 80);
    }

    public function test_semua_tugas_berbobot_nol_tidak_menghasilkan_nilai(): void
    {
        $this->tugas->update(['weight' => 0]);
        $this->nilai($this->tugas, 90);
        $this->ambil()->assertJsonPath('data.0.score', null)->assertJsonPath('data.0.provisional', false);
    }
}
