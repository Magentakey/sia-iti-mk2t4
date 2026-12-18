<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\ClassGrade;
use App\Models\GradeDeferral;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GradeFixtures;
use Tests\TestCase;

/** Nilai tunda (T): ditandai saat kunci, dilengkapi dalam 14 hari, atau diselesaikan otomatis (v1.59.0). */
class GradeDeferredTest extends TestCase
{
    use GradeFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanNilai();
    }

    /** m1 lengkap (80 dan 90), m2 baru punya UTS 50. */
    private function kelasSetengah(): array
    {
        [$k, $c] = $this->kelasKomponen();
        $this->isiNilai($this->m1, $c, ['UTS' => 80, 'UAS' => 90]);
        $this->isiNilai($this->m2, $c, ['UTS' => 50]);

        return [$k, $c];
    }

    public function test_kunci_tanpa_menandai_t_tetap_ditolak_bila_nilai_belum_lengkap(): void
    {
        [$k] = $this->kelasSetengah();
        $this->masuk($this->dosen);

        $this->kunciKelas($k)->assertStatus(422)->assertJsonPath('error.details.students.0', 'Nilai belum lengkap untuk: '.$this->m2->name.'.');
        $this->assertNull($k->fresh()->grades_locked_at);
    }

    public function test_kunci_dengan_t_menerbitkan_nilai_lengkap_dan_menunda_sisanya(): void
    {
        [$k] = $this->kelasSetengah();
        $this->masuk($this->dosen);

        $res = $this->kunciKelas($k, [$this->m2->id])->assertOk();

        $this->assertNotNull($k->fresh()->grades_locked_at);
        $this->assertSame(1, ClassGrade::where('class_id', $k->id)->count());
        $this->assertSame(0, ClassGrade::where('student_id', $this->m2->id)->count());
        $d = GradeDeferral::where('student_id', $this->m2->id)->sole();
        $this->assertNull($d->resolved_at);
        $this->assertEqualsWithDelta(14 * 86400, $d->deadline_at->diffInSeconds(now(), true), 60);

        $baris = collect($res->json('data.students'))->keyBy('studentId');
        $this->assertSame('T', $baris[$this->m2->id]['letter']);
        $this->assertNotNull($baris[$this->m2->id]['deferredUntil']);
        $this->assertSame('A', $baris[$this->m1->id]['letter']);
        $this->assertSame(1, UserNotification::where('user_id', $this->m2->id)->where('title', 'like', '%ditunda (T)')->count());
        $this->assertSame(1, UserNotification::where('user_id', $this->m1->id)->where('title', 'like', '%terbit')->count());
        $this->assertSame(1, AuditLog::where('action', 'grade.lock')->first()->new_values['deferred']);
    }

    public function test_hanya_peserta_bernilai_belum_lengkap_yang_boleh_ditandai_t(): void
    {
        [$k] = $this->kelasSetengah();
        $this->masuk($this->dosen);

        $this->kunciKelas($k, [$this->m1->id, $this->m2->id])->assertStatus(422)->assertJsonValidationErrorFor('deferred', 'error.details');
        $this->kunciKelas($k, ['01HZZZZZZZZZZZZZZZZZZZZZZZ', $this->m2->id])->assertStatus(422);
        $this->assertNull($k->fresh()->grades_locked_at);
        $this->assertSame(0, GradeDeferral::count());
    }

    public function test_melengkapi_sebagian_tetap_t_dan_lengkap_menerbitkan_nilai_akhir(): void
    {
        [$k, $c] = $this->kelasSetengah();
        $this->masuk($this->dosen);
        $this->kunciKelas($k, [$this->m2->id])->assertOk();

        // UTS sudah 50; UAS 60 melengkapi: 0,4x50 + 0,6x60 = 56 -> C
        $this->putJson("/api/v1/class-offerings/{$k->id}/grades/deferred", ['scores' => [['studentId' => $this->m2->id, 'componentId' => $c['UAS'], 'score' => 60]]])->assertOk();

        $g = ClassGrade::where('student_id', $this->m2->id)->sole();
        $this->assertSame(56.0, (float) $g->final_score);
        $this->assertSame('C', $g->letter);
        $d = GradeDeferral::where('student_id', $this->m2->id)->sole();
        $this->assertSame('selesai', $d->outcome);
        $this->assertNotNull($d->resolved_at);
        $this->assertSame(1, UserNotification::where('user_id', $this->m2->id)->where('title', 'like', '%dilengkapi')->count());
        $this->assertSame(1, AuditLog::where('action', 'grade.deferred')->count());
    }

    public function test_isi_komponen_yang_masih_kurang_menjaga_status_t(): void
    {
        [$k, $c] = $this->kelasKomponen([['UTS', 30], ['UAS', 30], ['Tugas', 40]]);
        $this->isiNilai($this->m1, $c, ['UTS' => 70, 'UAS' => 70, 'Tugas' => 70]);
        $this->isiNilai($this->m2, $c, ['UTS' => 50]);
        $this->masuk($this->dosen);
        $this->kunciKelas($k, [$this->m2->id])->assertOk();

        $this->putJson("/api/v1/class-offerings/{$k->id}/grades/deferred", ['scores' => [['studentId' => $this->m2->id, 'componentId' => $c['UAS'], 'score' => 60]]])->assertOk();

        $this->assertSame(0, ClassGrade::where('student_id', $this->m2->id)->count());
        $this->assertNull(GradeDeferral::where('student_id', $this->m2->id)->sole()->resolved_at);
    }

    public function test_batas_waktu_lewat_menolak_pelengkapan(): void
    {
        [$k, $c] = $this->kelasSetengah();
        $this->masuk($this->dosen);
        $this->kunciKelas($k, [$this->m2->id])->assertOk();

        $this->travel(15)->days();
        $this->masuk($this->dosen);
        $this->putJson("/api/v1/class-offerings/{$k->id}/grades/deferred", ['scores' => [['studentId' => $this->m2->id, 'componentId' => $c['UAS'], 'score' => 60]]])
            ->assertStatus(409)->assertJsonPath('error.type', 'deferral_expired');
    }

    public function test_hanya_mahasiswa_bernilai_t_dan_hanya_dosen_pengampu(): void
    {
        [$k, $c] = $this->kelasSetengah();
        $this->masuk($this->dosen);
        $this->kunciKelas($k, [$this->m2->id])->assertOk();
        $uas = ['scores' => [['studentId' => $this->m1->id, 'componentId' => $c['UAS'], 'score' => 60]]];

        $this->putJson("/api/v1/class-offerings/{$k->id}/grades/deferred", $uas)->assertStatus(422);

        $baris = ['scores' => [['studentId' => $this->m2->id, 'componentId' => $c['UAS'], 'score' => 60]]];
        $this->masuk(User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-lain', 'study_program_id' => $this->ti->id]));
        $this->putJson("/api/v1/class-offerings/{$k->id}/grades/deferred", $baris)->assertStatus(404);
        $this->masuk($this->m2);
        $this->putJson("/api/v1/class-offerings/{$k->id}/grades/deferred", $baris)->assertStatus(403);
    }

    public function test_command_menyelesaikan_nilai_t_kedaluwarsa_dengan_komponen_kosong_nol(): void
    {
        [$k] = $this->kelasSetengah();
        $this->masuk($this->dosen);
        $this->kunciKelas($k, [$this->m2->id])->assertOk();

        $this->artisan('grades:expire-deferred')->assertSuccessful();
        $this->assertSame(0, ClassGrade::where('student_id', $this->m2->id)->count()); // belum lewat

        $this->travel(15)->days();
        $this->artisan('grades:expire-deferred')->assertSuccessful();

        $g = ClassGrade::where('student_id', $this->m2->id)->sole();
        $this->assertSame(20.0, (float) $g->final_score); // 0,4 x 50 + 0,6 x 0
        $this->assertSame('E', $g->letter);
        $this->assertSame('kedaluwarsa', GradeDeferral::where('student_id', $this->m2->id)->sole()->outcome);

        $this->artisan('grades:expire-deferred')->assertSuccessful(); // idempoten
        $this->assertSame(1, ClassGrade::where('student_id', $this->m2->id)->count());
        $this->assertSame(1, UserNotification::where('user_id', $this->m2->id)->where('title', 'like', 'Nilai T%diselesaikan')->count());
    }

    public function test_khs_menampilkan_nilai_t_dan_tidak_menghitungnya_di_ipk(): void
    {
        [$k] = $this->kelasSetengah();
        $this->masuk($this->dosen);
        $this->kunciKelas($k, [$this->m2->id])->assertOk();

        $this->masuk($this->m2);
        $res = $this->getJson('/api/v1/grades/mine')->assertOk();
        $this->assertCount(1, $res->json('data.deferred'));
        $this->assertNull($res->json('data.gpa'));
        $this->assertSame([], $res->json('data.semesters'));
    }

    public function test_buka_kunci_menghapus_nilai_tunda(): void
    {
        [$k] = $this->kelasSetengah();
        $this->masuk($this->dosen);
        $this->kunciKelas($k, [$this->m2->id])->assertOk();

        $this->masuk('stafakademik');
        $this->postJson("/api/v1/class-offerings/{$k->id}/grades/unlock", ['reason' => 'Perbaikan nilai'])->assertOk();

        $this->assertSame(0, GradeDeferral::count());
        $this->assertSame(0, ClassGrade::count());
    }
}
