<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\ExamSession;
use App\Models\Room;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Pemilik ruang (prodi atau umum), siapa yang mengatur, pemakaian oleh kelas, dan jadwal harian ruang (v1.69.0). */
class RoomOwnerTest extends TestCase
{
    use RefreshDatabase;

    private StudyProgram $ti;

    private StudyProgram $si;

    private AcademicPeriod $period;

    private User $dosen;

    private Room $umum;

    private Room $labTi;

    private Room $labSi;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $this->si = StudyProgram::where('code', 'SI')->firstOrFail();
        User::factory()->create(['role' => Role::StafProdi, 'username' => 'sp-si', 'study_program_id' => $this->si->id]);
        $this->period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->umum = Room::create(['code' => 'RO-B3', 'name' => 'B3', 'capacity' => 40]);
        $this->labTi = Room::create(['code' => 'RO-D2', 'name' => 'Lab D2', 'capacity' => 40, 'type' => 'lab', 'study_program_id' => $this->ti->id]);
        $this->labSi = Room::create(['code' => 'RO-E1', 'name' => 'Lab E1', 'capacity' => 40, 'type' => 'lab', 'study_program_id' => $this->si->id]);
        $this->masuk('stafakademik');
    }

    private function masuk(string $username): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', $username)->firstOrFail());
    }

    private function kelasTi(string $jenisRuang = 'teori'): ClassOffering
    {
        $mk = Course::create(['code' => 'RO'.(++$this->seq), 'name' => 'MK RO'.$this->seq, 'credits' => 3, 'room_type' => $jenisRuang, 'study_program_id' => $this->ti->id]);

        return ClassOffering::create([
            'course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => $this->dosen->id,
            'study_program_id' => $this->ti->id, 'name' => 'A', 'quota' => 30,
        ]);
    }

    private function jadwal(ClassOffering $k, Room $r, string $mulai = '08:00', string $selesai = '09:00')
    {
        return $this->putJson("/api/v1/class-offerings/{$k->id}/schedules", ['slots' => [['day' => 1, 'startTime' => $mulai, 'endTime' => $selesai, 'roomId' => $r->id]]]);
    }

    public function test_staf_prodi_membuat_ruang_prodinya_atau_umum_tetapi_tidak_prodi_lain(): void
    {
        $this->masuk('stafprodi');

        $this->postJson('/api/v1/rooms', ['code' => 'RO-N1', 'name' => 'Baru', 'capacity' => 20])
            ->assertStatus(201)->assertJsonPath('data.studyProgramId', $this->ti->id)->assertJsonPath('data.studyProgramCode', 'TI');
        $this->postJson('/api/v1/rooms', ['code' => 'RO-N2', 'name' => 'Umum', 'capacity' => 20, 'studyProgramId' => null])
            ->assertStatus(201)->assertJsonPath('data.studyProgramId', null);
        $this->postJson('/api/v1/rooms', ['code' => 'RO-N3', 'name' => 'Milik SI', 'capacity' => 20, 'studyProgramId' => $this->si->id])->assertStatus(403);
        $this->assertFalse(Room::where('code', 'RO-N3')->exists());
    }

    public function test_siapa_boleh_mengatur_ruang_umum_dan_ruang_prodi(): void
    {
        $this->masuk('stafprodi');
        $this->patchJson("/api/v1/rooms/{$this->umum->id}", ['capacity' => 45])->assertOk();
        $this->patchJson("/api/v1/rooms/{$this->labTi->id}", ['capacity' => 35])->assertOk();
        $this->patchJson("/api/v1/rooms/{$this->labSi->id}", ['capacity' => 10])
            ->assertStatus(403)->assertJsonPath('message', 'Ruang RO-E1 milik prodi SI. Hubungi Staf Prodi SI.');

        $this->masuk('stafakademik');
        $this->patchJson("/api/v1/rooms/{$this->umum->id}", ['capacity' => 46])->assertOk();
        $this->patchJson("/api/v1/rooms/{$this->labTi->id}", ['capacity' => 10])->assertStatus(403);

        $this->masuk('admin');
        $this->patchJson("/api/v1/rooms/{$this->labTi->id}", ['capacity' => 36])->assertOk();

        $this->assertSame(36, $this->labTi->fresh()->capacity);
        $this->assertSame(40, $this->labSi->fresh()->capacity);
    }

    public function test_ganti_pemilik_ruang(): void
    {
        $this->masuk('stafprodi');
        $this->patchJson("/api/v1/rooms/{$this->umum->id}", ['studyProgramId' => $this->ti->id])->assertStatus(403);

        $this->masuk('stafakademik');
        $this->patchJson("/api/v1/rooms/{$this->umum->id}", ['studyProgramId' => $this->si->id])->assertOk()->assertJsonPath('data.studyProgramCode', 'SI');

        $this->masuk('admin');
        $this->patchJson("/api/v1/rooms/{$this->umum->id}", ['studyProgramId' => null])->assertOk()->assertJsonPath('data.studyProgramId', null);
        $this->patchJson("/api/v1/rooms/{$this->umum->id}", ['studyProgramId' => '01HZZZZZZZZZZZZZZZZZZZZZZZ'])->assertStatus(422);
    }

    public function test_jadwal_kelas_hanya_di_ruang_umum_atau_milik_prodi_kelas(): void
    {
        $kelas = $this->kelasTi('lab');

        $this->jadwal($kelas, $this->labSi)->assertStatus(422)
            ->assertJsonPath('error.details', ['slots.0.roomId' => ['Ruang RO-E1 milik prodi SI. Hubungi Staf Prodi SI untuk meminjam.']]);
        $this->jadwal($kelas, $this->labTi)->assertOk();

        $kelasTeori = $this->kelasTi();
        $this->jadwal($kelasTeori, $this->umum, '10:00', '11:00')->assertOk();
    }

    public function test_pindah_ruang_pertemuan_dan_ujian_mengikuti_pemilik_ruang(): void
    {
        $kelas = $this->kelasTi('lab');
        $tgl = ClassMeeting::now()->addDays(10)->format('Y-m-d');
        $m = ClassMeeting::create([
            'class_id' => $kelas->id, 'number' => 1, 'meeting_date' => $tgl, 'start_minute' => 480, 'end_minute' => 540,
            'room_id' => $this->labTi->id, 'created_by' => $this->dosen->id,
        ]);
        $body = ['date' => $tgl, 'startTime' => '08:00', 'endTime' => '09:00'];

        $this->patchJson("/api/v1/class-meetings/{$m->id}", $body + ['roomId' => $this->labSi->id])->assertStatus(422)->assertJsonValidationErrors(['roomId'], 'error.details');
        $this->patchJson("/api/v1/class-meetings/{$m->id}", $body + ['roomId' => $this->labTi->id])->assertOk();

        $ujian = ['examDate' => $tgl, 'startTime' => '10:00', 'endTime' => '11:00'];
        $this->putJson("/api/v1/class-offerings/{$kelas->id}/exam-sessions/uts", $ujian + ['roomId' => $this->labSi->id])->assertStatus(422)->assertJsonValidationErrors(['roomId'], 'error.details');
        $this->putJson("/api/v1/class-offerings/{$kelas->id}/exam-sessions/uts", $ujian + ['roomId' => $this->umum->id])->assertSuccessful();
    }

    public function test_jadwal_harian_ruang_dan_filter_daftar(): void
    {
        $kelas = $this->kelasTi('lab');
        $tgl = ClassMeeting::now()->addDays(10)->format('Y-m-d');
        $base = ['class_id' => $kelas->id, 'meeting_date' => $tgl, 'room_id' => $this->labTi->id, 'created_by' => $this->dosen->id];
        ClassMeeting::create($base + ['number' => 1, 'start_minute' => 480, 'end_minute' => 540]);
        ClassMeeting::create($base + ['number' => 2, 'start_minute' => 600, 'end_minute' => 660, 'cancelled_at' => now()]);
        ExamSession::create(['class_id' => $kelas->id, 'kind' => 'uts', 'exam_date' => $tgl, 'start_minute' => 420, 'end_minute' => 470, 'room_id' => $this->labTi->id]);

        $this->masuk('stafprodi');
        $res = $this->getJson("/api/v1/rooms/{$this->labTi->id}/day?date={$tgl}")->assertOk()
            ->assertJsonPath('data.room.code', 'RO-D2')->assertJsonPath('data.date', $tgl);
        $res->assertJsonCount(2, 'data.entries')
            ->assertJsonPath('data.entries.0.kind', 'ujian')->assertJsonPath('data.entries.0.startTime', '07:00')
            ->assertJsonPath('data.entries.1.kind', 'kuliah')->assertJsonPath('data.entries.1.label', 'Pertemuan 1')
            ->assertJsonPath('data.entries.1.lecturerName', $this->dosen->name)->assertJsonPath('data.entries.1.programCode', 'TI');
        $this->getJson("/api/v1/rooms/{$this->labSi->id}/day?date={$tgl}")->assertOk()->assertJsonCount(0, 'data.entries');
        $this->getJson("/api/v1/rooms/{$this->labTi->id}/day?date=bukan-tanggal")->assertStatus(422);

        $kode = fn ($r) => collect($r->json('data'))->pluck('code')->all();
        $this->assertSame(['RO-B3'], $kode($this->getJson('/api/v1/rooms?studyProgramId=umum')));
        $this->assertSame(['RO-D2'], $kode($this->getJson("/api/v1/rooms?studyProgramId={$this->ti->id}")));
        $this->assertSame(['RO-D2', 'RO-E1'], $kode($this->getJson('/api/v1/rooms?type=lab')));

        $this->masuk('dosen01');
        $this->getJson("/api/v1/rooms/{$this->labTi->id}/day")->assertStatus(403);
    }
}
