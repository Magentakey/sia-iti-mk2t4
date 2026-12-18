<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\Attendance;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\Krs;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Peringatan kehadiran rendah (v1.54.0): hanya di bawah 75% dan setelah 3 pertemuan selesai, sekali per kelas. */
class AttendanceWarnLowTest extends TestCase
{
    use RefreshDatabase;

    private ClassOffering $kelas;

    private User $dosen;

    private User $rendah;

    private User $baik;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->rendah = User::where('username', 'mahasiswa01')->firstOrFail();
        $this->baik = User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'mhsbaik', 'study_program_id' => $ti->id]);
        $mk = Course::create(['code' => 'W1', 'name' => 'MK Peringatan', 'credits' => 3, 'study_program_id' => $ti->id]);
        $this->kelas = ClassOffering::create(['course_id' => $mk->id, 'period_id' => $period->id, 'lecturer_id' => $this->dosen->id, 'study_program_id' => $ti->id, 'name' => 'A', 'quota' => 40]);
        foreach ([$this->rendah, $this->baik] as $m) {
            $krs = Krs::create(['student_id' => $m->id, 'period_id' => $period->id, 'status' => 'disetujui']);
            DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $this->kelas->id]);
        }
    }

    /** Pertemuan selesai (ditutup) di masa lalu; $hadirRendah menentukan status mahasiswa berkehadiran rendah. */
    private function pertemuan(int $n, string $hadirRendah): void
    {
        $m = ClassMeeting::create([
            'class_id' => $this->kelas->id, 'number' => $n, 'meeting_date' => now()->subDays(30 - $n)->toDateString(),
            'start_minute' => 480, 'end_minute' => 600, 'closed_at' => now()->subDays(30 - $n), 'created_by' => $this->dosen->id,
        ]);
        Attendance::create(['meeting_id' => $m->id, 'student_id' => $this->baik->id, 'status' => 'hadir', 'recorded_by' => $this->dosen->id]);
        Attendance::create(['meeting_id' => $m->id, 'student_id' => $this->rendah->id, 'status' => $hadirRendah, 'recorded_by' => $this->dosen->id]);
    }

    private function peringatan(User $u)
    {
        return UserNotification::where('user_id', $u->id)->where('title', 'Kehadiran di bawah batas ujian');
    }

    public function test_peringatan_hanya_untuk_kehadiran_di_bawah_batas_dan_sekali_per_kelas(): void
    {
        $this->pertemuan(1, 'hadir');
        $this->pertemuan(2, 'alpa');
        $this->pertemuan(3, 'alpa');

        $this->artisan('attendance:warn-low')->assertSuccessful();
        $this->artisan('attendance:warn-low')->assertSuccessful();

        $this->assertSame(1, $this->peringatan($this->rendah)->count());
        $this->assertStringContainsString('33.3%', $this->peringatan($this->rendah)->value('body'));
        $this->assertSame(0, $this->peringatan($this->baik)->count());
    }

    public function test_belum_ada_peringatan_sebelum_tiga_pertemuan_selesai(): void
    {
        $this->pertemuan(1, 'alpa');
        $this->pertemuan(2, 'alpa');

        $this->artisan('attendance:warn-low')->assertSuccessful();

        $this->assertSame(0, $this->peringatan($this->rendah)->count());
    }

    public function test_kehadiran_tepat_di_batas_tidak_diperingatkan(): void
    {
        foreach ([1, 2, 3] as $n) {
            $this->pertemuan($n, 'hadir');
        }
        $this->pertemuan(4, 'alpa');   // 3 dari 4 = 75%

        $this->artisan('attendance:warn-low')->assertSuccessful();

        $this->assertSame(0, $this->peringatan($this->rendah)->count());
    }
}
