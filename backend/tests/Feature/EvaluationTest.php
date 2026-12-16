<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\AuditLog;
use App\Models\ClassGrade;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\EvaluationResponse;
use App\Models\Krs;
use App\Models\StudyProgram;
use App\Models\User;
use App\Support\Transcript;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Kuesioner EDOM dan penahanan nilai di KHS (E-01, I-01, T-01, R-02). */
#[Group('stride')]
class EvaluationTest extends TestCase
{
    use RefreshDatabase;

    private AcademicPeriod $period;

    private User $dosen;

    private User $mhs;

    private ClassOffering $kelas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->period = AcademicPeriod::create(['academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif']);
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        $this->kelas = $this->buatKelas('TI101', 4);
        $this->nilai($this->mhs, $this->kelas, 80, 'B', 3.0);
        $this->ikutKrs($this->mhs, $this->kelas);
    }

    private function ikutKrs(User $m, ClassOffering $k, string $status = 'disetujui'): void
    {
        $krs = Krs::firstOrCreate(['student_id' => $m->id, 'period_id' => $k->period_id], ['status' => $status]);
        $krs->update(['status' => $status]);
        DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $k->id]);
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function buatKelas(string $kode, int $sks, ?User $dosen = null, ?StudyProgram $prodi = null): ClassOffering
    {
        $prodi ??= StudyProgram::where('code', 'TI')->firstOrFail();
        $mk = Course::create(['code' => $kode, 'name' => 'MK '.$kode, 'credits' => $sks, 'study_program_id' => $prodi->id]);

        return ClassOffering::create(['course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => ($dosen ?? $this->dosen)->id, 'study_program_id' => $prodi->id, 'name' => 'A', 'quota' => 40]);
    }

    private function nilai(User $m, ClassOffering $k, float $skor, string $huruf, float $bobot): void
    {
        ClassGrade::create(['class_id' => $k->id, 'student_id' => $m->id, 'final_score' => $skor, 'letter' => $huruf, 'points' => $bobot]);
    }

    private function jawab(int $v = 4): array
    {
        return ['answers' => array_map(fn () => $v, config('edom.questions')), 'comment' => 'Mantap'];
    }

    public function test_butuh_login_dan_peran(): void
    {
        $this->getJson('/api/v1/evaluations/mine')->assertStatus(401);
        $this->postJson('/api/v1/evaluations/'.$this->kelas->id, $this->jawab())->assertStatus(401);
        foreach (['dosen01', 'stafakademik', 'dekan', 'admin'] as $u) {
            $this->masuk($u);
            $this->getJson('/api/v1/evaluations/mine')->assertStatus(403);
            $this->postJson('/api/v1/evaluations/'.$this->kelas->id, $this->jawab())->assertStatus(403);
        }
        foreach (['mahasiswa01', 'stafkeuangan'] as $u) {
            $this->masuk($u);
            $this->getJson('/api/v1/class-offerings/'.$this->kelas->id.'/evaluation')->assertStatus($u === 'stafkeuangan' ? 403 : 403);
        }
    }

    public function test_t01_nilai_tertahan_sampai_kuesioner_kelas_itu_diisi(): void
    {
        $k2 = $this->buatKelas('TI102', 2);
        $this->nilai($this->mhs, $k2, 90, 'A', 4.0);
        $this->ikutKrs($this->mhs, $k2);

        $this->masuk($this->mhs);
        $res = $this->getJson('/api/v1/grades/mine')->assertOk()->assertJsonPath('data.gpa', null)->assertJsonPath('data.gpaPartial', true)->assertJsonCount(0, 'data.transcript')->assertJsonCount(2, 'data.pendingEvaluations');
        $this->assertSame(0, $res->json('data.passedCredits'));
        $this->assertStringNotContainsString('"letter"', $res->getContent());
        $this->getJson('/api/v1/evaluations/mine')->assertOk()->assertJsonPath('data.items.0.gradeWithheld', true);

        $this->postJson('/api/v1/evaluations/'.$this->kelas->id, $this->jawab())->assertCreated();
        $res = $this->getJson('/api/v1/grades/mine')->assertOk()->assertJsonPath('data.gpa', 3)->assertJsonPath('data.gpaPartial', true)->assertJsonCount(1, 'data.transcript')->assertJsonCount(1, 'data.pendingEvaluations');
        $this->assertSame('TI101', $res->json('data.transcript.0.courseCode'));
        $this->assertSame('TI102', $res->json('data.pendingEvaluations.0.courseCode'));

        $this->postJson('/api/v1/evaluations/'.$k2->id, $this->jawab(5))->assertCreated();
        $this->getJson('/api/v1/grades/mine')->assertOk()->assertJsonPath('data.gpaPartial', false)->assertJsonCount(2, 'data.transcript')->assertJsonPath('data.gpa', 3.33);
    }

    public function test_peninjau_tetap_melihat_nilai_walau_mahasiswa_belum_mengisi(): void
    {
        $this->masuk('stafakademik');
        $res = $this->getJson('/api/v1/students/'.$this->mhs->id.'/transcript')->assertOk()->assertJsonPath('data.gpa', 3)->assertJsonCount(1, 'data.transcript');
        $this->assertArrayNotHasKey('pendingEvaluations', $res->json('data'));
    }

    public function test_aturan_krs_tetap_memakai_semua_nilai_walau_tertahan(): void
    {
        $this->assertSame(3.0, Transcript::gpa($this->mhs->id));
        $this->assertNull(Transcript::visibleGpa($this->mhs));
    }

    public function test_pengisian_divalidasi_sekali_saja_dan_hanya_kelas_sendiri(): void
    {
        $this->masuk($this->mhs);
        $url = '/api/v1/evaluations/'.$this->kelas->id;
        $this->postJson($url, [])->assertStatus(422);
        $this->postJson($url, ['answers' => ['materi' => 5]])->assertStatus(422);
        foreach ([0, 6, 'a', 2.5] as $bad) {
            $a = $this->jawab()['answers'];
            $a['materi'] = $bad;
            $this->postJson($url, ['answers' => $a])->assertStatus(422);
        }
        $this->postJson($url, ['answers' => $this->jawab()['answers'], 'comment' => str_repeat('x', 1001)])->assertStatus(422);
        $this->assertSame(0, EvaluationResponse::count());

        $this->postJson($url, $this->jawab() + ['student_id' => 'x'])->assertCreated();
        $this->postJson($url, $this->jawab(1))->assertStatus(409)->assertJsonPath('error.type', 'already_submitted');
        $this->assertSame(1, EvaluationResponse::count());
        $this->assertSame($this->mhs->id, EvaluationResponse::first()->student_id);

        $asing = $this->buatKelas('TI999', 3);   // tidak diikuti mahasiswa ini
        $this->postJson('/api/v1/evaluations/'.$asing->id, $this->jawab())->assertStatus(404);
        $this->postJson('/api/v1/evaluations/01HZZZZZZZZZZZZZZZZZZZZZZZ', $this->jawab())->assertStatus(404);
    }

    public function test_kelas_krs_disetujui_boleh_dievaluasi_sebelum_nilai_terbit(): void
    {
        $berjalan = $this->buatKelas('TI103', 3);
        $this->ikutKrs($this->mhs, $berjalan);
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/evaluations/mine')->assertOk()->assertJsonCount(2, 'data.items');
        $this->postJson('/api/v1/evaluations/'.$berjalan->id, $this->jawab())->assertCreated();
    }

    public function test_audit_tidak_memuat_jawaban(): void
    {
        $this->masuk($this->mhs);
        $this->postJson('/api/v1/evaluations/'.$this->kelas->id, $this->jawab(2))->assertCreated();
        $log = AuditLog::where('action', 'evaluation.submit')->firstOrFail();
        $this->assertNull($log->new_values);
        $this->assertStringNotContainsString('Mantap', json_encode($log->toArray()));
    }

    private function banyakMahasiswa(int $n): void
    {
        for ($i = 1; $i <= $n; $i++) {
            $m = User::factory()->create(['role' => 'mahasiswa', 'username' => "m-edom-$i"]);
            $this->nilai($m, $this->kelas, 70, 'B', 3.0);
            EvaluationResponse::create(['student_id' => $m->id, 'class_id' => $this->kelas->id, 'answers' => array_map(fn () => $i % 2 === 0 ? 4 : 5, config('edom.questions')), 'comment' => "Komentar $i"]);
        }
    }

    public function test_i01_hasil_disembunyikan_di_bawah_batas_anonimitas(): void
    {
        $this->banyakMahasiswa(2);
        $this->masuk($this->dosen);
        $res = $this->getJson('/api/v1/class-offerings/'.$this->kelas->id.'/evaluation')->assertOk()->assertJsonPath('data.respondents', 2)->assertJsonPath('data.shown', false)->assertJsonPath('data.comments', []);
        $this->assertNull($res->json('data.questions.0.average'));
    }

    public function test_hasil_agregat_tanpa_identitas_untuk_yang_berhak(): void
    {
        $this->banyakMahasiswa(4);   // 5,4,5,4 => 4.5
        $this->masuk($this->dosen);
        $res = $this->getJson('/api/v1/class-offerings/'.$this->kelas->id.'/evaluation')->assertOk()->assertJsonPath('data.shown', true)->assertJsonPath('data.questions.0.average', 4.5);
        $this->assertCount(4, $res->json('data.comments'));
        $this->assertStringNotContainsString('m-edom', $res->getContent());
        $this->assertStringNotContainsString('student', $res->getContent());
        foreach (['pimpinan', 'dekan', 'stafakademik', 'admin', 'stafprodi'] as $u) {
            $this->masuk($u);
            $this->getJson('/api/v1/class-offerings/'.$this->kelas->id.'/evaluation')->assertOk()->assertJsonPath('data.respondents', 4);
        }
    }

    public function test_e01_dosen_lain_dan_staf_prodi_lain_tidak_melihat_hasil(): void
    {
        $lain = User::factory()->create(['role' => 'dosen', 'username' => 'dosen-lain']);
        $this->masuk($lain);
        $this->getJson('/api/v1/class-offerings/'.$this->kelas->id.'/evaluation')->assertStatus(404);
        $this->masuk('stafprodi');
        $si = StudyProgram::where('code', 'SI')->firstOrFail();
        $kelasSi = $this->buatKelas('SI101', 3, $this->dosen, $si);
        $this->getJson('/api/v1/class-offerings/'.$kelasSi->id.'/evaluation')->assertStatus(404);
    }

    public function test_krs_belum_disetujui_tidak_bisa_membuka_atau_mengisi_edom(): void
    {
        $url = '/api/v1/evaluations/'.$this->kelas->id;
        $this->masuk($this->mhs);
        foreach (['draf', 'diajukan', 'disetujui_pa', 'ditolak'] as $status) {
            Krs::where('student_id', $this->mhs->id)->update(['status' => $status]);
            $this->getJson('/api/v1/evaluations/mine')->assertOk()->assertJsonPath('data.krsStatus', $status)->assertJsonCount(0, 'data.items');
            $this->postJson($url, $this->jawab())->assertStatus(409)->assertJsonPath('error.type', 'krs_not_approved');
        }
        $this->assertSame(0, EvaluationResponse::count());
    }

    public function test_hanya_kelas_krs_periode_aktif_nilai_periode_lalu_tidak_tertahan(): void
    {
        $lalu = AcademicPeriod::create(['academic_year' => '2025/2026', 'semester' => 'genap', 'status' => 'selesai']);
        $lama = $this->buatKelas('TI090', 2);
        $lama->update(['period_id' => $lalu->id]);
        $this->nilai($this->mhs, $lama, 90, 'A', 4.0);
        $this->ikutKrs($this->mhs, $lama);

        $this->masuk($this->mhs);
        $this->getJson('/api/v1/evaluations/mine')->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.courseCode', 'TI101');
        $this->postJson('/api/v1/evaluations/'.$lama->id, $this->jawab())->assertStatus(404);
        $res = $this->getJson('/api/v1/grades/mine')->assertOk()->assertJsonCount(1, 'data.transcript')->assertJsonCount(1, 'data.pendingEvaluations');
        $this->assertSame('TI090', $res->json('data.transcript.0.courseCode'));
    }

    public function test_tanpa_periode_aktif_tidak_ada_kewajiban_edom(): void
    {
        $this->period->update(['status' => 'selesai']);
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/evaluations/mine')->assertOk()->assertJsonPath('data.krsStatus', null)->assertJsonCount(0, 'data.items');
        $this->getJson('/api/v1/grades/mine')->assertOk()->assertJsonPath('data.gpaPartial', false)->assertJsonCount(1, 'data.transcript');
    }

    public function test_pertanyaan_dikirim_sebagai_daftar_bukan_objek(): void
    {
        $this->masuk($this->mhs);
        $questions = $this->getJson('/api/v1/evaluations/mine')->assertOk()->json('data.questions');
        $this->assertTrue(array_is_list($questions), 'frontend memakai questions.map()');
        $this->assertSame(array_keys(config('edom.questions')), array_column($questions, 'key'));
        $this->assertSame(array_values(config('edom.questions')), array_column($questions, 'text'));
    }
}
