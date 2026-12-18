<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\AdvisorAssignment;
use App\Models\AuditLog;
use App\Models\ClassGrade;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\GradeComponent;
use App\Models\GradeScore;
use App\Models\Krs;
use App\Models\StudyProgram;
use App\Models\User;
use App\Support\GradeScale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Ekspor CSV nilai: rekap kelas, KHS saya, dan KHS satu mahasiswa. */
class GradeExportTest extends TestCase
{
    use RefreshDatabase;

    private StudyProgram $ti;

    private StudyProgram $si;

    private AcademicPeriod $period;

    private User $dosen;

    private User $m1;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $this->si = StudyProgram::where('code', 'SI')->firstOrFail();
        $this->period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->m1 = User::where('username', 'mahasiswa01')->firstOrFail();
        AdvisorAssignment::create(['student_id' => $this->m1->id, 'lecturer_id' => $this->dosen->id]);
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function akun(Role $role, ?StudyProgram $prodi, string $username): User
    {
        return User::factory()->create(['role' => $role, 'username' => $username, 'study_program_id' => $prodi?->id]);
    }

    private function kelas(?StudyProgram $prodi = null): ClassOffering
    {
        $prodi ??= $this->ti;
        $mk = Course::create(['code' => 'X'.(++$this->seq), 'name' => 'MK X'.$this->seq, 'credits' => 3, 'study_program_id' => $prodi->id]);

        return ClassOffering::create([
            'course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => $this->dosen->id,
            'study_program_id' => $prodi->id, 'name' => 'K'.$this->seq, 'quota' => 40,
        ]);
    }

    /** Kelas UTS 40 dan UAS 60 dengan mahasiswa01 (80 dan 89, akhir 85,4) dan satu mahasiswa lain (50 dan 60, akhir 56). */
    private function kelasBernilai(): ClassOffering
    {
        $k = $this->kelas();
        $m2 = $this->akun(Role::Mahasiswa, $this->ti, 'mhs-ekspor');
        $c = [];
        foreach ([['UTS', 40], ['UAS', 60]] as $i => [$nama, $bobot]) {
            $c[$nama] = GradeComponent::create(['class_id' => $k->id, 'name' => $nama, 'weight' => $bobot, 'position' => $i])->id;
        }
        foreach ([[$this->m1, 80, 89], [$m2, 50, 60]] as [$mhs, $uts, $uas]) {
            $krs = Krs::firstOrCreate(['student_id' => $mhs->id, 'period_id' => $k->period_id], ['status' => 'disetujui']);
            DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $k->id]);
            GradeScore::create(['component_id' => $c['UTS'], 'student_id' => $mhs->id, 'score' => $uts]);
            GradeScore::create(['component_id' => $c['UAS'], 'student_id' => $mhs->id, 'score' => $uas]);
        }

        return $k;
    }

    private function nilaiTerkunci(User $mhs, float $skor): ClassOffering
    {
        $k = $this->kelas();
        $k->forceFill(['grades_locked_at' => now(), 'grades_locked_by' => $this->dosen->id])->save();
        [$huruf, $bobot] = GradeScale::for($skor);
        ClassGrade::create(['class_id' => $k->id, 'student_id' => $mhs->id, 'final_score' => $skor, 'letter' => $huruf, 'points' => $bobot]);
        DB::table('evaluation_responses')->insertOrIgnore(['id' => (string) Str::ulid(), 'student_id' => $mhs->id, 'class_id' => $k->id, 'answers' => json_encode(['materi' => 5])]);

        return $k;
    }

    public function test_ekspor_butuh_login(): void
    {
        $this->app['auth']->forgetGuards();
        $k = $this->kelas();

        $this->getJson("/api/v1/class-offerings/{$k->id}/grades/export")->assertStatus(401);
        $this->getJson('/api/v1/grades/mine/export')->assertStatus(401);
        $this->getJson("/api/v1/students/{$this->m1->id}/transcript/export")->assertStatus(401);
    }

    public function test_izin_ekspor_sesuai_peran(): void
    {
        $k = $this->kelas();
        // [username, rekap kelas, KHS saya, KHS mahasiswa]
        $matriks = [
            'admin' => ['admin', 200, 403, 200],
            'stafakademik' => ['stafakademik', 200, 403, 200],
            'stafprodi' => ['stafprodi', 200, 403, 200],
            'pimpinan' => ['pimpinan', 403, 403, 403],
            'dosen01' => ['dosen01', 200, 403, 200],
            'mahasiswa01' => ['mahasiswa01', 403, 200, 403],
        ];
        foreach ($matriks as [$u, $kelas, $mine, $mhs]) {
            $this->masuk($u);
            $this->get("/api/v1/class-offerings/{$k->id}/grades/export")->assertStatus($kelas);
            $this->get('/api/v1/grades/mine/export')->assertStatus($mine);
            $this->get("/api/v1/students/{$this->m1->id}/transcript/export")->assertStatus($mhs);
        }
    }

    public function test_rekap_kelas_csv_berisi_komponen_nilai_dan_status_pratinjau(): void
    {
        $k = $this->kelasBernilai();
        $this->masuk($this->dosen);

        $res = $this->get("/api/v1/class-offerings/{$k->id}/grades/export")->assertOk();
        $res->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('attachment; filename="rekap-', $res->headers->get('Content-Disposition'));
        $csv = $res->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBFNIM;Nama;UTS;UAS;Nilai akhir;Huruf;Bobot;Status\r\n", $csv);
        $this->assertStringContainsString(';80;89;85,4;', $csv);
        $this->assertStringContainsString(';50;60;56;', $csv);
        $this->assertStringContainsString(';Pratinjau', $csv);
        $this->assertSame(1, AuditLog::where('action', 'grade.export')->where('object_id', $k->id)->count());
    }

    public function test_rekap_kelas_terkunci_berstatus_final(): void
    {
        $k = $this->kelasBernilai();
        $this->masuk($this->dosen);
        $this->postJson("/api/v1/class-offerings/{$k->id}/grades/lock")->assertOk();

        $csv = $this->get("/api/v1/class-offerings/{$k->id}/grades/export")->assertOk()->getContent();

        $this->assertStringContainsString(';Final', $csv);
        $this->assertStringNotContainsString('Pratinjau', $csv);
    }

    public function test_rekap_kelas_di_luar_cakupan_dijawab_404(): void
    {
        $milikTi = $this->kelas();
        $milikSi = $this->kelas($this->si);

        $this->masuk($this->akun(Role::Dosen, $this->ti, 'dosen-lain'));
        $this->get("/api/v1/class-offerings/{$milikTi->id}/grades/export")->assertStatus(404);

        $this->masuk('stafprodi'); // TI
        $this->get("/api/v1/class-offerings/{$milikTi->id}/grades/export")->assertOk();
        $this->get("/api/v1/class-offerings/{$milikSi->id}/grades/export")->assertStatus(404);
        $this->masuk('stafakademik');
        $this->get("/api/v1/class-offerings/{$milikSi->id}/grades/export")->assertOk();
    }

    public function test_khs_saya_csv_berisi_nilai_terkunci(): void
    {
        $k = $this->nilaiTerkunci($this->m1, 85.5);
        [$huruf, $bobot] = GradeScale::for(85.5);
        $this->masuk($this->m1);

        $res = $this->get('/api/v1/grades/mine/export')->assertOk();
        $csv = $res->getContent();

        $this->assertStringStartsWith("\xEF\xBB\xBFPeriode;Kode;Mata kuliah;Kelas;SKS;Nilai;Huruf;Bobot;IPS;IPK kumulatif\r\n", $csv);
        $this->assertStringContainsString('2026/2027 ganjil;'.$k->course->code.';', $csv);
        $this->assertStringContainsString(';3;85,5;'.$huruf.';'.str_replace('.', ',', (string) $bobot).';', $csv);
        $this->assertSame(0, AuditLog::where('action', 'grade.export')->count()); // data sendiri tidak diaudit
    }

    public function test_khs_saya_kosong_hanya_berisi_judul_kolom(): void
    {
        $this->masuk($this->m1);

        $csv = $this->get('/api/v1/grades/mine/export')->assertOk()->getContent();

        $this->assertCount(1, array_filter(explode("\r\n", $csv)));
    }

    public function test_khs_saya_tidak_memuat_nilai_mahasiswa_lain(): void
    {
        $lain = $this->akun(Role::Mahasiswa, $this->ti, 'mhs-lain');
        $this->nilaiTerkunci($lain, 90);
        $this->masuk($this->m1);

        $csv = $this->get('/api/v1/grades/mine/export')->assertOk()->getContent();

        $this->assertStringNotContainsString(';90;', $csv);
    }

    public function test_khs_mahasiswa_untuk_peninjau_berhak_dan_tercatat_di_audit(): void
    {
        $this->nilaiTerkunci($this->m1, 70);

        $this->masuk($this->dosen); // Dosen PA
        $this->get("/api/v1/students/{$this->m1->id}/transcript/export")->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $log = AuditLog::where('action', 'grade.export')->where('object_id', $this->m1->id)->sole();
        $this->assertSame('khs', $log->new_values['kind']);

        $this->masuk('stafprodi'); // TI
        $this->get("/api/v1/students/{$this->m1->id}/transcript/export")->assertOk();
    }

    public function test_khs_mahasiswa_di_luar_cakupan_dijawab_404(): void
    {
        $this->masuk($this->akun(Role::Dosen, $this->ti, 'dosen-bukan-pa'));
        $this->get("/api/v1/students/{$this->m1->id}/transcript/export")->assertStatus(404);

        $this->masuk($this->akun(Role::StafProdi, $this->si, 'staf-prodi-si'));
        $this->get("/api/v1/students/{$this->m1->id}/transcript/export")->assertStatus(404);
        $this->assertSame(0, AuditLog::where('action', 'grade.export')->count());
    }
}
