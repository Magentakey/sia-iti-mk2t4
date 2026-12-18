<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\Krs;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserNotification;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Notifikasi penanda UTS/UAS dan pemindahan pertemuan ujian (v1.57.0). */
class MeetingExamNoticeTest extends TestCase
{
    use RefreshDatabase;

    private User $dosen;

    private User $mhs;

    private ClassOffering $kelas;

    private ClassMeeting $p1;

    private ClassMeeting $p2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00', 'Asia/Jakarta'));
        $period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
        $ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        $mk = Course::create(['code' => 'UJ1', 'name' => 'MK Ujian', 'credits' => 3, 'study_program_id' => $ti->id]);
        $this->kelas = ClassOffering::create(['course_id' => $mk->id, 'period_id' => $period->id, 'lecturer_id' => $this->dosen->id, 'study_program_id' => $ti->id, 'name' => 'A', 'quota' => 40]);
        $krs = Krs::create(['student_id' => $this->mhs->id, 'period_id' => $period->id, 'status' => 'disetujui']);
        DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $this->kelas->id]);
        $this->p1 = $this->pertemuan(1, '2026-12-15');
        $this->p2 = $this->pertemuan(2, '2026-12-22');
    }

    private function pertemuan(int $nomor, string $tanggal): ClassMeeting
    {
        return ClassMeeting::create([
            'class_id' => $this->kelas->id, 'number' => $nomor, 'meeting_date' => $tanggal,
            'start_minute' => 480, 'end_minute' => 600, 'created_by' => $this->dosen->id,
        ]);
    }

    private function masuk(User|string $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function tandai(ClassMeeting $m, ?string $jenis)
    {
        return $this->patchJson("/api/v1/class-meetings/{$m->id}/exam", ['examType' => $jenis]);
    }

    private function notif(User $u)
    {
        return UserNotification::where('user_id', $u->id)->where('kind', 'pembelajaran')->orderBy('created_at')->orderBy('id');
    }

    public function test_menetapkan_penanda_ujian_memberi_tahu_peserta_bukan_dosen_penanda(): void
    {
        $this->masuk($this->dosen);
        $this->tandai($this->p1, 'uts')->assertOk();

        $n = $this->notif($this->mhs)->sole();
        $this->assertSame('Jadwal UTS: UJ1', $n->title);
        $this->assertStringContainsString('UTS ditetapkan pada pertemuan 1, 2026-12-15 08:00-10:00', $n->body);
        $this->assertStringContainsString('pertemuan=1', $n->url);
        $this->assertSame(0, $this->notif($this->dosen)->count());
    }

    public function test_menandai_ulang_dengan_jenis_sama_tidak_mengirim_lagi(): void
    {
        $this->masuk($this->dosen);
        $this->tandai($this->p1, 'uts')->assertOk();
        $this->tandai($this->p1, 'uts')->assertOk();
        $this->tandai($this->p2, null)->assertOk();

        $this->assertSame(1, $this->notif($this->mhs)->count());
    }

    public function test_memindah_penanda_ke_pertemuan_lain_menyebut_pertemuan_sebelumnya(): void
    {
        $this->masuk($this->dosen);
        $this->tandai($this->p1, 'uas')->assertOk();
        $this->tandai($this->p2, 'uas')->assertOk();

        $terakhir = $this->notif($this->mhs)->get()->last();
        $this->assertStringContainsString('UAS ditetapkan pada pertemuan 2', $terakhir->body);
        $this->assertStringContainsString('Sebelumnya pertemuan 1', $terakhir->body);
    }

    public function test_melepas_penanda_memberi_tahu_peserta(): void
    {
        $this->masuk($this->dosen);
        $this->tandai($this->p1, 'uts')->assertOk();
        $this->tandai($this->p1, null)->assertOk();

        $terakhir = $this->notif($this->mhs)->get()->last();
        $this->assertSame('Penanda UTS dilepas: UJ1', $terakhir->title);
        $this->assertStringContainsString('belum ditetapkan', $terakhir->body);
    }

    public function test_staf_akademik_menandai_dosen_pengampu_juga_diberi_tahu(): void
    {
        $this->masuk('stafakademik');
        $this->tandai($this->p1, 'uts')->assertOk();

        $this->assertSame(1, $this->notif($this->mhs)->count());
        $this->assertSame(1, $this->notif($this->dosen)->count());
    }

    public function test_memindah_pertemuan_ujian_menyebut_uts_di_judul(): void
    {
        $this->masuk($this->dosen);
        $this->tandai($this->p1, 'uts')->assertOk();
        $this->patchJson("/api/v1/class-meetings/{$this->p1->id}", ['date' => '2026-12-17', 'startTime' => '08:00', 'endTime' => '10:00'])->assertOk();

        $n = $this->notif($this->mhs)->get()->last();
        $this->assertSame('Jadwal berubah: UJ1 pertemuan 1 (UTS)', $n->title);
        $this->assertStringContainsString('(UTS) dipindah dari 2026-12-15', $n->body);
    }

    public function test_pertemuan_biasa_dipindah_tanpa_label_ujian(): void
    {
        $this->masuk($this->dosen);
        $this->patchJson("/api/v1/class-meetings/{$this->p1->id}", ['date' => '2026-12-17', 'startTime' => '08:00', 'endTime' => '10:00'])->assertOk();

        $this->assertSame('Jadwal berubah: UJ1 pertemuan 1', $this->notif($this->mhs)->sole()->title);
    }

    public function test_hanya_yang_berwenang_menandai_ujian(): void
    {
        $this->masuk($this->mhs);
        $this->tandai($this->p1, 'uts')->assertStatus(403);
        $lain = User::factory()->create(['role' => Role::Dosen, 'username' => 'dosenlain']);
        $this->masuk($lain);
        $this->tandai($this->p1, 'uts')->assertStatus(404);

        $this->assertNull($this->p1->fresh()->exam_type);
        $this->assertSame(0, $this->notif($this->mhs)->count());
    }
}
