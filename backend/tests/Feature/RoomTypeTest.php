<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\Room;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Jenis ruang (teori atau lab) harus sesuai kebutuhan mata kuliah pada jadwal kelas, pertemuan, dan ujian (v1.68.0). */
class RoomTypeTest extends TestCase
{
    use RefreshDatabase;

    private StudyProgram $ti;

    private AcademicPeriod $period;

    private User $dosen;

    private Room $teori;

    private Room $lab;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $this->period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->teori = Room::create(['code' => 'RT-T1', 'name' => 'Teori 1', 'capacity' => 40]);
        $this->lab = Room::create(['code' => 'RT-L1', 'name' => 'Lab 1', 'capacity' => 40, 'type' => 'lab']);
        $this->masuk('stafakademik');
    }

    private function masuk(string $username): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', $username)->firstOrFail());
    }

    private function kelas(string $jenisRuang): ClassOffering
    {
        $mk = Course::create(['code' => 'RT'.(++$this->seq), 'name' => 'MK RT'.$this->seq, 'credits' => 3, 'room_type' => $jenisRuang, 'study_program_id' => $this->ti->id]);

        return ClassOffering::create([
            'course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => $this->dosen->id,
            'study_program_id' => $this->ti->id, 'name' => 'A', 'quota' => 30,
        ]);
    }

    private function jadwal(ClassOffering $k, Room $r, string $mulai = '08:00', string $selesai = '09:00')
    {
        return $this->putJson("/api/v1/class-offerings/{$k->id}/schedules", ['slots' => [['day' => 1, 'startTime' => $mulai, 'endTime' => $selesai, 'roomId' => $r->id]]]);
    }

    public function test_ruang_punya_jenis_default_teori_dan_validasi(): void
    {
        $id = $this->postJson('/api/v1/rooms', ['code' => 'RT-N1', 'name' => 'Baru', 'capacity' => 20])->assertStatus(201)->assertJsonPath('data.type', 'teori')->json('data.id');
        $this->patchJson("/api/v1/rooms/{$id}", ['type' => 'lab'])->assertOk()->assertJsonPath('data.type', 'lab');
        $this->patchJson("/api/v1/rooms/{$id}", ['type' => 'studio'])->assertStatus(422);
        $this->getJson("/api/v1/rooms/{$id}")->assertJsonPath('data.type', 'lab');
    }

    public function test_mata_kuliah_punya_jenis_ruang_default_teori_dan_validasi(): void
    {
        $id = $this->postJson('/api/v1/courses', ['code' => 'RT-C1', 'name' => 'MK Baru', 'credits' => 3, 'studyProgramId' => $this->ti->id])
            ->assertStatus(201)->assertJsonPath('data.roomType', 'teori')->json('data.id');
        $this->patchJson("/api/v1/courses/{$id}", ['roomType' => 'lab'])->assertOk()->assertJsonPath('data.roomType', 'lab');
        $this->patchJson("/api/v1/courses/{$id}", ['roomType' => 'studio'])->assertStatus(422);
        $this->postJson('/api/v1/courses', ['code' => 'RT-C2', 'name' => 'MK Lab', 'credits' => 2, 'roomType' => 'lab', 'studyProgramId' => $this->ti->id])
            ->assertStatus(201)->assertJsonPath('data.roomType', 'lab');
    }

    public function test_jadwal_kelas_wajib_ruang_sesuai_jenis(): void
    {
        $kelasLab = $this->kelas('lab');
        $kelasTeori = $this->kelas('teori');

        $this->jadwal($kelasLab, $this->teori)->assertStatus(422)->assertJsonValidationErrors(['slots.0.roomId'], 'error.details');
        $this->jadwal($kelasTeori, $this->lab)->assertStatus(422)->assertJsonValidationErrors(['slots.0.roomId'], 'error.details');
        $this->jadwal($kelasLab, $this->lab)->assertOk();
        $this->jadwal($kelasTeori, $this->teori, '10:00', '11:00')->assertOk(); // jam lain: dosen yang sama tidak boleh bentrok
    }

    public function test_pindah_ruang_pertemuan_wajib_ruang_sesuai_jenis(): void
    {
        $kelas = $this->kelas('lab');
        $tgl = ClassMeeting::now()->addDays(10)->format('Y-m-d');
        $m = ClassMeeting::create([
            'class_id' => $kelas->id, 'number' => 1, 'meeting_date' => $tgl, 'start_minute' => 480, 'end_minute' => 540,
            'room_id' => $this->lab->id, 'created_by' => $this->dosen->id,
        ]);
        $body = ['date' => $tgl, 'startTime' => '08:00', 'endTime' => '09:00'];

        $this->patchJson("/api/v1/class-meetings/{$m->id}", $body + ['roomId' => $this->teori->id])->assertStatus(422)->assertJsonValidationErrors(['roomId'], 'error.details');
        $this->patchJson("/api/v1/class-meetings/{$m->id}", $body + ['roomId' => $this->lab->id])->assertOk();
    }

    public function test_jadwal_ujian_boleh_di_ruang_teori_atau_lab(): void
    {
        $tgl = ClassMeeting::now()->addDays(10)->format('Y-m-d');
        $tglUas = ClassMeeting::now()->addDays(30)->format('Y-m-d');
        $jam = [['07:00', '08:00'], ['08:30', '09:30'], ['10:00', '11:00'], ['11:30', '12:30']];
        $n = 0;

        foreach (['lab', 'teori'] as $jenis) {
            $kelas = $this->kelas($jenis);
            foreach ([$this->teori, $this->lab] as $ruang) {
                [$mulai, $selesai] = $jam[$n++];
                $this->putJson("/api/v1/class-offerings/{$kelas->id}/exam-sessions/".($n % 2 ? 'uts' : 'uas'), ['examDate' => $n % 2 ? $tgl : $tglUas, 'startTime' => $mulai, 'endTime' => $selesai, 'roomId' => $ruang->id])->assertSuccessful();
            }
        }
    }
}
