<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\AuditLog;
use App\Models\ClassGrade;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\StudyProgram;
use App\Models\User;
use App\Support\GradeScale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Ekspor rekap KHS per prodi dan periode (v1.67.0). */
class ReportGradesExportTest extends TestCase
{
    use RefreshDatabase;

    private StudyProgram $ti;

    private StudyProgram $si;

    private AcademicPeriod $period;

    private User $dosen;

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
    }

    private function masuk(string $username): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', $username)->firstOrFail());
    }

    private function mahasiswa(StudyProgram $prodi, string $username): User
    {
        return User::factory()->create(['role' => Role::Mahasiswa, 'username' => $username, 'identity_number' => 'NIM-'.$username, 'study_program_id' => $prodi->id]);
    }

    private function nilai(User $mhs, StudyProgram $prodi, float $skor, int $sks = 3): void
    {
        $mk = Course::create(['code' => 'R'.(++$this->seq), 'name' => 'MK R'.$this->seq, 'credits' => $sks, 'study_program_id' => $prodi->id]);
        $k = ClassOffering::create([
            'course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => $this->dosen->id,
            'study_program_id' => $prodi->id, 'name' => 'K'.$this->seq, 'quota' => 40,
            'grades_locked_at' => now(), 'grades_locked_by' => $this->dosen->id,
        ]);
        [$huruf, $bobot] = GradeScale::for($skor);
        ClassGrade::create(['class_id' => $k->id, 'student_id' => $mhs->id, 'final_score' => $skor, 'letter' => $huruf, 'points' => $bobot]);
    }

    public function test_butuh_login_dan_izin_sesuai_peran(): void
    {
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/reports/grades/export')->assertStatus(401);

        $matriks = ['admin' => 200, 'stafakademik' => 200, 'stafprodi' => 200, 'pimpinan' => 403, 'dosen01' => 403, 'mahasiswa01' => 403];
        foreach ($matriks as $username => $status) {
            $this->masuk($username);
            $this->get('/api/v1/reports/grades/export')->assertStatus($status);
        }
    }

    public function test_csv_berisi_ips_ipk_dan_hanya_mahasiswa_bernilai(): void
    {
        $a = $this->mahasiswa($this->ti, 'mhs-rekap-a');
        $this->mahasiswa($this->ti, 'mhs-rekap-tanpa-nilai');
        $this->nilai($a, $this->ti, 85.4, 3);
        $this->nilai($a, $this->ti, 56, 2);

        $this->masuk('stafakademik');
        $res = $this->get('/api/v1/reports/grades/export');
        $res->assertStatus(200);
        $csv = $res->getContent();

        $this->assertStringContainsString('NIM;Nama;Prodi;Periode;SKS periode;IPS;SKS lulus kumulatif;IPK kumulatif;Nilai tunda', $csv);
        $this->assertStringContainsString("{$a->identity_number};{$a->name};TI;2026/2027 ganjil;5;", $csv);
        $this->assertStringNotContainsString('mhs-rekap-tanpa-nilai', $csv);
        $this->assertStringContainsString('attachment', (string) $res->headers->get('Content-Disposition'));
        $this->assertSame(1, AuditLog::where('action', 'report.export')->count());
    }

    public function test_staf_prodi_hanya_prodinya_dan_prodi_lain_404(): void
    {
        $ti = $this->mahasiswa($this->ti, 'mhs-rekap-ti');
        $si = $this->mahasiswa($this->si, 'mhs-rekap-si');
        $this->nilai($ti, $this->ti, 80);
        $this->nilai($si, $this->si, 80);

        $this->masuk('stafprodi');
        $csv = $this->get('/api/v1/reports/grades/export')->getContent();
        $this->assertStringContainsString($ti->identity_number, $csv);
        $this->assertStringNotContainsString($si->identity_number, $csv);

        $this->getJson("/api/v1/reports/grades/export?prodiId={$this->si->id}")->assertStatus(404);
    }

    public function test_filter_prodi_periode_tidak_dikenal_dan_tanpa_periode_aktif(): void
    {
        $ti = $this->mahasiswa($this->ti, 'mhs-rekap-f1');
        $si = $this->mahasiswa($this->si, 'mhs-rekap-f2');
        $this->nilai($ti, $this->ti, 80);
        $this->nilai($si, $this->si, 80);

        $this->masuk('stafakademik');
        $csv = $this->get("/api/v1/reports/grades/export?prodiId={$this->si->id}")->getContent();
        $this->assertStringContainsString($si->identity_number, $csv);
        $this->assertStringNotContainsString($ti->identity_number, $csv);

        $this->getJson('/api/v1/reports/grades/export?periodId=01JZZZZZZZZZZZZZZZZZZZZZZZ')->assertStatus(404);
        $this->getJson('/api/v1/reports/grades/export?periodId=bukan-ulid')->assertStatus(422);

        $this->period->update(['status' => 'selesai']);
        $this->getJson('/api/v1/reports/grades/export')->assertStatus(422);
        $this->get("/api/v1/reports/grades/export?periodId={$this->period->id}")->assertStatus(200);
    }
}
