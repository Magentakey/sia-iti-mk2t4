<?php

namespace Tests\Concerns;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\GradeComponent;
use App\Models\GradeScore;
use App\Models\Krs;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

/** Pembantu tes nilai tunda dan remedial: kelas dengan komponen, dua mahasiswa peserta, dosen pengampu dosen01. */
trait GradeFixtures
{
    private AcademicPeriod $periode;

    private StudyProgram $ti;

    private User $dosen;

    private User $m1;

    private User $m2;

    private int $seq = 0;

    private function siapkanNilai(): void
    {
        $this->seed();
        $this->periode = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
        $this->ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->m1 = User::where('username', 'mahasiswa01')->firstOrFail();
        $this->m2 = User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'mhs-dua', 'study_program_id' => $this->ti->id]);
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    /** @return array{0: ClassOffering, 1: array<string, string>} kelas dan id komponen per nama */
    private function kelasKomponen(array $items = [['UTS', 40], ['UAS', 60]]): array
    {
        $mk = Course::create(['code' => 'F'.(++$this->seq), 'name' => 'MK F'.$this->seq, 'credits' => 3, 'study_program_id' => $this->ti->id]);
        $k = ClassOffering::create([
            'course_id' => $mk->id, 'period_id' => $this->periode->id, 'lecturer_id' => $this->dosen->id,
            'study_program_id' => $this->ti->id, 'name' => 'K'.$this->seq, 'quota' => 40,
        ]);
        $ids = [];
        foreach ($items as $i => [$nama, $bobot]) {
            $ids[$nama] = GradeComponent::create(['class_id' => $k->id, 'name' => $nama, 'weight' => $bobot, 'position' => $i])->id;
        }
        foreach ([$this->m1, $this->m2] as $mhs) {
            $krs = Krs::firstOrCreate(['student_id' => $mhs->id, 'period_id' => $k->period_id], ['status' => 'disetujui']);
            DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $k->id]);
        }

        return [$k, $ids];
    }

    private function isiNilai(User $mhs, array $komponen, array $nilai): void
    {
        foreach ($nilai as $nama => $n) {
            GradeScore::create(['component_id' => $komponen[$nama], 'student_id' => $mhs->id, 'score' => $n]);
        }
    }

    private function kunciKelas(ClassOffering $k, array $deferred = [])
    {
        return $this->postJson("/api/v1/class-offerings/{$k->id}/grades/lock", $deferred === [] ? [] : ['deferred' => $deferred]);
    }
}
