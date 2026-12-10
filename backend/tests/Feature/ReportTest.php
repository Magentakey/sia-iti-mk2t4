<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\Krs;
use App\Models\StudyProgram;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Laporan agregat: cakupan per role, angka benar, kelompok kecil disamarkan untuk Pimpinan, tanpa data per orang (I-02). */
#[Group('stride')]
class ReportTest extends TestCase
{
    use RefreshDatabase;

    private StudyProgram $ti;

    private StudyProgram $si;

    private AcademicPeriod $period;

    private ClassOffering $kelas;

    private User $dosen;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $this->si = StudyProgram::where('code', 'SI')->firstOrFail();
        $this->period = AcademicPeriod::create(['academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif']);
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->kelas = $this->buatKelas($this->ti);
    }

    private function masuk(string $username): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', $username)->firstOrFail());
    }

    private function buatKelas(StudyProgram $prodi, int $kuota = 40, int $terisi = 0): ClassOffering
    {
        $mk = Course::create(['code' => 'R'.(++$this->seq), 'name' => 'MK R'.$this->seq, 'credits' => 3, 'study_program_id' => $prodi->id]);

        $kelas = ClassOffering::create([
            'course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => $this->dosen->id,
            'study_program_id' => $prodi->id, 'name' => 'A', 'quota' => $kuota,
        ]);
        $kelas->forceFill(['filled' => $terisi])->save();

        return $kelas;
    }

    private function mahasiswa(StudyProgram $prodi, string $krs = 'disetujui'): User
    {
        $m = User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'rm'.(++$this->seq), 'study_program_id' => $prodi->id]);
        Krs::create(['student_id' => $m->id, 'period_id' => $this->period->id, 'status' => $krs]);

        return $m;
    }

    private function nilai(ClassOffering $k, User $m, float $skor, string $huruf, float $bobot): void
    {
        DB::table('class_grades')->insert([
            'id' => (string) Str::ulid(), 'class_id' => $k->id, 'student_id' => $m->id, 'final_score' => $skor,
            'letter' => $huruf, 'points' => $bobot, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function kunci(ClassOffering $k): void
    {
        $k->forceFill(['grades_locked_at' => now(), 'grades_locked_by' => $this->dosen->id])->save();
    }

    private function overview(string $query = '')
    {
        return $this->getJson('/api/v1/reports/overview'.$query);
    }

    private function barisTi(array $json): array
    {
        return collect($json['data']['programs'])->firstWhere('code', 'TI');
    }

    public function test_laporan_butuh_login(): void
    {
        $this->app['auth']->forgetGuards();
        $this->overview()->assertStatus(401);
    }

    #[DataProvider('role')]
    public function test_matriks_akses_laporan(string $username, int $status): void
    {
        $this->masuk($username);
        $this->overview()->assertStatus($status);
    }

    public static function role(): array
    {
        return [
            'mahasiswa' => ['mahasiswa01', 403], 'dosen' => ['dosen01', 403], 'staf akademik' => ['stafakademik', 200],
            'staf prodi' => ['stafprodi', 200], 'admin' => ['admin', 200], 'pimpinan' => ['pimpinan', 200],
        ];
    }

    public function test_angka_agregat_benar(): void
    {
        $k = $this->buatKelas($this->ti, 30, 12);       // total kuota TI 70, terisi 12
        $skor = [[90, 'A', 4.0], [90, 'A', 4.0], [80, 'AB', 3.5], [70, 'B', 3.0], [60, 'C', 2.0], [30, 'E', 0.0]];
        foreach ($skor as [$s, $h, $b]) {
            $this->nilai($k, $this->mahasiswa($this->ti, 'diajukan'), $s, $h, $b);
        }
        $this->mahasiswa($this->ti, 'draf');
        $this->kunci($k);
        $this->nilai($this->kelas, $this->mahasiswa($this->ti), 100, 'A', 4.0);       // kelas tidak terkunci: tidak dihitung

        $this->masuk('stafakademik');
        $ti = $this->barisTi($this->overview()->assertOk()->json());
        $this->assertSame(2, $ti['classes']['total']);
        $this->assertSame(70, $ti['classes']['quota']);
        $this->assertSame(12, $ti['classes']['filled']);
        $this->assertEquals(17.1, $ti['classes']['fillRate']);
        $this->assertSame(6, $ti['grades']['students']);
        $this->assertSame(1, $ti['grades']['lockedClasses']);
        $this->assertEquals(70.0, $ti['grades']['average']);                         // (90+90+80+70+60+30)/6
        $this->assertEquals(83.3, $ti['grades']['passRate']);                       // 5 dari 6 lulus
        $this->assertSame(2, $ti['grades']['distribution']['A']);
        $this->assertSame(1, $ti['grades']['distribution']['E']);
        $this->assertSame(6, $ti['krs']['diajukan']);
        $this->assertSame(1, $ti['krs']['draf']);
        $this->assertSame(1, $ti['krs']['disetujui']);
        $this->assertSame(8, $ti['krs']['total']);

        $si = collect($this->overview()->json('data.programs'))->firstWhere('code', 'SI');
        $this->assertSame(0, $si['classes']['total']);
        $this->assertNull($si['grades']['average']);
    }

    public function test_pimpinan_kelompok_kecil_disamarkan_tetapi_staf_akademik_melihat_angka(): void
    {
        $k = $this->buatKelas($this->ti);
        foreach ([[90, 'A', 4.0], [80, 'AB', 3.5], [30, 'E', 0.0]] as [$s, $h, $b]) {
            $this->nilai($k, $this->mahasiswa($this->ti, 'diajukan'), $s, $h, $b);
        }
        $this->kunci($k);

        $this->masuk('pimpinan');
        $json = $this->overview()->assertOk()->assertJsonPath('data.minGroup', 5)->json();
        $ti = $this->barisTi($json);
        $this->assertTrue($ti['grades']['suppressed']);
        $this->assertNull($ti['grades']['average']);
        $this->assertNull($ti['grades']['passRate']);
        $this->assertNull($ti['grades']['distribution']);
        $this->assertTrue($ti['krs']['suppressed']);
        $this->assertNull($ti['krs']['total']);

        $this->masuk('stafakademik');
        $ti = $this->barisTi($this->overview()->assertJsonPath('data.minGroup', null)->json());
        $this->assertFalse($ti['grades']['suppressed']);
        $this->assertEquals(66.67, round($ti['grades']['average'], 2));
    }

    public function test_pimpinan_melihat_angka_bila_kelompok_cukup_besar(): void
    {
        $k = $this->buatKelas($this->ti);
        for ($i = 0; $i < 5; $i++) {
            $this->nilai($k, $this->mahasiswa($this->ti), 80, 'AB', 3.5);
        }
        $this->kunci($k);
        $this->masuk('pimpinan');
        $ti = $this->barisTi($this->overview()->json());
        $this->assertFalse($ti['grades']['suppressed']);
        $this->assertEquals(80.0, $ti['grades']['average']);
    }

    public function test_laporan_tidak_memuat_data_per_orang(): void
    {
        $k = $this->buatKelas($this->ti);
        $m = $this->mahasiswa($this->ti);
        $this->nilai($k, $m, 90, 'A', 4.0);
        $this->kunci($k);
        foreach (['pimpinan', 'stafakademik', 'admin'] as $u) {
            $this->masuk($u);
            $teks = $this->overview()->getContent();
            foreach ([$m->id, $m->username, $m->name, 'studentId', 'identity', 'email'] as $rahasia) {
                $this->assertStringNotContainsString((string) $rahasia, $teks, "$u melihat $rahasia");
            }
        }
    }

    public function test_staf_prodi_hanya_prodinya(): void
    {
        $this->masuk('stafprodi');
        $kode = collect($this->overview()->assertOk()->json('data.programs'))->pluck('code')->all();
        $this->assertSame(['TI'], $kode);
        $this->overview('?prodiId='.$this->si->id)->assertStatus(404);
        $this->overview('?prodiId='.$this->ti->id)->assertOk();
        $this->overview('?prodiId=bukan-ulid')->assertStatus(422);
    }

    public function test_filter_prodi_dan_periode(): void
    {
        $this->masuk('stafakademik');
        $kode = collect($this->overview('?prodiId='.$this->si->id)->assertOk()->json('data.programs'))->pluck('code')->all();
        $this->assertSame(['SI'], $kode);
        $this->overview('?prodiId='.Str::ulid())->assertStatus(404);
        $this->overview('?periodId='.Str::ulid())->assertStatus(404);

        $lain = AcademicPeriod::create(['academic_year' => '2025/2026', 'semester' => 'genap', 'status' => 'selesai']);
        $json = $this->overview('?periodId='.$lain->id)->assertOk()->assertJsonPath('data.period.status', 'selesai')->json();
        $this->assertSame(0, $this->barisTi($json)['classes']['total']);       // kelas periode aktif tidak ikut
    }

    public function test_tanpa_periode_aktif_laporan_kosong_tanpa_error(): void
    {
        $this->period->update(['status' => 'selesai']);
        $this->masuk('pimpinan');
        $json = $this->overview()->assertOk()->assertJsonPath('data.period', null)->json();
        $this->assertNull($this->barisTi($json)['classes']);
        $this->assertGreaterThanOrEqual(0, $this->barisTi($json)['students']);
    }

    public function test_layak_ujian_diagregasi(): void
    {
        $k = $this->buatKelas($this->ti);
        $ms = [];
        for ($i = 0; $i < 5; $i++) {
            $ms[$i] = $this->mahasiswa($this->ti);
            DB::table('krs_items')->insert(['krs_id' => Krs::where('student_id', $ms[$i]->id)->value('id'), 'class_id' => $k->id]);
        }
        $this->travelTo(CarbonImmutable::parse('2026-12-30 12:00', 'Asia/Jakarta'));
        for ($n = 1; $n <= 4; $n++) {
            $p = ClassMeeting::create(['class_id' => $k->id, 'number' => $n, 'meeting_date' => '2026-12-0'.$n, 'start_minute' => 480, 'end_minute' => 600, 'created_by' => $this->dosen->id]);
            foreach ($ms as $i => $m) {
                if ($i < 3 || $n <= 2) {   // 3 mahasiswa hadir semua (100%); 2 mahasiswa hadir 2 dari 4 (50%)
                    Attendance::create(['meeting_id' => $p->id, 'student_id' => $m->id, 'status' => 'hadir', 'recorded_by' => $this->dosen->id]);
                }
            }
        }
        $this->masuk('stafakademik');
        $a = $this->barisTi($this->overview()->json())['attendance'];
        $this->assertSame(5, $a['measured']);
        $this->assertSame(3, $a['eligible']);
        $this->assertSame(2, $a['notEligible']);
        $this->assertEquals(60.0, $a['eligibleRate']);
        $this->assertSame(75, $a['minPercent']);

        // Dua orang saja: Pimpinan tidak melihat angkanya.
        $k2 = $this->buatKelas($this->si);
        $this->masuk('pimpinan');
        $si = collect($this->overview()->json('data.programs'))->firstWhere('code', 'SI');
        $this->assertNull($si['attendance']['eligibleRate']);
    }

    public function test_membuka_laporan_dicatat_di_audit(): void
    {
        $this->masuk('pimpinan');
        $this->overview()->assertOk();
        $log = AuditLog::where('action', 'report.view')->sole();
        $this->assertSame(User::where('username', 'pimpinan')->value('id'), $log->user_id);
    }
}
