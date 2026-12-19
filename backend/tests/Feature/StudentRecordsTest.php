<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\ActivityEvidence;
use App\Models\AdvisorAssignment;
use App\Models\AuditLog;
use App\Models\ClassGrade;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\StudyProgram;
use App\Models\User;
use App\Support\GradeScale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Biodata, aktivitas/SKPI, kegiatan pendukung, tugas akhir, yudisium (T-01, I-01, E-01, E-02, R-01). */
#[Group('stride')]
class StudentRecordsTest extends TestCase
{
    use RefreshDatabase;

    private User $mhs;

    private User $dosen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function lengkap(): array
    {
        return ['birthPlace' => 'Palembang', 'birthDate' => '2004-05-01', 'gender' => 'L', 'address' => 'Jl. Contoh 1', 'city' => 'Palembang', 'motherName' => 'Ibu Contoh', 'emergencyName' => 'Ayah Contoh', 'emergencyPhone' => '0812345678', 'nik' => '1671010101010001'];
    }

    // ---------- biodata ----------

    public function test_biodata_nik_terenkripsi_dan_tersamar_dan_log_tanpa_nilai(): void
    {
        $this->masuk($this->mhs);
        $this->putJson('/api/v1/biodata/mine', $this->lengkap())->assertOk()->assertJsonPath('data.nik', str_repeat('•', 12).'0001')->assertJsonPath('data.status', 'perlu_validasi');
        $raw = DB::table('student_profiles')->where('student_id', $this->mhs->id)->value('nik');
        $this->assertStringNotContainsString('1671010101010001', $raw);
        $log = AuditLog::where('action', 'biodata.update')->get();
        $this->assertCount(1, $log);
        $this->assertStringNotContainsString('Palembang', json_encode($log->first()->new_values));
        $this->assertStringNotContainsString('1671010101010001', json_encode($log->first()->new_values));
        $this->getJson('/api/v1/biodata/mine/log')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_biodata_validasi_hanya_staf_akademik_dan_perubahan_membatalkan(): void
    {
        $this->masuk($this->mhs);
        $this->putJson('/api/v1/biodata/mine', ['birthPlace' => 'X'])->assertOk();
        $this->masuk('stafakademik');
        $this->postJson("/api/v1/biodata/{$this->mhs->id}/validate")->assertStatus(422);   // belum lengkap
        $this->masuk($this->mhs);
        $this->putJson('/api/v1/biodata/mine', $this->lengkap())->assertOk();
        $this->masuk('stafprodi');
        $this->postJson("/api/v1/biodata/{$this->mhs->id}/validate")->assertStatus(403);
        $this->masuk('stafakademik');
        $this->postJson("/api/v1/biodata/{$this->mhs->id}/validate")->assertOk()->assertJsonPath('data.status', 'valid');
        $this->masuk($this->mhs);
        $this->putJson('/api/v1/biodata/mine', ['city' => 'Baru'])->assertOk()->assertJsonPath('data.status', 'perlu_validasi');
        $this->putJson('/api/v1/biodata/mine', ['city' => 'Baru'])->assertOk()->assertJsonPath('message', 'Tidak ada perubahan.');
    }

    public function test_biodata_admin_dan_dosen_ditolak_dan_validasi_input(): void
    {
        foreach (['admin', 'dosen01', 'dekan', 'pimpinan'] as $u) {
            $this->masuk($u);
            $this->getJson('/api/v1/biodata')->assertStatus(403);
            $this->getJson("/api/v1/biodata/{$this->mhs->id}")->assertStatus(403);
        }
        $this->masuk($this->mhs);
        $this->putJson('/api/v1/biodata/mine', ['nik' => '123'])->assertStatus(422);
        $this->putJson('/api/v1/biodata/mine', ['gender' => 'X'])->assertStatus(422);
        $this->putJson('/api/v1/biodata/mine', ['birthDate' => '2999-01-01'])->assertStatus(422);
        $this->masuk('stafakademik');
        $this->getJson('/api/v1/biodata/mine')->assertStatus(403);
        $this->getJson('/api/v1/biodata?q=mahasiswa')->assertOk();
    }

    public function test_staf_prodi_hanya_prodinya_sendiri(): void
    {
        $si = StudyProgram::where('code', '!=', $this->mhs->studyProgram->code ?? 'TI')->first() ?? StudyProgram::create(['code' => 'ZZ', 'name' => 'Prodi Lain']);
        $lain = User::factory()->create(['role' => 'mahasiswa', 'username' => 'mhs_lain', 'study_program_id' => $si->id]);
        $this->masuk('stafprodi');
        $this->getJson("/api/v1/biodata/{$lain->id}")->assertStatus(404);
        $this->getJson("/api/v1/biodata/{$this->mhs->id}")->assertOk();
        $ids = collect($this->getJson('/api/v1/biodata')->json('data'))->pluck('studentId');
        $this->assertContains($this->mhs->id, $ids);
        $this->assertNotContains($lain->id, $ids);
    }

    // ---------- aktivitas ----------

    private function bukti(string $activityId): void
    {
        ActivityEvidence::create(['activity_id' => $activityId, 'file_path' => "evidence/activity/x/$activityId.pdf", 'file_name' => 'bukti.pdf', 'file_mime' => 'application/pdf', 'file_size' => 10]);
    }

    private function aktivitas(array $o = []): array
    {
        return $o + ['category' => 'organisasi', 'title' => 'Pengurus Himpunan', 'level' => 'nasional', 'role_name' => 'Sekretaris', 'activity_date' => '2026-01-10'];
    }

    public function test_poin_dihitung_server_dan_tidak_bisa_diisi_sendiri(): void
    {
        $this->masuk($this->mhs);
        $id = $this->postJson('/api/v1/activities', $this->aktivitas(['points' => 99]))->assertCreated()->assertJsonPath('data.points', 0)->json('data.id');
        $this->bukti($id);
        $this->masuk('stafpka');
        $this->postJson("/api/v1/activities/$id/decision", ['decision' => 'setuju'])->assertOk()->assertJsonPath('data.points', 20)->assertJsonPath('data.status', 'disetujui');
        $this->postJson("/api/v1/activities/$id/decision", ['decision' => 'tolak', 'note' => 'x'])->assertStatus(409);
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/activities/mine')->assertOk()->assertJsonPath('data.totalPoints', 20);
        $this->putJson("/api/v1/activities/$id", $this->aktivitas())->assertStatus(409);
        $this->deleteJson("/api/v1/activities/$id")->assertStatus(409);
        $this->getJson('/api/v1/skpi/mine')->assertOk()->assertJsonPath('data.totalPoints', 20)->assertJsonPath('data.groups.0.category', 'organisasi');
    }

    public function test_tolak_wajib_alasan_dan_ubah_ajukan_ulang_dan_milik_orang_lain_404(): void
    {
        $this->masuk($this->mhs);
        $id = $this->postJson('/api/v1/activities', $this->aktivitas())->assertCreated()->json('data.id');
        $this->masuk('stafpka');
        $this->postJson("/api/v1/activities/$id/decision", ['decision' => 'tolak'])->assertStatus(422);
        $this->postJson("/api/v1/activities/$id/decision", ['decision' => 'tolak', 'note' => 'Bukti kurang'])->assertOk()->assertJsonPath('data.points', 0);
        $lain = User::factory()->create(['role' => 'mahasiswa', 'username' => 'mhs_b', 'study_program_id' => $this->mhs->study_program_id]);
        $this->masuk($lain);
        $this->putJson("/api/v1/activities/$id", $this->aktivitas())->assertStatus(404);
        $this->deleteJson("/api/v1/activities/$id")->assertStatus(404);
        $this->masuk($this->mhs);
        $this->putJson("/api/v1/activities/$id", $this->aktivitas(['title' => 'Revisi bukti']))->assertOk()->assertJsonPath('data.status', 'diajukan');
        $this->postJson('/api/v1/activities', $this->aktivitas(['level' => 'dunia']))->assertStatus(422);
        $this->postJson('/api/v1/activities', $this->aktivitas(['activity_date' => '2999-01-01']))->assertStatus(422);
    }

    public function test_hanya_staf_pka_memutuskan_dan_staf_prodi_hanya_melihat_prodinya(): void
    {
        $lainProdi = StudyProgram::create(['code' => 'ZZ', 'name' => 'Prodi Lain']);
        $lain = User::factory()->create(['role' => 'mahasiswa', 'username' => 'mhs_c', 'study_program_id' => $lainProdi->id]);
        $this->masuk($lain);
        $id = $this->postJson('/api/v1/activities', $this->aktivitas())->assertCreated()->json('data.id');
        $this->bukti($id);
        $this->masuk('stafprodi');
        $this->assertNotContains($id, collect($this->getJson('/api/v1/activities')->assertOk()->json('data'))->pluck('id'));
        foreach (['stafprodi', 'stafakademik', 'dosen01', 'admin', 'mahasiswa01'] as $u) {
            $this->masuk($u);
            $this->postJson("/api/v1/activities/$id/decision", ['decision' => 'setuju'])->assertStatus(403);
        }
        $this->masuk('stafakademik');
        $this->assertContains($id, collect($this->getJson('/api/v1/activities')->assertOk()->json('data'))->pluck('id'));
        $this->masuk('stafpka');
        $this->assertContains($id, collect($this->getJson('/api/v1/activities')->assertOk()->json('data'))->pluck('id'));
        $this->postJson("/api/v1/activities/$id/decision", ['decision' => 'setuju'])->assertOk()->assertJsonPath('data.status', 'disetujui');
    }

    // ---------- kegiatan pendukung ----------

    private function kegiatan(array $o = []): array
    {
        return $o + ['type' => 'kkn', 'title' => 'KKN Desa A', 'institution' => 'Desa A', 'start_date' => '2026-01-01', 'end_date' => '2026-02-01'];
    }

    public function test_kegiatan_alur_dan_satu_berjalan_per_jenis(): void
    {
        $this->masuk($this->mhs);
        $id = $this->postJson('/api/v1/support-activities', $this->kegiatan())->assertCreated()->json('data.id');
        $this->postJson('/api/v1/support-activities', $this->kegiatan())->assertStatus(409);
        $this->postJson('/api/v1/support-activities', $this->kegiatan(['type' => 'kp']))->assertCreated();
        $this->postJson('/api/v1/support-activities', $this->kegiatan(['type' => 'kp', 'end_date' => '2025-01-01']))->assertStatus(422);

        $this->masuk('stafprodi');
        $this->postJson("/api/v1/support-activities/$id/decision", ['decision' => 'setuju'])->assertStatus(422);   // pembimbing wajib
        $this->postJson("/api/v1/support-activities/$id/decision", ['decision' => 'setuju', 'supervisor_id' => User::where('username', 'admin')->value('id')])->assertStatus(422);
        $this->postJson("/api/v1/support-activities/$id/decision", ['decision' => 'setuju', 'supervisor_id' => $this->dosen->id])->assertOk()->assertJsonPath('data.status', 'disetujui');
        $this->postJson("/api/v1/support-activities/$id/decision", ['decision' => 'setuju', 'supervisor_id' => $this->dosen->id])->assertStatus(409);

        $this->masuk($this->dosen);
        $this->assertSame([$id], collect($this->getJson('/api/v1/support-activities')->assertOk()->json('data'))->pluck('id')->all());
        $this->postJson("/api/v1/support-activities/$id/complete")->assertStatus(403);

        $this->masuk('stafprodi');
        $this->postJson("/api/v1/support-activities/$id/complete")->assertOk()->assertJsonPath('data.status', 'selesai');
        $this->masuk($this->mhs);
        $this->postJson('/api/v1/support-activities', $this->kegiatan())->assertCreated();   // sudah selesai, boleh ajukan lagi
    }

    public function test_dosen_bukan_pembimbing_tidak_melihat_kegiatan_dan_tolak_wajib_alasan(): void
    {
        $this->masuk($this->mhs);
        $id = $this->postJson('/api/v1/support-activities', $this->kegiatan())->assertCreated()->json('data.id');
        $lain = User::factory()->create(['role' => 'dosen', 'username' => 'dosen_x', 'study_program_id' => $this->dosen->study_program_id]);
        $this->masuk($lain);
        $this->assertSame([], $this->getJson('/api/v1/support-activities')->assertOk()->json('data'));
        $this->masuk('stafprodi');
        $this->postJson("/api/v1/support-activities/$id/decision", ['decision' => 'tolak'])->assertStatus(422);
        $this->postJson("/api/v1/support-activities/$id/decision", ['decision' => 'tolak', 'note' => 'Tidak sesuai'])->assertOk()->assertJsonPath('data.status', 'ditolak');
        $this->masuk($this->mhs);
        $this->postJson("/api/v1/support-activities/$id/cancel")->assertStatus(409);
        $id2 = $this->postJson('/api/v1/support-activities', $this->kegiatan())->assertCreated()->json('data.id');
        $this->postJson("/api/v1/support-activities/$id2/cancel")->assertOk();
    }

    // ---------- tugas akhir & yudisium ----------

    /** Beri mahasiswa $sks SKS lulus (nilai $skor). */
    private function lulusSks(User $mhs, int $sks = 3, float $skor = 85): void
    {
        $periode = AcademicPeriod::create(['academic_year' => '2025/2026', 'semester' => 'ganjil', 'status' => 'selesai', 'krs_open_at' => now()->subYear(), 'krs_close_at' => now()->subYear()->addDay()]);
        $mk = Course::create(['code' => 'ZZ'.random_int(100, 999), 'name' => 'MK', 'credits' => $sks, 'study_program_id' => $mhs->study_program_id]);
        $k = ClassOffering::create(['course_id' => $mk->id, 'period_id' => $periode->id, 'lecturer_id' => $this->dosen->id, 'study_program_id' => $mhs->study_program_id, 'name' => 'A', 'quota' => 40]);
        [$huruf, $bobot] = GradeScale::for($skor);
        ClassGrade::create(['class_id' => $k->id, 'student_id' => $mhs->id, 'final_score' => $skor, 'letter' => $huruf, 'points' => $bobot]);
    }

    private function proposal(): array
    {
        return ['title' => 'Sistem Informasi Akademik Terpadu', 'abstract' => 'Penelitian ini membangun sistem informasi akademik terpadu untuk kampus.'];
    }

    public function test_proposal_ta_butuh_sks_minimal(): void
    {
        config(['graduation.final_project_min_credits' => 3]);
        $this->masuk($this->mhs);
        $this->postJson('/api/v1/final-project', $this->proposal())->assertStatus(409)->assertJsonPath('error.type', 'not_eligible');
        $this->lulusSks($this->mhs);
        $this->postJson('/api/v1/final-project', $this->proposal())->assertCreated();
        $this->postJson('/api/v1/final-project', $this->proposal())->assertStatus(409);
    }

    public function test_alur_ta_sampai_yudisium_dan_status_akun(): void
    {
        config(['graduation.final_project_min_credits' => 3, 'graduation.min_credits' => 3, 'activities.min_points' => 3]);
        AdvisorAssignment::create(['student_id' => $this->mhs->id, 'lecturer_id' => $this->dosen->id]);
        $this->lulusSks($this->mhs);
        $penguji = User::factory()->create(['role' => 'dosen', 'username' => 'penguji', 'study_program_id' => $this->dosen->study_program_id]);

        $this->masuk($this->mhs);
        $this->getJson('/api/v1/graduation/mine')->assertOk()->assertJsonPath('data.requirements.eligible', false);
        $this->postJson('/api/v1/graduation')->assertStatus(409);
        $id = $this->postJson('/api/v1/final-project', $this->proposal())->assertCreated()->json('data.id');
        $this->postJson("/api/v1/final-projects/$id/notes", ['body' => 'terlalu dini'])->assertStatus(409);

        $this->masuk('stafprodi');
        $this->postJson("/api/v1/final-projects/$id/schedule", ['defense_at' => now()->addDay()->format('Y-m-d H:i'), 'defense_room' => 'R1', 'examiner_1' => $penguji->id])->assertStatus(409);
        $this->postJson("/api/v1/final-projects/$id/decision", ['decision' => 'setuju', 'supervisor_1' => $this->dosen->id, 'supervisor_2' => $this->dosen->id])->assertStatus(422);
        $this->postJson("/api/v1/final-projects/$id/decision", ['decision' => 'setuju', 'supervisor_1' => $this->dosen->id])->assertOk()->assertJsonPath('data.status', 'disetujui');

        $this->masuk($this->dosen);
        $this->assertSame([$id], collect($this->getJson('/api/v1/final-projects')->assertOk()->json('data'))->pluck('id')->all());
        $this->postJson("/api/v1/final-projects/$id/notes", ['body' => 'Perbaiki bab 2'])->assertCreated();
        $this->getJson("/api/v1/final-projects/$id")->assertOk()->assertJsonCount(1, 'data.notes');
        $this->masuk($penguji);
        $this->assertSame([], $this->getJson('/api/v1/final-projects')->assertOk()->json('data'));   // belum ditugaskan
        $this->getJson("/api/v1/final-projects/$id")->assertStatus(404);

        $this->masuk('stafprodi');
        $this->postJson("/api/v1/final-projects/$id/schedule", ['defense_at' => now()->addDay()->format('Y-m-d H:i'), 'defense_room' => 'R1', 'examiner_1' => $this->dosen->id])->assertStatus(422);   // penguji = pembimbing
        $this->postJson("/api/v1/final-projects/$id/schedule", ['defense_at' => now()->addDay()->format('Y-m-d H:i'), 'defense_room' => 'R1', 'examiner_1' => $penguji->id])->assertOk()->assertJsonPath('data.status', 'sidang_terjadwal');
        $this->postJson("/api/v1/final-projects/$id/result", ['score' => 80])->assertStatus(409);   // sidang belum berlangsung

        $this->masuk($penguji);
        $this->getJson("/api/v1/final-projects/$id")->assertOk();
        $this->postJson("/api/v1/final-projects/$id/notes", ['body' => 'x catatan'])->assertStatus(403);   // penguji bukan pembimbing

        DB::table('final_projects')->where('id', $id)->update(['defense_at' => now()->subHour()]);
        $this->masuk('stafprodi');
        $this->postJson("/api/v1/final-projects/$id/result", ['score' => 30])->assertOk()->assertJsonPath('data.status', 'tidak_lulus');
        $this->postJson("/api/v1/final-projects/$id/schedule", ['defense_at' => now()->addDay()->format('Y-m-d H:i'), 'defense_room' => 'R2', 'examiner_1' => $penguji->id])->assertOk();
        DB::table('final_projects')->where('id', $id)->update(['defense_at' => now()->subHour()]);
        $this->postJson("/api/v1/final-projects/$id/result", ['score' => 88])->assertOk()->assertJsonPath('data.status', 'lulus')->assertJsonPath('data.finalLetter', 'A');

        // poin aktivitas
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/graduation/mine')->assertJsonPath('data.requirements.eligible', false);   // poin kurang
        $a = $this->postJson('/api/v1/activities', $this->aktivitas())->assertCreated()->json('data.id');
        $this->bukti($a);
        $this->masuk('stafpka');
        $this->postJson("/api/v1/activities/$a/decision", ['decision' => 'setuju'])->assertOk();

        $this->masuk($this->mhs);
        $this->getJson('/api/v1/graduation/mine')->assertJsonPath('data.requirements.eligible', true);
        $gid = $this->postJson('/api/v1/graduation')->assertCreated()->json('data.id');
        $this->postJson('/api/v1/graduation')->assertStatus(409);

        foreach (['stafprodi', 'dekan', 'dosen01', 'admin'] as $u) {
            $this->masuk($u);
            $this->postJson("/api/v1/graduation/$gid/decision", ['decision' => 'setuju'])->assertStatus(403);
        }
        $this->masuk('stafakademik');
        $this->postJson("/api/v1/graduation/$gid/decision", ['decision' => 'tolak'])->assertStatus(422);
        $this->postJson("/api/v1/graduation/$gid/decision", ['decision' => 'setuju'])->assertOk()->assertJsonPath('data.status', 'disetujui');
        $this->assertSame('nonaktif', $this->mhs->fresh()->status);
        $this->assertSame(0, AdvisorAssignment::where('student_id', $this->mhs->id)->whereNull('ended_at')->count());
        $this->postJson("/api/v1/graduation/$gid/decision", ['decision' => 'tolak', 'note' => 'x'])->assertStatus(409);
    }

    public function test_yudisium_dicek_ulang_saat_diputuskan(): void
    {
        config(['graduation.min_credits' => 3, 'graduation.final_project_min_credits' => 3, 'activities.min_points' => 0]);
        $this->lulusSks($this->mhs);
        $this->masuk($this->mhs);
        $this->postJson('/api/v1/final-project', $this->proposal())->assertCreated();
        DB::table('final_projects')->update(['status' => 'lulus']);
        $gid = $this->postJson('/api/v1/graduation')->assertCreated()->json('data.id');
        DB::table('final_projects')->update(['status' => 'tidak_lulus']);   // data berubah sesudah pengajuan
        $this->masuk('stafakademik');
        $this->postJson("/api/v1/graduation/$gid/decision", ['decision' => 'setuju'])->assertStatus(409)->assertJsonPath('error.type', 'not_eligible');
        $this->assertSame('aktif', $this->mhs->fresh()->status);
    }

    public function test_butuh_login(): void
    {
        foreach (['/biodata/mine', '/activities/mine', '/skpi/mine', '/support-activities/mine', '/final-project/mine', '/final-projects', '/graduation/mine', '/graduation'] as $p) {
            $this->getJson("/api/v1$p")->assertStatus(401);
        }
    }
}
