<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\Room;
use App\Models\RoomLoan;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Peminjaman ruang milik prodi oleh kelas prodi lain: ajuan, keputusan pemilik, pencabutan, pembatalan, cakupan (v1.71.0). */
class RoomLoanTest extends TestCase
{
    use RefreshDatabase;

    private StudyProgram $ti;

    private StudyProgram $si;

    private AcademicPeriod $period;

    private User $dosen;

    private User $spSi;

    private Room $labSi;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $this->si = StudyProgram::where('code', 'SI')->firstOrFail();
        $this->spSi = User::factory()->create(['role' => Role::StafProdi, 'username' => 'sp-si', 'study_program_id' => $this->si->id]);
        $km = StudyProgram::create(['code' => 'KM', 'name' => 'Kimia']);
        User::factory()->create(['role' => Role::StafProdi, 'username' => 'sp-km', 'study_program_id' => $km->id]);
        $this->period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->labSi = Room::create(['code' => 'RL-S1', 'name' => 'Lab SI', 'capacity' => 40, 'study_program_id' => $this->si->id]);
    }

    private function masuk(string $username): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', $username)->firstOrFail());
    }

    private function kelas(StudyProgram $prodi): ClassOffering
    {
        $mk = Course::create(['code' => 'RL'.(++$this->seq), 'name' => 'MK RL'.$this->seq, 'credits' => 3, 'study_program_id' => $prodi->id]);

        return ClassOffering::create(['course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => $this->dosen->id, 'study_program_id' => $prodi->id, 'name' => 'A', 'quota' => 30]);
    }

    private function ajukan(ClassOffering $k, ?Room $r = null)
    {
        return $this->postJson('/api/v1/room-loans', ['classId' => $k->id, 'roomId' => ($r ?? $this->labSi)->id, 'reason' => 'Praktikum butuh lab']);
    }

    private function jadwal(ClassOffering $k, ?Room $r = null)
    {
        return $this->putJson("/api/v1/class-offerings/{$k->id}/schedules", ['slots' => [['day' => 1, 'startTime' => '08:00', 'endTime' => '09:00', 'roomId' => ($r ?? $this->labSi)->id]]]);
    }

    public function test_pengajuan_validasi_dan_notifikasi_ke_staf_prodi_pemilik(): void
    {
        $kelas = $this->kelas($this->ti);
        $umum = Room::create(['code' => 'RL-U1', 'name' => 'Umum', 'capacity' => 40]);
        $labTi = Room::create(['code' => 'RL-T1', 'name' => 'Lab TI', 'capacity' => 40, 'study_program_id' => $this->ti->id]);

        $this->masuk('stafprodi');
        $this->ajukan($kelas)->assertStatus(201)->assertJsonPath('data.status', 'diajukan')->assertJsonPath('data.ownerCode', 'SI')->assertJsonPath('data.canCancel', true);
        $this->assertSame(1, UserNotification::where('user_id', $this->spSi->id)->where('kind', 'ruang')->count());
        $this->ajukan($kelas)->assertStatus(422);
        $this->ajukan($kelas, $umum)->assertStatus(422)->assertJsonPath('error.details.roomId.0', 'Ruang umum tidak perlu dipinjam.');
        $this->ajukan($kelas, $labTi)->assertStatus(422);
        $this->ajukan($this->kelas($this->si))->assertStatus(404);
        $this->postJson('/api/v1/room-loans', ['classId' => $kelas->id, 'roomId' => $this->labSi->id, 'reason' => 'x'])->assertStatus(422);

        $this->masuk('stafakademik');
        $this->ajukan($this->kelas($this->ti))->assertStatus(201);
        $this->masuk('dosen01');
        $this->ajukan($kelas)->assertStatus(403);
    }

    public function test_hanya_staf_prodi_pemilik_memutuskan_dan_pinjaman_membuka_ruang(): void
    {
        $kelas = $this->kelas($this->ti);
        $this->masuk('stafprodi');
        $this->jadwal($kelas)->assertStatus(422);
        $id = $this->ajukan($kelas)->json('data.id');
        $url = "/api/v1/room-loans/{$id}/decision";

        $this->postJson($url, ['decision' => 'setuju'])->assertStatus(404);
        $this->masuk('stafakademik');
        $this->postJson($url, ['decision' => 'setuju'])->assertStatus(403);
        $this->masuk('sp-km');
        $this->postJson($url, ['decision' => 'setuju'])->assertStatus(404);

        $this->masuk('sp-si');
        $this->postJson($url, ['decision' => 'tolak'])->assertStatus(422);
        $this->postJson($url, ['decision' => 'cabut', 'note' => 'belum'])->assertStatus(409);
        $this->postJson($url, ['decision' => 'setuju'])->assertOk()->assertJsonPath('data.status', 'disetujui')->assertJsonPath('data.canDecide', true);
        $this->postJson($url, ['decision' => 'setuju'])->assertStatus(409);
        $this->assertSame(1, UserNotification::where('user_id', User::where('username', 'stafprodi')->value('id'))->where('kind', 'ruang')->count());

        $this->masuk('stafprodi');
        $this->jadwal($kelas)->assertOk();
    }

    public function test_pemilik_menolak_dan_mencabut_pinjaman(): void
    {
        $a = $this->kelas($this->ti);
        $b = $this->kelas($this->ti);
        $this->masuk('stafprodi');
        $idA = $this->ajukan($a)->json('data.id');
        $idB = $this->ajukan($b)->json('data.id');

        $this->masuk('sp-si');
        $this->postJson("/api/v1/room-loans/{$idA}/decision", ['decision' => 'tolak', 'note' => 'Dipakai prodi sendiri'])->assertOk()->assertJsonPath('data.status', 'ditolak')->assertJsonPath('data.decisionNote', 'Dipakai prodi sendiri');
        $this->postJson("/api/v1/room-loans/{$idB}/decision", ['decision' => 'setuju'])->assertOk();
        $this->postJson("/api/v1/room-loans/{$idB}/decision", ['decision' => 'cabut'])->assertStatus(422);
        $this->postJson("/api/v1/room-loans/{$idB}/decision", ['decision' => 'cabut', 'note' => 'Ruang dipakai ujian prodi'])->assertOk()->assertJsonPath('data.status', 'dicabut');

        $this->masuk('stafprodi');
        $this->jadwal($a)->assertStatus(422);
        $this->jadwal($b)->assertStatus(422);
        $this->ajukan($a)->assertStatus(201);
    }

    public function test_pembatalan_oleh_pengaju_atau_staf_akademik(): void
    {
        $kelas = $this->kelas($this->ti);
        $this->masuk('stafprodi');
        $id = $this->ajukan($kelas)->json('data.id');

        $this->masuk('sp-si');
        $this->postJson("/api/v1/room-loans/{$id}/cancel")->assertStatus(404);
        $this->masuk('stafprodi');
        $this->postJson("/api/v1/room-loans/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'dibatalkan');
        $this->postJson("/api/v1/room-loans/{$id}/cancel")->assertStatus(409);

        $id2 = $this->ajukan($kelas)->json('data.id');
        $this->masuk('stafakademik');
        $this->postJson("/api/v1/room-loans/{$id2}/cancel")->assertOk();
        $this->assertSame('dibatalkan', RoomLoan::find($id2)->status);
    }

    public function test_daftar_dibatasi_cakupan_dan_kelas_gabungan_boleh_dipinjamkan(): void
    {
        $kelas = $this->kelas($this->ti);
        $this->masuk('stafprodi');
        $this->ajukan($kelas)->assertStatus(201);

        foreach (['stafprodi' => 1, 'sp-si' => 1, 'sp-km' => 0, 'stafakademik' => 1, 'admin' => 1] as $username => $jumlah) {
            $this->masuk($username);
            $this->getJson('/api/v1/room-loans')->assertOk()->assertJsonCount($jumlah, 'data');
        }
        $this->masuk('sp-si');
        $this->getJson('/api/v1/room-loans?status=disetujui')->assertOk()->assertJsonCount(0, 'data');

        // Kelas gabungan: Staf Prodi 404, Staf Akademik boleh; setelah disetujui kelas gabungan boleh di ruang itu.
        $mk = Course::create(['code' => 'RLG', 'name' => 'MK Gabungan', 'credits' => 3]);
        $gabungan = ClassOffering::create(['course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => $this->dosen->id, 'is_joint' => true, 'name' => 'G', 'quota' => 30]);
        $gabungan->participantPrograms()->sync([$this->ti->id, $this->si->id]);
        $this->masuk('stafprodi');
        $this->ajukan($gabungan)->assertStatus(404);
        $this->masuk('stafakademik');
        $id = $this->ajukan($gabungan)->assertStatus(201)->assertJsonPath('data.classProgramCode', 'Gabungan')->json('data.id');
        $this->jadwal($gabungan)->assertStatus(422);
        $this->masuk('sp-si');
        $this->postJson("/api/v1/room-loans/{$id}/decision", ['decision' => 'setuju'])->assertOk();
        $this->masuk('stafakademik');
        $this->jadwal($gabungan)->assertOk();
    }

    public function test_pinjaman_per_pertemuan_hanya_membuka_pertemuan_itu(): void
    {
        $kelas = $this->kelas($this->ti);
        $tgl = ClassMeeting::now()->addDays(10)->format('Y-m-d');
        $asal = Room::create(['code' => 'RL-U9', 'name' => 'Umum', 'capacity' => 40]);
        $m4 = ClassMeeting::create(['class_id' => $kelas->id, 'number' => 4, 'meeting_date' => $tgl, 'start_minute' => 480, 'end_minute' => 540, 'room_id' => $asal->id, 'created_by' => $this->dosen->id]);
        $m5 = ClassMeeting::create(['class_id' => $kelas->id, 'number' => 5, 'meeting_date' => $tgl, 'start_minute' => 600, 'end_minute' => 660, 'room_id' => $asal->id, 'created_by' => $this->dosen->id]);
        $pindah = fn (ClassMeeting $m, string $mulai, string $selesai) => $this->patchJson("/api/v1/class-meetings/{$m->id}", ['date' => $tgl, 'startTime' => $mulai, 'endTime' => $selesai, 'roomId' => $this->labSi->id]);
        $body = fn (array $meetings) => ['classId' => $kelas->id, 'roomId' => $this->labSi->id, 'reason' => 'Praktikum satu kali', 'meetings' => $meetings];

        $this->masuk('stafprodi');
        $this->postJson('/api/v1/room-loans', $body([0]))->assertStatus(422);
        $this->postJson('/api/v1/room-loans', $body([17]))->assertStatus(422);
        $id = $this->postJson('/api/v1/room-loans', $body([4]))->assertStatus(201)->assertJsonPath('data.meetings', [4])->json('data.id');
        $this->postJson('/api/v1/room-loans', $body([4, 5]))->assertStatus(422);
        $this->postJson('/api/v1/room-loans', ['classId' => $kelas->id, 'roomId' => $this->labSi->id, 'reason' => 'Semua pertemuan'])->assertStatus(422);

        $this->masuk('sp-si');
        $this->postJson("/api/v1/room-loans/{$id}/decision", ['decision' => 'setuju'])->assertOk();

        $this->masuk('stafprodi');
        $pindah($m4, '08:00', '09:00')->assertOk();
        $pindah($m5, '10:00', '11:00')->assertStatus(422)->assertJsonValidationErrors(['roomId'], 'error.details');
        $this->jadwal($kelas)->assertStatus(422);
        $this->postJson('/api/v1/room-loans', $body([5]))->assertStatus(201);
    }
}
