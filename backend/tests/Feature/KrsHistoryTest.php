<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\Krs;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Riwayat KRS per semester: hanya milik sendiri (I-01). */
#[Group('stride')]
class KrsHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function krs(User $student, string $year, string $semester, string $code): void
    {
        $prodi = StudyProgram::where('code', 'TI')->firstOrFail();
        $period = AcademicPeriod::firstOrCreate(['academic_year' => $year, 'semester' => $semester], ['status' => 'selesai']);
        $course = Course::firstOrCreate(['code' => $code], ['name' => 'MK '.$code, 'credits' => 3, 'study_program_id' => $prodi->id]);
        $class = ClassOffering::create(['course_id' => $course->id, 'period_id' => $period->id, 'lecturer_id' => User::where('username', 'dosen01')->value('id'), 'study_program_id' => $prodi->id, 'name' => $student->username, 'quota' => 40]);
        Krs::create(['student_id' => $student->id, 'period_id' => $period->id, 'status' => 'disetujui'])->classes()->sync([$class->id]);
    }

    public function test_butuh_login_dan_hanya_mahasiswa(): void
    {
        $this->getJson('/api/v1/krs/mine/semesters')->assertStatus(401);
        Sanctum::actingAs(User::where('username', 'dosen01')->firstOrFail());
        $this->getJson('/api/v1/krs/mine/semesters')->assertStatus(403);
    }

    public function test_urut_terbaru_dan_tidak_memuat_krs_orang_lain(): void
    {
        $saya = User::where('username', 'mahasiswa01')->firstOrFail();
        $lain = User::factory()->create(['role' => 'mahasiswa', 'username' => 'mhs-lain']);
        $this->krs($saya, '2024/2025', 'ganjil', 'RW101');
        $this->krs($saya, '2024/2025', 'genap', 'RW102');
        $this->krs($lain, '2025/2026', 'ganjil', 'RW103');

        Sanctum::actingAs($saya);
        $res = $this->getJson('/api/v1/krs/mine/semesters')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.periodLabel', '2024/2025 genap')->assertJsonPath('data.0.totalCredits', 3)
            ->assertJsonPath('data.1.classes.0.courseCode', 'RW101');
        $this->assertStringNotContainsString('RW103', $res->getContent());
    }
}
