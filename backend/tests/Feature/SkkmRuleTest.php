<?php

namespace Tests\Feature;

use App\Http\Controllers\GraduationController;
use App\Models\AcademicPeriod;
use App\Models\AuditLog;
use App\Models\ClassGrade;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\SkkmRule;
use App\Models\StudentActivity;
use App\Models\StudyProgram;
use App\Models\User;
use App\Support\GradeScale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Aturan minimal poin SKKM per angkatan dan prodi, dipakai syarat tugas akhir dan yudisium (v1.74.0). */
#[Group('stride')]
class SkkmRuleTest extends TestCase
{
    use RefreshDatabase;

    private User $mhs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function aturan(?int $angkatan, ?string $prodiKode, int $poin): SkkmRule
    {
        return SkkmRule::create([
            'entry_year' => $angkatan, 'min_points' => $poin,
            'study_program_id' => $prodiKode ? StudyProgram::where('code', $prodiKode)->value('id') : null,
        ]);
    }

    private function poin(User $mhs, int $poin, string $kategori = 'lomba'): void
    {
        StudentActivity::create([
            'student_id' => $mhs->id, 'category' => $kategori, 'title' => 'Kegiatan '.Str::random(6), 'level' => 'kampus', 'role_name' => 'Peserta',
            'activity_date' => '2026-01-10', 'points' => $poin, 'status' => 'disetujui', 'decided_by' => User::where('username', 'stafakademik')->value('id'), 'decided_at' => now(),
        ]);
    }

    private function lulusSks(User $mhs): void
    {
        $dosen = User::where('username', 'dosen01')->firstOrFail();
        $periode = AcademicPeriod::create(['academic_year' => '2025/2026', 'semester' => 'ganjil', 'status' => 'selesai', 'krs_open_at' => now()->subYear(), 'krs_close_at' => now()->subYear()->addDay()]);
        $mk = Course::create(['code' => 'ZZ'.random_int(100, 999), 'name' => 'MK', 'credits' => 3, 'study_program_id' => $mhs->study_program_id]);
        $kelas = ClassOffering::create(['course_id' => $mk->id, 'period_id' => $periode->id, 'lecturer_id' => $dosen->id, 'study_program_id' => $mhs->study_program_id, 'name' => 'A', 'quota' => 40]);
        [$huruf, $bobot] = GradeScale::for(85);
        ClassGrade::create(['class_id' => $kelas->id, 'student_id' => $mhs->id, 'final_score' => 85, 'letter' => $huruf, 'points' => $bobot]);
    }

    private function proposal(): array
    {
        return ['title' => 'Sistem Informasi Akademik Terpadu', 'abstract' => 'Penelitian ini membangun sistem informasi akademik terpadu untuk kampus.'];
    }

    public function test_staf_pka_mengatur_aturan_dengan_alasan_wajib_dan_audit(): void
    {
        $this->masuk('stafpka');
        $this->postJson('/api/v1/skkm/rules', ['minPoints' => 80])->assertStatus(422);   // alasan wajib
        $this->postJson('/api/v1/skkm/rules', ['minPoints' => 5000, 'reason' => 'Aturan awal'])->assertStatus(422);
        $this->postJson('/api/v1/skkm/rules', ['minPoints' => 80, 'entryYear' => 1990, 'reason' => 'Aturan awal'])->assertStatus(422);
        $this->postJson('/api/v1/skkm/rules', ['minPoints' => 80, 'studyProgramId' => 'tidak-ada', 'reason' => 'Aturan awal'])->assertStatus(422);

        $this->postJson('/api/v1/skkm/rules', ['minPoints' => 80, 'reason' => 'Aturan awal'])->assertCreated()->assertJsonPath('data.scope', 'Default (semua angkatan dan prodi)');
        $this->postJson('/api/v1/skkm/rules', ['minPoints' => 90, 'reason' => 'Dobel'])->assertStatus(409)->assertJsonPath('error.type', 'already_exists');
        $id = $this->postJson('/api/v1/skkm/rules', ['minPoints' => 100, 'entryYear' => 2026, 'reason' => 'Angkatan baru lebih tinggi'])->assertCreated()->assertJsonPath('data.scope', 'Angkatan 2026')->json('data.id');
        $this->postJson('/api/v1/skkm/rules', ['minPoints' => 70, 'entryYear' => 2026, 'studyProgramId' => StudyProgram::where('code', 'SI')->value('id'), 'reason' => 'Khusus SI'])->assertCreated();

        $this->patchJson("/api/v1/skkm/rules/$id", ['minPoints' => 95])->assertStatus(422);
        $this->patchJson("/api/v1/skkm/rules/$id", ['minPoints' => 95, 'reason' => 'Disesuaikan'])->assertOk()->assertJsonPath('data.minPoints', 95);
        $this->assertSame('Disesuaikan', AuditLog::where('action', 'skkm.rule_update')->value('reason'));
        $this->assertSame(1, AuditLog::where('action', 'skkm.rule_create')->where('reason', 'Aturan awal')->count());

        $res = $this->getJson('/api/v1/skkm/rules')->assertOk();
        $this->assertSame(0, (int) $res->json('data.fallbackMinPoints'));   // env tes
        $this->assertSame(['Default (semua angkatan dan prodi)', 'Angkatan 2026', 'Angkatan 2026, prodi SI'], array_column($res->json('data.items'), 'scope'));

        $this->deleteJson("/api/v1/skkm/rules/$id")->assertStatus(422);
        $this->deleteJson("/api/v1/skkm/rules/$id", ['reason' => 'Tidak dipakai'])->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'skkm.rule_delete')->count());
        $this->assertSame(2, SkkmRule::count());
        $this->deleteJson("/api/v1/skkm/rules/$id", ['reason' => 'Tidak dipakai'])->assertStatus(404);
    }

    public function test_role_lain_hanya_membaca_atau_tidak_bisa_sama_sekali(): void
    {
        $this->aturan(null, null, 80);
        foreach (['stafakademik', 'stafprodi', 'admin'] as $u) {
            $this->masuk($u);
            $this->getJson('/api/v1/skkm/rules')->assertOk();
            $this->postJson('/api/v1/skkm/rules', ['minPoints' => 10, 'entryYear' => 2025, 'reason' => 'Coba'])->assertStatus(403);
        }
        foreach (['mahasiswa01', 'dosen01', 'pimpinan', 'dekan', 'stafkeuangan'] as $u) {
            $this->masuk($u);
            $this->getJson('/api/v1/skkm/rules')->assertStatus(403);
            $this->postJson('/api/v1/skkm/rules', ['minPoints' => 10, 'reason' => 'Coba'])->assertStatus(403);
        }
        $id = SkkmRule::value('id');
        $this->patchJson("/api/v1/skkm/rules/$id", ['minPoints' => 1, 'reason' => 'Coba'])->assertStatus(403);
        $this->deleteJson("/api/v1/skkm/rules/$id", ['reason' => 'Coba'])->assertStatus(403);
        $this->assertSame(1, SkkmRule::count());
        $this->assertSame(80, SkkmRule::value('min_points'));
    }

    public function test_aturan_paling_spesifik_yang_dipakai(): void
    {
        $this->assertSame(7, SkkmRule::minFor($this->mhs, 7));   // belum ada aturan: cadangan

        $this->aturan(null, null, 50);
        $this->aturan(2024, null, 80);
        $this->aturan(null, 'TI', 60);
        $this->aturan(2024, 'TI', 90);
        $this->aturan(2026, null, 100);

        $ti = StudyProgram::where('code', 'TI')->value('id');
        $si = StudyProgram::where('code', 'SI')->value('id');
        $cek = fn (?int $angkatan, ?string $prodiId) => SkkmRule::minFor((new User)->forceFill(['entry_year' => $angkatan, 'study_program_id' => $prodiId]), 7);

        $this->assertSame(90, $cek(2024, $ti));    // angkatan + prodi
        $this->assertSame(80, $cek(2024, $si));    // angkatan saja
        $this->assertSame(60, $cek(2025, $ti));    // prodi saja menang atas default
        $this->assertSame(50, $cek(2025, $si));    // default
        $this->assertSame(100, $cek(2026, $si));   // angkatan lain bisa lebih tinggi
        $this->assertSame(100, $cek(2026, $ti));   // angkatan menang atas prodi saja
        $this->assertSame(60, $cek(null, $ti));    // angkatan belum diisi: hanya aturan tanpa angkatan
        $this->assertSame(50, $cek(null, null));
    }

    public function test_proposal_ta_butuh_poin_skkm_sesuai_angkatan(): void
    {
        config(['graduation.final_project_min_credits' => 3]);
        $this->mhs->update(['entry_year' => 2024]);
        $this->aturan(null, null, 5);
        $this->aturan(2026, null, 10);
        $this->lulusSks($this->mhs);

        $this->masuk($this->mhs);
        $this->getJson('/api/v1/final-project/mine')->assertOk()->assertJsonPath('data.minPoints', 5)->assertJsonPath('data.points', 0);
        $this->postJson('/api/v1/final-project', $this->proposal())->assertStatus(409)->assertJsonPath('error.type', 'skkm_not_enough');

        $this->poin($this->mhs, 3);
        $res = $this->postJson('/api/v1/final-project', $this->proposal())->assertStatus(409)->assertJsonPath('error.type', 'skkm_not_enough');
        $this->assertStringContainsString('kurang 2', $res->json('error.message'));

        $this->poin($this->mhs, 3);   // total 6 cukup untuk angkatan 2024 (minimal 5)
        $this->postJson('/api/v1/final-project', $this->proposal())->assertCreated();
    }

    public function test_angkatan_dengan_minimal_lebih_tinggi_ditolak_walau_poin_sama(): void
    {
        config(['graduation.final_project_min_credits' => 3]);
        $this->mhs->update(['entry_year' => 2026]);
        $this->aturan(null, null, 5);
        $rule = $this->aturan(2026, null, 10);
        $this->lulusSks($this->mhs);
        $this->poin($this->mhs, 6);

        $this->masuk($this->mhs);
        $this->postJson('/api/v1/final-project', $this->proposal())->assertStatus(409)->assertJsonPath('error.type', 'skkm_not_enough');
        $rule->update(['min_points' => 6]);   // Staf PKA menurunkan aturan angkatan 2026
        $this->postJson('/api/v1/final-project', $this->proposal())->assertCreated();
    }

    public function test_sks_diperiksa_sebelum_poin_skkm(): void
    {
        config(['graduation.final_project_min_credits' => 3]);
        $this->aturan(null, null, 5);
        $this->masuk($this->mhs);
        $this->postJson('/api/v1/final-project', $this->proposal())->assertStatus(409)->assertJsonPath('error.type', 'not_eligible');
    }

    public function test_yudisium_dan_aktivitas_mengikuti_aturan_angkatan(): void
    {
        config(['activities.min_points' => 1]);
        $this->mhs->update(['entry_year' => 2025]);
        $this->aturan(null, null, 5);
        $this->poin($this->mhs, 3);

        $poin = fn () => collect(GraduationController::requirements($this->mhs->fresh())['checks'])->firstWhere('key', 'points');
        $this->assertFalse($poin()['ok']);
        $this->assertSame('Poin SKKM minimal 5', $poin()['label']);

        $this->masuk($this->mhs);
        $this->getJson('/api/v1/activities/mine')->assertOk()->assertJsonPath('data.minPoints', 5)->assertJsonPath('data.totalPoints', 3);

        $this->poin($this->mhs, 2);
        $this->assertTrue($poin()['ok']);
        $this->aturan(2025, null, 8);   // aturan angkatan lebih spesifik daripada default
        $this->assertFalse($poin()['ok']);
        $this->assertSame('Poin SKKM minimal 8', $poin()['label']);
    }

    public function test_kategori_wajib_hanya_pemberitahuan_dan_tidak_memblokir(): void
    {
        config(['graduation.final_project_min_credits' => 3]);
        $this->aturan(null, null, 5);
        $this->lulusSks($this->mhs);
        $this->poin($this->mhs, 6);   // kategori lomba saja, organisasi dan publikasi belum

        $this->masuk($this->mhs);
        $res = $this->getJson('/api/v1/activities/mine')->assertOk();
        $this->assertSame(['organisasi', 'publikasi'], array_column($res->json('data.requiredCategories'), 'category'));
        $this->assertSame([false, false], array_column($res->json('data.requiredCategories'), 'done'));

        $this->poin($this->mhs, 2, 'organisasi');
        $this->assertSame([true, false], array_column($this->getJson('/api/v1/activities/mine')->json('data.requiredCategories'), 'done'));

        $this->postJson('/api/v1/final-project', $this->proposal())->assertCreated();   // kategori wajib tidak menahan tugas akhir
    }

    public function test_tanpa_aturan_memakai_cadangan_konfigurasi(): void
    {
        config(['graduation.final_project_min_credits' => 3, 'skkm.default_min_points' => 4]);
        $this->lulusSks($this->mhs);
        $this->masuk($this->mhs);
        $this->postJson('/api/v1/final-project', $this->proposal())->assertStatus(409)->assertJsonPath('error.type', 'skkm_not_enough');
        $this->poin($this->mhs, 4);
        $this->postJson('/api/v1/final-project', $this->proposal())->assertCreated();
    }
}
