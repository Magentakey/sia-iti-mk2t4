<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\ExamSession;
use App\Models\Krs;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Peserta ujian berpresensi kurang: tampil semua dengan keterangan, diblokir default, bisa diizinkan (v1.61.0). */
class ExamExemptionTest extends TestCase
{
    use RefreshDatabase;

    private AcademicPeriod $periode;

    private User $dosen;

    private User $pengawas;

    private User $dosenLain;

    private User $rendah;

    private User $baik;

    private ClassOffering $kelas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->periode = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
        $ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->pengawas = User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-p', 'study_program_id' => $ti->id]);
        $this->dosenLain = User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-l', 'study_program_id' => $ti->id]);
        $this->rendah = User::where('username', 'mahasiswa01')->firstOrFail();
        $this->baik = User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'mhs-baik', 'study_program_id' => $ti->id]);
        $mk = Course::create(['code' => 'EX1', 'name' => 'MK Izin Ujian', 'credits' => 3, 'study_program_id' => $ti->id]);
        $this->kelas = ClassOffering::create(['course_id' => $mk->id, 'period_id' => $this->periode->id, 'lecturer_id' => $this->dosen->id, 'study_program_id' => $ti->id, 'name' => 'A', 'quota' => 40]);
        foreach ([$this->rendah, $this->baik] as $m) {
            $krs = Krs::create(['student_id' => $m->id, 'period_id' => $this->periode->id, 'status' => 'disetujui']);
            DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $this->kelas->id]);
        }
    }

    /** $selesai pertemuan berakhir (mahasiswa berpresensi rendah hadir di $hadir pertama) dan $mendatang pertemuan belum terlaksana. */
    private function rekap(int $hadir, int $selesai, int $mendatang = 0): void
    {
        for ($n = 1; $n <= $selesai + $mendatang; $n++) {
            $done = $n <= $selesai;
            $m = ClassMeeting::create([
                'class_id' => $this->kelas->id, 'number' => $n, 'meeting_date' => $done ? now()->subDays(60 - $n)->toDateString() : now()->addDays($n)->toDateString(),
                'start_minute' => 480, 'end_minute' => 600, 'closed_at' => $done ? now()->subDays(60 - $n) : null, 'created_by' => $this->dosen->id,
            ]);
            if ($done) {
                Attendance::create(['meeting_id' => $m->id, 'student_id' => $this->baik->id, 'status' => 'hadir', 'recorded_by' => $this->dosen->id]);
                Attendance::create(['meeting_id' => $m->id, 'student_id' => $this->rendah->id, 'status' => $n <= $hadir ? 'hadir' : 'alpa', 'recorded_by' => $this->dosen->id]);
            }
        }
    }

    private function masuk(string $username): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', $username)->firstOrFail());
    }

    private function url(string $tail = 'participants', ?string $kind = 'uts'): string
    {
        return "/api/v1/class-offerings/{$this->kelas->id}/exam-sessions/{$kind}/{$tail}";
    }

    private function izin(string $alasan = 'Sakit dengan surat dokter', ?User $mhs = null)
    {
        return $this->putJson($this->url('exemptions/'.($mhs ?? $this->rendah)->id), ['reason' => $alasan]);
    }

    private function peserta(string $studentId): array
    {
        return collect($this->getJson($this->url())->assertOk()->json('data.participants'))->firstWhere('studentId', $studentId);
    }

    private function notif(User $u, string $judul)
    {
        return UserNotification::where('user_id', $u->id)->where('title', $judul);
    }

    public function test_semua_peserta_tampil_dengan_keterangan_presensi(): void
    {
        $this->rekap(2, 4);
        $this->masuk('stafakademik');
        $res = $this->getJson($this->url())->assertOk()
            ->assertJsonPath('data.minPercent', 75)->assertJsonPath('data.blockedCount', 1)->assertJsonPath('data.belowCount', 1);

        $this->assertCount(2, $res->json('data.participants'));
        $this->assertSame('kurang', $this->peserta($this->rendah->id)['status']);
        $this->assertEquals(50, $this->peserta($this->rendah->id)['attendancePercent']);
        $this->assertFalse($this->peserta($this->rendah->id)['allowed']);
        $this->assertSame('memenuhi', $this->peserta($this->baik->id)['status']);
        $this->assertTrue($this->peserta($this->baik->id)['allowed']);
    }

    public function test_presensi_hanya_dari_pertemuan_yang_sudah_selesai(): void
    {
        $this->rekap(7, 8, 8);
        $this->masuk('stafakademik');
        $row = $this->peserta($this->rendah->id);

        $this->assertSame(8, $row['meetingsCounted']);
        $this->assertEquals(87.5, $row['attendancePercent']);
        $this->assertSame('memenuhi', $row['status']);
    }

    public function test_belum_ada_pertemuan_selesai_tidak_diblokir(): void
    {
        $this->rekap(0, 0, 3);
        $this->masuk('stafakademik');

        $this->assertSame('belum_dinilai', $this->peserta($this->rendah->id)['status']);
        $this->assertTrue($this->peserta($this->rendah->id)['allowed']);
    }

    public function test_kartu_diblokir_default_dan_terbuka_setelah_dosen_mengizinkan(): void
    {
        $this->rekap(2, 4);
        $kartu = fn () => collect($this->getJson('/api/v1/exam-card/mine?kind=uts')->assertOk()->json('data.classes'))->firstWhere('classId', $this->kelas->id);

        $this->masuk('mahasiswa01');
        $this->assertFalse($kartu()['eligible']);
        $this->assertTrue($kartu()['belowMinimum']);
        $this->getJson('/api/v1/exam-card/mine?kind=uts')->assertJsonPath('data.printable', false);

        $this->masuk('dosen01');
        $this->izin()->assertCreated();

        $this->masuk('mahasiswa01');
        $this->assertTrue($kartu()['eligible']);
        $this->assertTrue($kartu()['exempt']);
        $this->getJson('/api/v1/exam-card/mine?kind=uts')->assertJsonPath('data.printable', true);
        $this->assertSame(1, $this->notif($this->rendah, 'Anda diizinkan mengikuti UTS: EX1')->count());
        $this->assertSame(1, AuditLog::where('action', 'exam.exemption.set')->count());
    }

    public function test_izin_per_jenis_ujian_tidak_menular_ke_uas(): void
    {
        $this->rekap(2, 4);
        $this->masuk('stafakademik');
        $this->izin()->assertCreated();

        $this->masuk('mahasiswa01');
        $uas = collect($this->getJson('/api/v1/exam-card/mine?kind=uas')->json('data.classes'))->firstWhere('classId', $this->kelas->id);
        $this->assertFalse($uas['eligible']);
    }

    public function test_izin_wajib_beralasan_dan_hanya_untuk_yang_presensinya_kurang(): void
    {
        $this->rekap(2, 4);
        $this->masuk('stafakademik');

        $this->putJson($this->url('exemptions/'.$this->rendah->id), [])->assertStatus(422);
        $this->izin('ab')->assertStatus(422);
        $this->izin('Alasan sah', $this->baik)->assertStatus(422);
        $this->izin('Alasan sah', $this->pengawas)->assertNotFound();
        $this->assertSame(0, DB::table('exam_exemptions')->count());
    }

    public function test_ubah_alasan_tanpa_perubahan_dan_cabut(): void
    {
        $this->rekap(2, 4);
        $this->masuk('dosen01');
        $this->izin('Alasan pertama')->assertCreated();
        $this->izin('Alasan pertama')->assertOk()->assertJsonPath('message', 'Tidak ada perubahan.');
        $this->izin('Alasan kedua')->assertOk();

        $this->assertSame('Alasan kedua', $this->peserta($this->rendah->id)['exemption']['reason']);
        $this->assertSame('dispensasi', $this->peserta($this->rendah->id)['status']);
        $this->assertSame(1, $this->notif($this->rendah, 'Anda diizinkan mengikuti UTS: EX1')->count());

        $this->deleteJson($this->url('exemptions/'.$this->rendah->id))->assertOk();
        $this->assertSame('kurang', $this->peserta($this->rendah->id)['status']);
        $this->assertSame(1, $this->notif($this->rendah, 'Izin mengikuti UTS dicabut: EX1')->count());
        $this->assertSame(2, AuditLog::where('action', 'exam.exemption.set')->count());
        $this->assertSame(1, AuditLog::where('action', 'exam.exemption.delete')->count());
        $this->deleteJson($this->url('exemptions/'.$this->rendah->id))->assertNotFound();
    }

    public function test_pengawas_hanya_membaca_dan_dosen_lain_tidak_melihat(): void
    {
        $this->rekap(2, 4);
        ExamSession::create(['class_id' => $this->kelas->id, 'kind' => 'uts', 'exam_date' => now()->addDays(10)->toDateString(), 'start_minute' => 480, 'end_minute' => 600, 'proctor_id' => $this->pengawas->id]);

        $this->masuk('dosen-p');
        $this->getJson($this->url())->assertOk()->assertJsonPath('data.canGrant', false);
        $this->izin()->assertNotFound();
        $this->getJson($this->url('participants', 'uas'))->assertNotFound();

        $this->masuk('dosen-l');
        $this->getJson($this->url())->assertNotFound();
        $this->izin()->assertNotFound();
    }

    public function test_staf_prodi_hanya_prodinya_dan_admin_hanya_baca(): void
    {
        $this->rekap(2, 4);
        $si = StudyProgram::where('code', 'SI')->firstOrFail();
        User::factory()->create(['role' => Role::StafProdi, 'username' => 'stafprodi-si', 'study_program_id' => $si->id]);
        $this->masuk('stafprodi-si');
        $this->getJson($this->url())->assertNotFound();
        $this->izin()->assertNotFound();

        $this->masuk('stafprodi');
        $this->getJson($this->url())->assertOk()->assertJsonPath('data.canGrant', true);
        $this->izin()->assertCreated();

        $this->masuk('admin');
        $this->getJson($this->url())->assertOk()->assertJsonPath('data.canGrant', false);
        $this->izin()->assertForbidden();

        $this->masuk('mahasiswa01');
        $this->getJson($this->url())->assertForbidden();
        $this->izin()->assertForbidden();
    }

    public function test_periode_selesai_menolak_perubahan_izin(): void
    {
        $this->rekap(2, 4);
        $this->masuk('stafakademik');
        $this->izin()->assertCreated();
        $this->periode->update(['status' => 'selesai']);

        $this->izin('Alasan baru')->assertStatus(409)->assertJsonPath('error.type', 'period_closed');
        $this->deleteJson($this->url('exemptions/'.$this->rendah->id))->assertStatus(409);
    }
}
