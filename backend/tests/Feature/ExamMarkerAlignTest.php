<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\AuditLog;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\ExamSession;
use App\Models\Krs;
use App\Models\Room;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Menyamakan tanggal ujian dengan pertemuan bertanda oleh Dosen pengampu, Staf Prodi, dan Staf Akademik (v1.66.0). */
class ExamMarkerAlignTest extends TestCase
{
    use RefreshDatabase;

    private ClassOffering $kelas;

    private User $dosen;

    private User $mhs;

    private string $tgl;

    private string $tglPertemuan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
        $ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        $mk = Course::create(['code' => 'AL1', 'name' => 'MK Samakan', 'credits' => 3, 'study_program_id' => $ti->id]);
        $this->kelas = ClassOffering::create(['course_id' => $mk->id, 'period_id' => $period->id, 'lecturer_id' => $this->dosen->id, 'study_program_id' => $ti->id, 'name' => 'A', 'quota' => 40]);
        $krs = Krs::create(['student_id' => $this->mhs->id, 'period_id' => $period->id, 'status' => 'disetujui']);
        DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $this->kelas->id]);
        $this->tgl = ClassMeeting::now()->addDays(10)->format('Y-m-d');
        $this->tglPertemuan = ClassMeeting::now()->addDays(17)->format('Y-m-d');
        ExamSession::create(['class_id' => $this->kelas->id, 'kind' => 'uts', 'exam_date' => $this->tgl, 'start_minute' => 540, 'end_minute' => 630]);
        $this->penanda($this->tglPertemuan);
    }

    private function penanda(string $tanggal): ClassMeeting
    {
        return ClassMeeting::create([
            'class_id' => $this->kelas->id, 'number' => 8, 'meeting_date' => $tanggal, 'start_minute' => 480, 'end_minute' => 600,
            'exam_type' => 'uts', 'created_by' => $this->dosen->id,
        ]);
    }

    private function masuk(string $username): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', $username)->firstOrFail());
    }

    private function samakan(string $kind = 'uts', ?string $mode = null)
    {
        return $this->postJson("/api/v1/class-offerings/{$this->kelas->id}/exam-sessions/{$kind}/align", $mode ? ['mode' => $mode] : []);
    }

    /** Pertemuan biasa (tanpa penanda) pada tanggal ujian. */
    private function pertemuanPadaTanggalUjian(?string $exam = null): ClassMeeting
    {
        return ClassMeeting::create([
            'class_id' => $this->kelas->id, 'number' => 7, 'meeting_date' => $this->tgl, 'start_minute' => 480, 'end_minute' => 600,
            'exam_type' => $exam, 'created_by' => $this->dosen->id,
        ]);
    }

    private function tanggalSesi(): string
    {
        return ExamSession::where('class_id', $this->kelas->id)->where('kind', 'uts')->firstOrFail()->exam_date->format('Y-m-d');
    }

    public function test_dosen_pengampu_menyamakan_tanggal_dan_jam_tetap(): void
    {
        $this->masuk('dosen01');
        $this->samakan()->assertOk()->assertJsonPath('data.date', $this->tglPertemuan)->assertJsonPath('data.startTime', '09:00')->assertJsonPath('data.markerWarning', null);

        $this->assertSame($this->tglPertemuan, $this->tanggalSesi());
        $this->assertSame(1, UserNotification::where('user_id', $this->mhs->id)->where('title', 'Jadwal UTS berubah: AL1')->count());
        $this->assertTrue(AuditLog::where('action', 'exam.session.set')->get()->contains(fn ($a) => ($a->new_values['aligned'] ?? null) === true));
    }

    public function test_staf_akademik_dan_staf_prodi_prodinya_boleh(): void
    {
        $this->masuk('stafprodi');
        $this->samakan()->assertOk();
        $this->assertSame($this->tglPertemuan, $this->tanggalSesi());

        ExamSession::where('class_id', $this->kelas->id)->update(['exam_date' => $this->tgl]);
        $this->masuk('stafakademik');
        $this->samakan()->assertOk();
        $this->assertSame($this->tglPertemuan, $this->tanggalSesi());
    }

    public function test_staf_prodi_lain_dosen_lain_pengawas_dan_mahasiswa_ditolak(): void
    {
        $si = StudyProgram::where('code', 'SI')->firstOrFail();
        $ti = StudyProgram::where('code', 'TI')->firstOrFail();
        User::factory()->create(['role' => Role::StafProdi, 'username' => 'sp-si', 'study_program_id' => $si->id]);
        User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-l', 'study_program_id' => $ti->id]);
        $pengawas = User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-p', 'study_program_id' => $ti->id]);
        ExamSession::where('class_id', $this->kelas->id)->update(['proctor_id' => $pengawas->id]);

        foreach (['sp-si', 'dosen-l', 'dosen-p'] as $u) {
            $this->masuk($u);
            $this->samakan()->assertNotFound();
        }
        $this->masuk('mahasiswa01');
        $this->samakan()->assertForbidden();
        $this->assertSame($this->tgl, $this->tanggalSesi());
    }

    public function test_tanpa_jadwal_tanpa_penanda_atau_sudah_sama(): void
    {
        $this->masuk('dosen01');
        $this->samakan('uas')->assertNotFound();

        ExamSession::where('class_id', $this->kelas->id)->update(['exam_date' => $this->tglPertemuan]);
        $this->samakan()->assertOk()->assertJsonPath('message', 'Tanggal ujian sudah sama dengan pertemuan.');
        $this->assertSame(0, UserNotification::where('user_id', $this->mhs->id)->count());

        ClassMeeting::where('class_id', $this->kelas->id)->update(['exam_type' => null]);
        $this->samakan()->assertStatus(422);
    }

    public function test_tanggal_pertemuan_lampau_atau_bentrok_ditolak(): void
    {
        $this->masuk('dosen01');
        ClassMeeting::where('class_id', $this->kelas->id)->update(['meeting_date' => ClassMeeting::now()->subDays(2)->format('Y-m-d')]);
        $this->samakan()->assertStatus(422);
        $this->assertSame($this->tgl, $this->tanggalSesi());

        ClassMeeting::where('class_id', $this->kelas->id)->update(['meeting_date' => $this->tglPertemuan]);
        $ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $mk2 = Course::create(['code' => 'AL2', 'name' => 'MK Lain', 'credits' => 3, 'study_program_id' => $ti->id]);
        $lain = ClassOffering::create(['course_id' => $mk2->id, 'period_id' => $this->kelas->period_id, 'lecturer_id' => $this->dosen->id, 'study_program_id' => $ti->id, 'name' => 'A', 'quota' => 40]);
        $ruang = Room::create(['code' => 'R-A1', 'name' => 'Ruang A1', 'capacity' => 40]);
        ExamSession::where('class_id', $this->kelas->id)->update(['room_id' => $ruang->id]);
        ExamSession::create(['class_id' => $lain->id, 'kind' => 'uts', 'exam_date' => $this->tglPertemuan, 'start_minute' => 540, 'end_minute' => 630, 'room_id' => $ruang->id]);

        $this->samakan()->assertStatus(409)->assertJsonPath('error.type', 'room_conflict');
        $this->assertSame($this->tgl, $this->tanggalSesi());
    }

    public function test_samakan_pertemuan_memindahkan_penanda_ke_pertemuan_pada_tanggal_ujian(): void
    {
        $target = $this->pertemuanPadaTanggalUjian();
        $this->masuk('dosen01');
        $this->samakan('uts', 'pertemuan')->assertOk()->assertJsonPath('data.meetingNumber', 7)->assertJsonPath('data.fromNumber', 8);

        $this->assertSame('uts', $target->fresh()->exam_type);
        $this->assertSame(0, ClassMeeting::where('class_id', $this->kelas->id)->where('number', 8)->whereNotNull('exam_type')->count());
        $this->assertSame($this->tgl, $this->tanggalSesi());
        $this->assertSame(1, UserNotification::where('user_id', $this->mhs->id)->where('title', 'Jadwal UTS: AL1')->count());
        $this->assertSame(1, AuditLog::where('action', 'attendance.meeting.exam')->count());
        $this->assertNull(collect($this->getJson('/api/v1/exam-sessions?kind=uts')->json('data.items'))->firstWhere('classId', $this->kelas->id)['markerWarning']);
    }

    public function test_samakan_pertemuan_ditolak_bila_tidak_ada_pertemuan_pada_tanggal_ujian(): void
    {
        $this->masuk('dosen01');
        $this->samakan('uts', 'pertemuan')->assertStatus(422);
        $this->assertSame(1, ClassMeeting::where('class_id', $this->kelas->id)->where('exam_type', 'uts')->where('number', 8)->count());
    }

    public function test_samakan_pertemuan_ditolak_bila_pertemuan_itu_bertanda_ujian_lain(): void
    {
        $this->pertemuanPadaTanggalUjian('uas');
        $this->masuk('dosen01');
        $this->samakan('uts', 'pertemuan')->assertStatus(422);
        $this->assertSame(1, ClassMeeting::where('class_id', $this->kelas->id)->where('number', 8)->where('exam_type', 'uts')->count());
    }

    public function test_samakan_pertemuan_oleh_staf_dan_ditolak_untuk_role_lain_serta_mode_salah(): void
    {
        $this->pertemuanPadaTanggalUjian();
        User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-l', 'study_program_id' => $this->kelas->study_program_id]);
        $this->masuk('dosen-l');
        $this->samakan('uts', 'pertemuan')->assertNotFound();
        $this->masuk('mahasiswa01');
        $this->samakan('uts', 'pertemuan')->assertForbidden();
        $this->masuk('stafprodi');
        $this->samakan('uts', 'semua')->assertStatus(422);
        $this->samakan('uts', 'pertemuan')->assertOk();
    }

    public function test_samakan_pertemuan_ditolak_bila_periode_selesai(): void
    {
        $this->pertemuanPadaTanggalUjian();
        AcademicPeriod::where('id', $this->kelas->period_id)->update(['status' => 'selesai']);
        $this->masuk('stafakademik');
        $this->samakan('uts', 'pertemuan')->assertStatus(409)->assertJsonPath('error.type', 'period_closed');
    }
}
