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

/** Jadwal ujian UTS/UAS beserta ruang dan pengawas, dan tampilannya di kartu ujian (v1.60.0). */
class ExamSessionTest extends TestCase
{
    use RefreshDatabase;

    private AcademicPeriod $periode;

    private User $dosenA;

    private User $dosenB;

    private User $pengawas;

    private User $mhs;

    private User $mhs2;

    private ClassOffering $kelasA;

    private ClassOffering $kelasB;

    private ClassOffering $kelasSI;

    private Room $r1;

    private Room $r2;

    private string $tgl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->periode = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
        $ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $si = StudyProgram::where('code', 'SI')->firstOrFail();
        $this->dosenA = User::where('username', 'dosen01')->firstOrFail();
        $this->dosenB = User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-b', 'study_program_id' => $ti->id]);
        $this->pengawas = User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-p', 'study_program_id' => $ti->id]);
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        $this->mhs2 = User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'mhs-dua', 'study_program_id' => $ti->id]);
        $this->kelasA = $this->buatKelas('PG1', 'A', $this->dosenA, $ti);
        $this->kelasB = $this->buatKelas('PG2', 'A', $this->dosenB, $ti);
        $this->kelasSI = $this->buatKelas('PG3', 'A', $this->dosenB, $si);
        $this->r1 = Room::create(['code' => 'R-101', 'name' => 'Ruang 101', 'capacity' => 40]);
        $this->r2 = Room::create(['code' => 'R-102', 'name' => 'Ruang 102', 'capacity' => 40]);
        $this->tgl = ClassMeeting::now()->addDays(10)->format('Y-m-d');
        $this->ikut($this->mhs, $this->kelasA);
        $this->ikut($this->mhs2, $this->kelasA);
    }

    private function buatKelas(string $kode, string $nama, User $dosen, StudyProgram $prodi): ClassOffering
    {
        $mk = Course::create(['code' => $kode, 'name' => "MK {$kode}", 'credits' => 3, 'study_program_id' => $prodi->id]);

        return ClassOffering::create(['course_id' => $mk->id, 'period_id' => $this->periode->id, 'lecturer_id' => $dosen->id, 'study_program_id' => $prodi->id, 'name' => $nama, 'quota' => 40]);
    }

    private function ikut(User $mhs, ClassOffering $kelas, string $status = 'disetujui'): void
    {
        $krs = Krs::firstOrCreate(['student_id' => $mhs->id, 'period_id' => $this->periode->id], ['status' => $status]);
        DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $kelas->id]);
    }

    private function masuk(string $username): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', $username)->firstOrFail());
    }

    private function atur(ClassOffering $kelas, array $ubah = [], string $kind = 'uts')
    {
        $body = array_merge(['examDate' => $this->tgl, 'startTime' => '08:00', 'endTime' => '10:00', 'roomId' => $this->r1->id, 'proctorId' => $this->pengawas->id], $ubah);

        return $this->putJson("/api/v1/class-offerings/{$kelas->id}/exam-sessions/{$kind}", $body);
    }

    private function notif(User $u)
    {
        return UserNotification::where('user_id', $u->id)->where('kind', 'pembelajaran');
    }

    public function test_staf_akademik_menetapkan_jadwal_dan_tercatat_di_audit(): void
    {
        $this->masuk('stafakademik');
        $this->atur($this->kelasA)->assertCreated()
            ->assertJsonPath('data.roomCode', 'R-101')->assertJsonPath('data.startTime', '08:00')->assertJsonPath('data.proctorName', $this->pengawas->name);

        $this->assertDatabaseHas('exam_sessions', ['class_id' => $this->kelasA->id, 'kind' => 'uts', 'start_minute' => 480, 'end_minute' => 600]);
        $this->assertSame(1, AuditLog::where('action', 'exam.session.set')->count());
    }

    public function test_peserta_dosen_dan_pengawas_diberi_notifikasi(): void
    {
        $this->masuk('stafakademik');
        $this->atur($this->kelasA)->assertCreated();

        $this->assertSame('Jadwal UTS: PG1', $this->notif($this->mhs)->sole()->title);
        $this->assertSame(1, $this->notif($this->mhs2)->count());
        $this->assertStringContainsString('R-101', $this->notif($this->mhs)->sole()->body);
        $this->assertSame('Jadwal UTS: PG1', $this->notif($this->dosenA)->sole()->title);
        $this->assertSame('Anda menjadi pengawas UTS: PG1', $this->notif($this->pengawas)->sole()->title);
    }

    public function test_ubah_ruang_dan_pengawas_memberi_tahu_pengawas_lama(): void
    {
        $this->masuk('stafakademik');
        $this->atur($this->kelasA)->assertCreated();
        $this->atur($this->kelasA, ['roomId' => $this->r2->id, 'proctorId' => $this->dosenB->id])->assertOk();

        $this->assertSame(2, $this->notif($this->mhs)->count());
        $this->assertTrue($this->notif($this->mhs)->where('title', 'Jadwal UTS berubah: PG1')->exists());
        $this->assertTrue($this->notif($this->pengawas)->where('title', 'Pengawasan UTS dialihkan: PG1')->exists());
        $this->assertTrue($this->notif($this->dosenB)->where('title', 'Anda menjadi pengawas UTS: PG1')->exists());
    }

    public function test_simpan_tanpa_perubahan_tidak_mengirim_dan_tidak_diaudit(): void
    {
        $this->masuk('stafakademik');
        $this->atur($this->kelasA)->assertCreated();
        $this->atur($this->kelasA)->assertOk()->assertJsonPath('message', 'Tidak ada perubahan.');

        $this->assertSame(1, $this->notif($this->mhs)->count());
        $this->assertSame(1, AuditLog::where('action', 'exam.session.set')->count());
    }

    public function test_tanggal_lampau_dan_jam_terbalik_ditolak(): void
    {
        $this->masuk('stafakademik');
        $this->atur($this->kelasA, ['examDate' => ClassMeeting::now()->subDay()->format('Y-m-d')])->assertStatus(422);
        $this->atur($this->kelasA, ['startTime' => '10:00', 'endTime' => '10:00'])->assertStatus(422);
        $this->atur($this->kelasA, ['roomId' => '01HZZZZZZZZZZZZZZZZZZZZZZZ'])->assertStatus(422);
        $this->assertSame(0, ExamSession::count());
    }

    public function test_bentrok_ruang_ditolak_tetapi_jam_bersambung_boleh(): void
    {
        $this->masuk('stafakademik');
        $this->atur($this->kelasA)->assertCreated();

        $this->atur($this->kelasB, ['startTime' => '09:00', 'endTime' => '11:00', 'proctorId' => $this->dosenA->id])
            ->assertStatus(409)->assertJsonPath('error.type', 'room_conflict');
        $this->atur($this->kelasB, ['startTime' => '10:00', 'endTime' => '12:00', 'proctorId' => $this->dosenA->id])->assertCreated();
    }

    public function test_bentrok_pengawas_ditolak(): void
    {
        $this->masuk('stafakademik');
        $this->atur($this->kelasA)->assertCreated();

        $this->atur($this->kelasB, ['roomId' => $this->r2->id])->assertStatus(409)->assertJsonPath('error.type', 'proctor_conflict');
    }

    public function test_bentrok_peserta_ditolak(): void
    {
        $this->ikut($this->mhs, $this->kelasB);
        $this->masuk('stafakademik');
        $this->atur($this->kelasA)->assertCreated();

        $this->atur($this->kelasB, ['roomId' => $this->r2->id, 'proctorId' => $this->dosenA->id])
            ->assertStatus(409)->assertJsonPath('error.type', 'student_conflict');
    }

    public function test_kapasitas_ruang_harus_cukup(): void
    {
        $kecil = Room::create(['code' => 'R-KCL', 'name' => 'Ruang kecil', 'capacity' => 1]);
        $this->masuk('stafakademik');

        $this->atur($this->kelasA, ['roomId' => $kecil->id])->assertStatus(422);
        $this->assertSame(0, ExamSession::count());
    }

    public function test_staf_prodi_hanya_kelas_prodinya(): void
    {
        $this->masuk('stafprodi');
        $this->atur($this->kelasA)->assertCreated();
        $this->atur($this->kelasSI, ['roomId' => $this->r2->id])->assertNotFound();
        $this->deleteJson("/api/v1/class-offerings/{$this->kelasSI->id}/exam-sessions/uts")->assertNotFound();
    }

    public function test_hak_akses_per_role(): void
    {
        $this->masuk('dosen01');
        $this->atur($this->kelasA)->assertForbidden();
        $this->masuk('admin');
        $this->atur($this->kelasA)->assertForbidden();
        $this->getJson('/api/v1/exam-sessions?kind=uts')->assertOk();
        $this->masuk('mahasiswa01');
        $this->getJson('/api/v1/exam-sessions?kind=uts')->assertForbidden();
        $this->masuk('stafakademik');
        $this->putJson("/api/v1/class-offerings/{$this->kelasA->id}/exam-sessions/xyz", [])->assertNotFound();
        $this->getJson('/api/v1/exam-sessions?kind=xyz')->assertStatus(422);
    }

    public function test_dosen_hanya_melihat_kelas_yang_diampu_atau_diawasi(): void
    {
        $this->masuk('stafakademik');
        $this->atur($this->kelasA)->assertCreated();

        $this->masuk('dosen01');
        $res = $this->getJson('/api/v1/exam-sessions?kind=uts')->assertOk()->assertJsonPath('data.canManage', false)->assertJsonPath('data.options', null);
        $res->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.isLecturer', true)->assertJsonPath('data.items.0.isProctor', false);

        $this->masuk('dosen-p');
        $this->getJson('/api/v1/exam-sessions?kind=uts')->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.isProctor', true);
    }

    public function test_daftar_staf_memuat_opsi_dan_mengurutkan_yang_terjadwal_dulu(): void
    {
        $this->masuk('stafakademik');
        $this->atur($this->kelasB, ['proctorId' => $this->dosenA->id])->assertCreated();

        $res = $this->getJson('/api/v1/exam-sessions?kind=uts')->assertOk()->assertJsonPath('data.canManage', true);
        $res->assertJsonPath('data.items.0.courseCode', 'PG2')->assertJsonPath('data.items.0.session.roomCode', 'R-101')->assertJsonPath('data.items.1.session', null);
        $this->assertCount(3, $res->json('data.items'));
        $this->assertNotEmpty($res->json('data.options.rooms'));
        $this->assertNotEmpty($res->json('data.options.proctors'));

        $this->masuk('stafprodi');
        $this->assertCount(2, $this->getJson('/api/v1/exam-sessions?kind=uts')->assertOk()->json('data.items'));
    }

    public function test_hapus_jadwal_memberi_tahu_dan_diaudit(): void
    {
        $this->masuk('stafakademik');
        $this->atur($this->kelasA)->assertCreated();
        $this->deleteJson("/api/v1/class-offerings/{$this->kelasA->id}/exam-sessions/uts")->assertOk();

        $this->assertSame(0, ExamSession::count());
        $this->assertTrue($this->notif($this->mhs)->where('title', 'Jadwal UTS dibatalkan: PG1')->exists());
        $this->assertTrue($this->notif($this->pengawas)->where('title', 'Jadwal UTS dibatalkan: PG1')->exists());
        $this->assertSame(1, AuditLog::where('action', 'exam.session.delete')->count());
        $this->deleteJson("/api/v1/class-offerings/{$this->kelasA->id}/exam-sessions/uts")->assertNotFound();
    }

    public function test_periode_selesai_menolak_perubahan(): void
    {
        $this->masuk('stafakademik');
        $this->atur($this->kelasA)->assertCreated();
        $this->periode->forceFill(['status' => 'selesai'])->save();

        $this->atur($this->kelasA, ['startTime' => '13:00', 'endTime' => '15:00'])->assertStatus(409)->assertJsonPath('error.type', 'period_closed');
        $this->deleteJson("/api/v1/class-offerings/{$this->kelasA->id}/exam-sessions/uts")->assertStatus(409);
    }

    public function test_kartu_ujian_mahasiswa_memuat_jadwal_ruang_dan_pengawas(): void
    {
        $this->masuk('stafakademik');
        $this->atur($this->kelasA)->assertCreated();
        $this->atur($this->kelasA, ['examDate' => ClassMeeting::now()->addDays(20)->format('Y-m-d')], 'uas')->assertCreated();

        $this->masuk('mahasiswa01');
        $this->getJson('/api/v1/exam-card/mine?kind=uts')->assertOk()
            ->assertJsonPath('data.scheduledCount', 1)->assertJsonPath('data.classes.0.session.date', $this->tgl)
            ->assertJsonPath('data.classes.0.session.roomCode', 'R-101')->assertJsonPath('data.classes.0.session.proctorName', $this->pengawas->name);
        $this->getJson('/api/v1/exam-card/mine?kind=uas')->assertOk()->assertJsonPath('data.classes.0.session.date', ClassMeeting::now()->addDays(20)->format('Y-m-d'));
    }

    public function test_kartu_ujian_kelas_tanpa_jadwal_tetap_tampil(): void
    {
        $this->masuk('mahasiswa01');
        $this->getJson('/api/v1/exam-card/mine?kind=uts')->assertOk()
            ->assertJsonPath('data.scheduledCount', 0)->assertJsonCount(1, 'data.classes')->assertJsonPath('data.classes.0.session', null);
    }
}
