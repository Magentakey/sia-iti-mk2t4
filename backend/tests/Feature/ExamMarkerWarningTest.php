<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Peringatan bila penanda UTS/UAS pada pertemuan tidak sama dengan tanggal jadwal ujian (v1.64.0). */
class ExamMarkerWarningTest extends TestCase
{
    use RefreshDatabase;

    private ClassOffering $kelas;

    private User $dosen;

    private string $tgl;

    private string $lain;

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
        $mk = Course::create(['code' => 'MW1', 'name' => 'MK Penanda', 'credits' => 3, 'study_program_id' => $ti->id]);
        $this->kelas = ClassOffering::create(['course_id' => $mk->id, 'period_id' => $period->id, 'lecturer_id' => $this->dosen->id, 'study_program_id' => $ti->id, 'name' => 'A', 'quota' => 40]);
        $this->tgl = ClassMeeting::now()->addDays(10)->format('Y-m-d');
        $this->lain = ClassMeeting::now()->addDays(17)->format('Y-m-d');
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', 'stafakademik')->firstOrFail());
    }

    private function penanda(string $tanggal, ?string $kind = 'uts', bool $batal = false): ClassMeeting
    {
        return ClassMeeting::create([
            'class_id' => $this->kelas->id, 'number' => 8, 'meeting_date' => $tanggal, 'start_minute' => 480, 'end_minute' => 600,
            'exam_type' => $kind, 'cancelled_at' => $batal ? now() : null, 'created_by' => $this->dosen->id,
        ]);
    }

    private function atur(string $tanggal, string $kind = 'uts')
    {
        return $this->putJson("/api/v1/class-offerings/{$this->kelas->id}/exam-sessions/{$kind}", ['examDate' => $tanggal, 'startTime' => '08:00', 'endTime' => '10:00']);
    }

    private function item(string $kind = 'uts'): array
    {
        return collect($this->getJson("/api/v1/exam-sessions?kind={$kind}")->assertOk()->json('data.items'))->firstWhere('classId', $this->kelas->id);
    }

    public function test_tanggal_berbeda_memunculkan_peringatan_dan_jadwal_tetap_tersimpan(): void
    {
        $this->penanda($this->lain);
        $this->atur($this->tgl)->assertCreated()
            ->assertJsonPath('data.markerWarning.meetingNumber', 8)->assertJsonPath('data.markerWarning.meetingDate', $this->lain)->assertJsonPath('data.markerWarning.examDate', $this->tgl);

        $this->assertSame($this->lain, $this->item()['markerWarning']['meetingDate']);
        $this->assertDatabaseHas('exam_sessions', ['class_id' => $this->kelas->id, 'kind' => 'uts']);
    }

    public function test_tanggal_sama_tidak_diperingatkan(): void
    {
        $this->penanda($this->tgl);
        $this->atur($this->tgl)->assertCreated()->assertJsonPath('data.markerWarning', null);
        $this->assertNull($this->item()['markerWarning']);
    }

    public function test_tanpa_penanda_atau_tanpa_jadwal_tidak_diperingatkan(): void
    {
        $this->atur($this->tgl)->assertCreated()->assertJsonPath('data.markerWarning', null);

        $this->penanda($this->lain, 'uas');
        $this->assertNull($this->item('uas')['markerWarning']);
    }

    public function test_penanda_pertemuan_dibatalkan_diabaikan(): void
    {
        $this->penanda($this->lain, 'uts', true);
        $this->atur($this->tgl)->assertCreated()->assertJsonPath('data.markerWarning', null);
    }

    public function test_simpan_tanpa_perubahan_tetap_membawa_peringatan(): void
    {
        $this->penanda($this->lain);
        $this->atur($this->tgl)->assertCreated();
        $this->atur($this->tgl)->assertOk()->assertJsonPath('message', 'Tidak ada perubahan.')->assertJsonPath('data.markerWarning.meetingDate', $this->lain);
    }

    public function test_menyamakan_tanggal_dengan_pertemuan_menghilangkan_peringatan_dan_memberi_notifikasi(): void
    {
        $this->penanda($this->lain);
        $this->atur($this->tgl)->assertCreated();

        $this->atur($this->lain)->assertOk()->assertJsonPath('data.date', $this->lain)->assertJsonPath('data.markerWarning', null);
        $this->assertNull($this->item()['markerWarning']);
        $this->assertSame(1, UserNotification::where('user_id', $this->dosen->id)->where('title', 'Jadwal UTS berubah: MW1')->count());
    }

    public function test_menyamakan_ke_tanggal_pertemuan_yang_sudah_lewat_ditolak(): void
    {
        $lampau = ClassMeeting::now()->subDays(3)->format('Y-m-d');
        $this->penanda($lampau);
        $this->atur($this->tgl)->assertCreated()->assertJsonPath('data.markerWarning.meetingDate', $lampau);

        $this->atur($lampau)->assertStatus(422);
        $this->assertSame($this->tgl, $this->item()['session']['date']);
    }
}
