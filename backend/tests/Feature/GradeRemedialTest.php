<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\ClassGrade;
use App\Models\ClassOffering;
use App\Models\GradeRemedial;
use App\Models\GradeScore;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GradeFixtures;
use Tests\TestCase;

/** Remedial UTS/UAS setelah nilai dikunci (v1.59.0). */
class GradeRemedialTest extends TestCase
{
    use GradeFixtures;
    use RefreshDatabase;

    private ClassOffering $kelas;

    private array $komp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanNilai();
        [$this->kelas, $this->komp] = $this->kelasKomponen([['UTS', 40], ['UAS', 60]]);
        $this->isiNilai($this->m1, $this->komp, ['UTS' => 40, 'UAS' => 80]); // 16 + 48 = 64 -> C
        $this->isiNilai($this->m2, $this->komp, ['UTS' => 90, 'UAS' => 90]);
    }

    private function kunci(): void
    {
        $this->masuk($this->dosen);
        $this->kunciKelas($this->kelas)->assertOk();
    }

    private function remed(array $o = [])
    {
        return $this->postJson("/api/v1/class-offerings/{$this->kelas->id}/remedials", $o + [
            'studentId' => $this->m1->id, 'componentId' => $this->komp['UTS'], 'score' => 70, 'mode' => 'ganti',
        ]);
    }

    public function test_mode_ganti_memakai_nilai_remedial_dan_menghitung_ulang_nilai_akhir(): void
    {
        $this->kunci();

        $res = $this->remed()->assertOk(); // UTS 70: 28 + 48 = 76 -> B

        $g = ClassGrade::where('student_id', $this->m1->id)->sole();
        $this->assertSame(76.0, (float) $g->final_score);
        $this->assertSame('B', $g->letter);
        $this->assertSame(70.0, (float) GradeScore::where('component_id', $this->komp['UTS'])->where('student_id', $this->m1->id)->value('score'));
        $r = GradeRemedial::sole();
        $this->assertSame([40.0, 70.0, 70.0, 64.0, 76.0], [(float) $r->original_score, (float) $r->remedial_score, (float) $r->applied_score, (float) $r->old_final, (float) $r->new_final]);
        $this->assertSame('ganti', $r->mode);
        $this->assertCount(1, $res->json('data.remedials'));
        $this->assertSame(1, AuditLog::where('action', 'grade.remedial')->count());
        $this->assertSame(1, UserNotification::where('user_id', $this->m1->id)->where('title', 'like', 'Remedial UTS%')->count());
    }

    public function test_mode_rata_memakai_rata_rata_nilai_lama_dan_remedial(): void
    {
        $this->kunci();

        $this->remed(['mode' => 'rata'])->assertOk(); // (40 + 70) / 2 = 55 -> 22 + 48 = 70 -> B

        $this->assertSame(55.0, (float) GradeRemedial::sole()->applied_score);
        $this->assertSame(70.0, (float) ClassGrade::where('student_id', $this->m1->id)->value('final_score'));
    }

    public function test_mode_manual_memakai_nilai_hitungan_dosen_dan_wajib_diisi(): void
    {
        $this->kunci();

        $this->remed(['mode' => 'manual'])->assertStatus(422)->assertJsonValidationErrorFor('appliedScore', 'error.details');
        $this->remed(['mode' => 'manual', 'appliedScore' => 65])->assertOk(); // 26 + 48 = 74

        $this->assertSame(65.0, (float) GradeRemedial::sole()->applied_score);
        $this->assertSame(74.0, (float) ClassGrade::where('student_id', $this->m1->id)->value('final_score'));
    }

    public function test_nilai_remedial_boleh_lebih_rendah_dari_nilai_lama(): void
    {
        $this->kunci();

        $this->remed(['componentId' => $this->komp['UAS'], 'score' => 50])->assertOk(); // 16 + 30 = 46 -> D

        $this->assertSame('D', ClassGrade::where('student_id', $this->m1->id)->value('letter'));
    }

    public function test_hanya_komponen_uts_atau_uas(): void
    {
        [$k, $c] = $this->kelasKomponen([['UTS', 30], ['UAS', 30], ['Tugas', 40]]);
        $this->isiNilai($this->m1, $c, ['UTS' => 60, 'UAS' => 60, 'Tugas' => 60]);
        $this->isiNilai($this->m2, $c, ['UTS' => 60, 'UAS' => 60, 'Tugas' => 60]);
        $this->masuk($this->dosen);
        $this->kunciKelas($k)->assertOk();

        $this->postJson("/api/v1/class-offerings/{$k->id}/remedials", ['studentId' => $this->m1->id, 'componentId' => $c['Tugas'], 'score' => 90, 'mode' => 'ganti'])
            ->assertStatus(422)->assertJsonValidationErrorFor('componentId', 'error.details');
        $this->postJson("/api/v1/class-offerings/{$k->id}/remedials", ['studentId' => $this->m1->id, 'componentId' => $this->komp['UTS'], 'score' => 90, 'mode' => 'ganti'])->assertStatus(422);
        $this->assertSame(0, GradeRemedial::count());
    }

    public function test_satu_kali_per_mahasiswa_per_komponen(): void
    {
        $this->kunci();
        $this->remed()->assertOk();

        $this->remed(['score' => 90])->assertStatus(409)->assertJsonPath('error.type', 'remedial_exists');
        $this->remed(['componentId' => $this->komp['UAS'], 'score' => 90])->assertOk();
        $this->assertSame(2, GradeRemedial::count());
    }

    public function test_belum_dikunci_dan_periode_selesai_ditolak(): void
    {
        $this->masuk($this->dosen);
        $this->remed()->assertStatus(409)->assertJsonPath('error.type', 'grades_not_locked');

        $this->kunciKelas($this->kelas)->assertOk();
        $this->periode->update(['status' => 'selesai']);
        $this->remed()->assertStatus(409)->assertJsonPath('error.type', 'period_closed');
        $this->assertSame(0, GradeRemedial::count());
    }

    public function test_mahasiswa_bernilai_t_belum_bisa_remedial(): void
    {
        [$k, $c] = $this->kelasKomponen();
        $this->isiNilai($this->m1, $c, ['UTS' => 80, 'UAS' => 80]);
        $this->isiNilai($this->m2, $c, ['UTS' => 50]);
        $this->masuk($this->dosen);
        $this->kunciKelas($k, [$this->m2->id])->assertOk();

        $this->postJson("/api/v1/class-offerings/{$k->id}/remedials", ['studentId' => $this->m2->id, 'componentId' => $c['UTS'], 'score' => 90, 'mode' => 'ganti'])
            ->assertStatus(422)->assertJsonValidationErrorFor('studentId', 'error.details');
    }

    public function test_hanya_dosen_pengampu(): void
    {
        $this->kunci();

        $this->masuk(User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-lain', 'study_program_id' => $this->ti->id]));
        $this->remed()->assertStatus(404);
        $this->masuk($this->m1);
        $this->remed()->assertStatus(403);
        $this->masuk('stafakademik');
        $this->remed()->assertStatus(403);
        $this->assertSame(0, GradeRemedial::count());
    }

    public function test_buka_kunci_ditolak_bila_sudah_ada_remedial(): void
    {
        $this->kunci();
        $this->remed()->assertOk();

        $this->masuk('stafakademik');
        $this->postJson("/api/v1/class-offerings/{$this->kelas->id}/grades/unlock", ['reason' => 'Perbaikan nilai'])
            ->assertStatus(409)->assertJsonPath('error.type', 'remedial_exists');
        $this->assertNotNull($this->kelas->fresh()->grades_locked_at);
    }

    public function test_payload_menandai_hak_remedial_dan_komponen_yang_boleh(): void
    {
        $this->kunci();

        $res = $this->getJson("/api/v1/class-offerings/{$this->kelas->id}/grades")->assertOk();
        $this->assertTrue($res->json('data.canRemedial'));
        $this->assertEqualsCanonicalizing([$this->komp['UTS'], $this->komp['UAS']], $res->json('data.remedialComponents'));

        $this->masuk('stafakademik');
        $this->assertFalse($this->getJson("/api/v1/class-offerings/{$this->kelas->id}/grades")->json('data.canRemedial'));
    }
}
