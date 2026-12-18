<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\Krs;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Kartu ujian Mahasiswa memuat nama dosen pengampu tiap kelas (v1.65.0). */
class ExamCardLecturerTest extends TestCase
{
    use RefreshDatabase;

    public function test_kartu_ujian_memuat_nama_dosen_pengampu(): void
    {
        $this->seed();
        $period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
        $ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $dosen = User::where('username', 'dosen01')->firstOrFail();
        $mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        $mk = Course::create(['code' => 'DK1', 'name' => 'MK Dosen Kartu', 'credits' => 3, 'study_program_id' => $ti->id]);
        $kelas = ClassOffering::create(['course_id' => $mk->id, 'period_id' => $period->id, 'lecturer_id' => $dosen->id, 'study_program_id' => $ti->id, 'name' => 'A', 'quota' => 40]);
        $krs = Krs::create(['student_id' => $mhs->id, 'period_id' => $period->id, 'status' => 'disetujui']);
        DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $kelas->id]);

        Sanctum::actingAs($mhs);
        $this->getJson('/api/v1/exam-card/mine?kind=uts')->assertOk()->assertJsonPath('data.classes.0.lecturerName', $dosen->name);
    }
}
