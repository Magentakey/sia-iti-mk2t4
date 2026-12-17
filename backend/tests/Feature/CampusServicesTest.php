<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\Course;
use App\Models\Invoice;
use App\Models\Krs;
use App\Models\LetterRequest;
use App\Models\Room;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Pengumuman, pengajuan surat, kartu ujian, beranda (E-01, E-02, I-01, T-01, R-02). */
#[Group('stride')]
class CampusServicesTest extends TestCase
{
    use RefreshDatabase;

    private AcademicPeriod $period;

    private User $dosen;

    private User $mhs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $today = ClassMeeting::now();
        $this->period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'class_start_at' => $today->subDays(30)->toDateTimeString(), 'class_end_at' => $today->addDays(60)->toDateTimeString(),
        ]);
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function kelas(string $kode, ?int $hari = null): ClassOffering
    {
        $ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $mk = Course::create(['code' => $kode, 'name' => 'MK '.$kode, 'credits' => 3, 'study_program_id' => $ti->id]);
        $k = ClassOffering::create(['course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => $this->dosen->id, 'study_program_id' => $ti->id, 'name' => 'A', 'quota' => 40]);
        $room = Room::firstOrCreate(['code' => 'R1'], ['name' => 'R1', 'capacity' => 40]);
        ClassSchedule::create(['class_id' => $k->id, 'day' => $hari ?? ClassMeeting::now()->dayOfWeekIso, 'start_minute' => 600, 'end_minute' => 700, 'room_id' => $room->id]);

        return $k;
    }

    private function ikut(User $mhs, ClassOffering $k, string $status = 'disetujui'): void
    {
        $krs = Krs::firstOrCreate(['student_id' => $mhs->id, 'period_id' => $this->period->id], ['status' => $status]);
        DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $k->id]);
    }

    public static function semuaUsername(): array
    {
        return array_map(fn ($u) => [$u], ['admin', 'stafakademik', 'stafprodi', 'pimpinan', 'stafkeuangan', 'dekan', 'dosen01', 'mahasiswa01']);
    }

    // ---- Pengumuman ----

    public function test_pengumuman_butuh_login(): void
    {
        $this->getJson('/api/v1/announcements')->assertStatus(401);
        $this->postJson('/api/v1/announcements', [])->assertStatus(401);
    }

    #[DataProvider('semuaUsername')]
    public function test_e01_semua_role_membaca_hanya_pengelola_menulis(string $u): void
    {
        $this->masuk($u);
        $this->getJson('/api/v1/announcements')->assertOk();
        $boleh = in_array($u, ['stafakademik', 'admin', 'pimpinan'], true);
        $this->postJson('/api/v1/announcements', ['title' => 'Libur kampus', 'body' => 'Kampus libur.'])->assertStatus($boleh ? 201 : 403);
    }

    public function test_pengumuman_disaring_menurut_sasaran_dan_memicu_notifikasi(): void
    {
        $this->masuk('stafakademik');
        $this->postJson('/api/v1/announcements', ['title' => 'Rapat dosen', 'body' => 'Rapat Jumat.', 'audience' => 'dosen'])->assertCreated();
        $this->postJson('/api/v1/announcements', ['title' => 'Untuk semua', 'body' => 'Halo semua.'])->assertCreated();

        $this->masuk($this->dosen);
        $this->getJson('/api/v1/announcements')->assertOk()->assertJsonCount(2, 'data');
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/announcements')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Untuk semua')->assertJsonPath('data.0.canEdit', false);

        $this->assertSame(1, UserNotification::where('user_id', $this->dosen->id)->where('title', 'Rapat dosen')->count());
        $this->assertSame(0, UserNotification::where('user_id', $this->mhs->id)->where('title', 'Rapat dosen')->count());
        $this->assertSame(1, UserNotification::where('user_id', $this->mhs->id)->where('title', 'Untuk semua')->count());
    }

    public function test_pengumuman_divalidasi(): void
    {
        $this->masuk('stafakademik');
        $this->postJson('/api/v1/announcements', ['title' => 'ab', 'body' => 'x'])->assertStatus(422);
        $this->postJson('/api/v1/announcements', ['title' => 'Judul sah', 'body' => 'Isi sah', 'audience' => 'hacker'])->assertStatus(422);
        $this->postJson('/api/v1/announcements', ['title' => str_repeat('a', 151), 'body' => 'Isi'])->assertStatus(422);
        $this->assertSame(0, Announcement::count());
    }

    public function test_e02_hanya_penulis_atau_admin_mengubah_dan_menghapus(): void
    {
        $this->masuk('stafakademik');
        $id = $this->postJson('/api/v1/announcements', ['title' => 'Awal', 'body' => 'Isi awal'])->json('data.id');

        $this->masuk('pimpinan');   // pengelola lain bukan penulis: 404
        $this->putJson("/api/v1/announcements/$id", ['title' => 'Diretas', 'body' => 'x x x'])->assertStatus(404);
        $this->deleteJson("/api/v1/announcements/$id")->assertStatus(404);
        $this->masuk($this->mhs);
        $this->putJson("/api/v1/announcements/$id", ['title' => 'Diretas', 'body' => 'x x x'])->assertStatus(403);

        $this->masuk('stafakademik');
        $this->putJson("/api/v1/announcements/$id", ['title' => 'Diubah', 'body' => 'Isi baru', 'audience' => 'mahasiswa'])->assertOk()->assertJsonPath('data.title', 'Diubah');
        $this->masuk('admin');
        $this->deleteJson("/api/v1/announcements/$id")->assertOk();
        $this->assertSame(0, Announcement::count());
        foreach (['announcement.create', 'announcement.update', 'announcement.delete'] as $a) {
            $this->assertSame(1, AuditLog::where('action', $a)->count(), $a);
        }
    }

    // ---- Pengajuan surat ----

    public function test_surat_butuh_login_dan_dibatasi_per_peran(): void
    {
        $this->getJson('/api/v1/letters/mine')->assertStatus(401);
        foreach (['dosen01', 'stafakademik', 'admin', 'dekan'] as $u) {
            $this->masuk($u);
            $this->getJson('/api/v1/letters/mine')->assertStatus(403);
            $this->postJson('/api/v1/letters', ['type' => 'aktif_kuliah', 'purpose' => 'Beasiswa'])->assertStatus(403);
        }
        foreach (['mahasiswa01', 'dosen01', 'pimpinan', 'stafkeuangan', 'dekan'] as $u) {
            $this->masuk($u);
            $this->getJson('/api/v1/letters')->assertStatus(403);
        }
        foreach (['stafakademik', 'stafprodi', 'admin'] as $u) {
            $this->masuk($u);
            $this->getJson('/api/v1/letters')->assertOk();
        }
    }

    /** Surat aktif kuliah butuh KRS periode aktif yang disetujui. */
    private function siapAktif(): void
    {
        $this->ikut($this->mhs, $this->kelas('LTR01'));
    }

    public function test_mahasiswa_mengajukan_surat_dengan_batas_dan_validasi(): void
    {
        $this->siapAktif();
        $this->masuk($this->mhs);
        $this->postJson('/api/v1/letters', ['type' => 'bebas', 'purpose' => 'Beasiswa kampus'])->assertStatus(422);
        $this->postJson('/api/v1/letters', ['type' => 'aktif_kuliah', 'purpose' => 'x'])->assertStatus(422);
        $this->postJson('/api/v1/letters', ['type' => 'aktif_kuliah', 'purpose' => 'Beasiswa kampus', 'status' => 'selesai', 'letter_number' => '001'])->assertCreated()
            ->assertJsonPath('data.status', 'diproses')->assertJsonPath('data.letterNumber', null);
        $this->postJson('/api/v1/letters', ['type' => 'kelakuan_baik', 'purpose' => 'Melamar kerja'])->assertCreated();
        $this->postJson('/api/v1/letters', ['type' => 'lainnya', 'purpose' => 'Keperluan lain'])->assertCreated();
        $this->postJson('/api/v1/letters', ['type' => 'lainnya', 'purpose' => 'Keperluan keempat'])->assertStatus(422);
        $this->getJson('/api/v1/letters/mine')->assertOk()->assertJsonCount(3, 'data.items');
        $this->assertSame(1, UserNotification::where('user_id', User::where('username', 'stafakademik')->value('id'))->where('kind', 'surat')->where('title', 'Pengajuan surat baru')->count() > 0 ? 1 : 0);
    }

    public function test_surat_hanya_milik_sendiri(): void
    {
        $lain = User::factory()->create(['role' => 'mahasiswa', 'username' => 'mhs-lain']);
        LetterRequest::create(['student_id' => $lain->id, 'type' => 'aktif_kuliah', 'purpose' => 'Punya orang lain', 'status' => 'diproses']);
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/letters/mine')->assertOk()->assertJsonCount(0, 'data.items');
    }

    public function test_alur_status_surat_dan_penomoran(): void
    {
        $this->siapAktif();
        $this->masuk($this->mhs);
        $a = $this->postJson('/api/v1/letters', ['type' => 'aktif_kuliah', 'purpose' => 'Beasiswa kampus'])->json('data.id');
        $b = $this->postJson('/api/v1/letters', ['type' => 'kelakuan_baik', 'purpose' => 'Melamar kerja'])->json('data.id');
        $c = $this->postJson('/api/v1/letters', ['type' => 'lainnya', 'purpose' => 'Keperluan lain'])->json('data.id');
        $this->postJson("/api/v1/letters/$a/decision", ['action' => 'selesai'])->assertStatus(403);   // mahasiswa tidak memutuskan

        $this->masuk('stafakademik');
        $this->postJson("/api/v1/letters/$a/decision", ['action' => 'diambil'])->assertStatus(409);        // belum selesai
        $this->postJson("/api/v1/letters/$a/decision", ['action' => 'lompat'])->assertStatus(422);
        $this->postJson("/api/v1/letters/$a/decision", ['action' => 'tolak'])->assertStatus(422);          // alasan wajib
        $n1 = $this->postJson("/api/v1/letters/$a/decision", ['action' => 'selesai'])->assertOk()->json('data.letterNumber');
        $n2 = $this->postJson("/api/v1/letters/$b/decision", ['action' => 'selesai', 'note' => 'Ambil di loket 2'])->assertOk()->json('data.letterNumber');
        $this->assertMatchesRegularExpression('#^001/SKET/ITI/\d{2}/\d{4}$#', $n1);
        $this->assertMatchesRegularExpression('#^002/SKET/ITI/\d{2}/\d{4}$#', $n2);
        $this->postJson("/api/v1/letters/$a/decision", ['action' => 'selesai'])->assertStatus(409);         // tidak bisa dua kali
        $this->postJson("/api/v1/letters/$a/decision", ['action' => 'tolak', 'note' => 'x'])->assertStatus(409);
        $this->postJson("/api/v1/letters/$a/decision", ['action' => 'diambil'])->assertOk()->assertJsonPath('data.status', 'diambil');
        $this->postJson("/api/v1/letters/$c/decision", ['action' => 'tolak', 'note' => 'Data tidak lengkap'])->assertOk()->assertJsonPath('data.status', 'ditolak')->assertJsonPath('data.letterNumber', null);
        $this->postJson("/api/v1/letters/$c/decision", ['action' => 'selesai'])->assertStatus(409);

        $this->getJson('/api/v1/letters?status=ditolak')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.studentName', $this->mhs->name);
        $this->getJson('/api/v1/letters?q='.urlencode($this->mhs->name))->assertOk()->assertJsonCount(3, 'data');
        $this->assertSame(4, AuditLog::where('action', 'letter.decide')->count());
        $this->assertGreaterThanOrEqual(3, UserNotification::where('user_id', $this->mhs->id)->where('kind', 'surat')->count());
    }

    public function test_basis_data_menolak_surat_selesai_tanpa_nomor(): void
    {
        $l = LetterRequest::create(['student_id' => $this->mhs->id, 'type' => 'aktif_kuliah', 'purpose' => 'Beasiswa kampus', 'status' => 'diproses']);
        $this->expectException(QueryException::class);
        DB::table('letter_requests')->where('id', $l->id)->update(['status' => 'selesai']);
    }

    // ---- Kartu ujian ----

    public function test_kartu_ujian_hanya_mahasiswa_dengan_jenis_valid(): void
    {
        $this->getJson('/api/v1/exam-card/mine?kind=uts')->assertStatus(401);
        $this->masuk('dosen01');
        $this->getJson('/api/v1/exam-card/mine?kind=uts')->assertStatus(403);
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/exam-card/mine')->assertStatus(422);
        $this->getJson('/api/v1/exam-card/mine?kind=uas2')->assertStatus(422);
        $this->getJson('/api/v1/exam-card/mine?kind=uts')->assertOk()->assertJsonPath('data.printable', false)->assertJsonCount(0, 'data.classes');
    }

    public function test_t01_kelayakan_kartu_dihitung_dari_presensi(): void
    {
        $baik = $this->kelas('TI201');
        $buruk = $this->kelas('TI202');
        $kosong = $this->kelas('TI203');
        foreach ([$baik, $buruk, $kosong] as $k) {
            $this->ikut($this->mhs, $k);
        }
        foreach ([[$baik, ['hadir', 'hadir', 'hadir', 'alpa']], [$buruk, ['hadir', 'alpa', 'alpa', 'alpa']]] as [$k, $rows]) {
            foreach ($rows as $i => $status) {
                $m = ClassMeeting::create(['class_id' => $k->id, 'number' => $i + 1, 'meeting_date' => now()->subDays(20 - $i)->toDateString(), 'start_minute' => 480, 'end_minute' => 600, 'closed_at' => now()->subDays(20 - $i), 'created_by' => $this->dosen->id]);
                Attendance::create(['meeting_id' => $m->id, 'student_id' => $this->mhs->id, 'status' => $status, 'recorded_by' => $this->dosen->id]);
            }
        }

        $this->masuk($this->mhs);
        $res = $this->getJson('/api/v1/exam-card/mine?kind=uas')->assertOk()->assertJsonPath('data.printable', true)->assertJsonPath('data.blockedByBilling', false);
        $by = collect($res->json('data.classes'))->keyBy('courseCode');
        $this->assertTrue($by['TI201']['eligible']);       // 75% tepat di batas
        $this->assertFalse($by['TI202']['eligible']);      // 25%
        $this->assertTrue($by['TI203']['eligible']);       // belum ada pertemuan selesai
        $this->assertStringStartsWith('UAS-', $res->json('data.cardNumber'));
    }

    public function test_rekap_kelas_menahan_ujian_karena_presensi(): void
    {
        $k = $this->kelas('TI401');
        $this->ikut($this->mhs, $k);
        foreach (['hadir', 'alpa', 'alpa', 'alpa'] as $i => $status) {
            $m = ClassMeeting::create(['class_id' => $k->id, 'number' => $i + 1, 'meeting_date' => now()->subDays(20 - $i)->toDateString(), 'start_minute' => 480, 'end_minute' => 600, 'closed_at' => now()->subDays(20 - $i), 'created_by' => $this->dosen->id]);
            Attendance::create(['meeting_id' => $m->id, 'student_id' => $this->mhs->id, 'status' => $status, 'recorded_by' => $this->dosen->id]);
        }

        $this->masuk($this->dosen);
        $res = $this->getJson("/api/v1/class-offerings/{$k->id}/attendance")->assertOk()
            ->assertJsonPath('data.examBlockedCount', 1)
            ->assertJsonPath('data.students.0.examAllowed', false)
            ->assertJsonPath('data.students.0.examBlockReasons', ['presensi']);
        $this->assertFalse($res->json('data.students.0.eligible'));
    }

    public function test_rekap_kelas_tanpa_pertemuan_selesai_tidak_menahan_ujian(): void
    {
        $k = $this->kelas('TI402');
        $this->ikut($this->mhs, $k);

        $this->masuk($this->dosen);
        $this->getJson("/api/v1/class-offerings/{$k->id}/attendance")->assertOk()
            ->assertJsonPath('data.examBlockedCount', 0)
            ->assertJsonPath('data.students.0.examAllowed', true)
            ->assertJsonPath('data.students.0.examBlockReasons', []);
    }

    public function test_tagihan_belum_lunas_menahan_ujian_hanya_terlihat_staf_yang_berhak(): void
    {
        $k = $this->kelas('TI403');
        $this->ikut($this->mhs, $k);
        Invoice::create(['student_id' => $this->mhs->id, 'period_id' => $this->period->id, 'status' => Invoice::TERBIT, 'total' => 1000000]);

        // Dosen tidak boleh mengetahui status tagihan: hanya presensi yang dipakai.
        $this->masuk($this->dosen);
        $this->getJson("/api/v1/class-offerings/{$k->id}/attendance")->assertOk()
            ->assertJsonPath('data.students.0.examAllowed', true)
            ->assertJsonPath('data.students.0.examBlockReasons', []);

        $this->masuk('stafakademik');
        $this->getJson("/api/v1/class-offerings/{$k->id}/attendance")->assertOk()
            ->assertJsonPath('data.examBlockedCount', 1)
            ->assertJsonPath('data.students.0.examAllowed', false)
            ->assertJsonPath('data.students.0.examBlockReasons', ['tagihan']);
    }

    public function test_kartu_tertahan_bila_tagihan_belum_lunas(): void
    {
        $this->ikut($this->mhs, $this->kelas('TI201'));
        Invoice::create(['student_id' => $this->mhs->id, 'period_id' => $this->period->id, 'status' => Invoice::TERBIT, 'total' => 1000000]);
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/exam-card/mine?kind=uts')->assertOk()->assertJsonPath('data.blockedByBilling', true)->assertJsonPath('data.printable', false);
    }

    public function test_krs_belum_disetujui_tidak_memuat_kartu(): void
    {
        $this->ikut($this->mhs, $this->kelas('TI201'), 'diajukan');
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/exam-card/mine?kind=uts')->assertOk()->assertJsonCount(0, 'data.classes')->assertJsonPath('data.printable', false);
    }

    // ---- Beranda ----

    #[DataProvider('semuaUsername')]
    public function test_beranda_tersedia_untuk_semua_role(string $u): void
    {
        $this->masuk($u);
        $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonStructure(['data' => ['period', 'unreadNotifications', 'announcements', 'today', 'tasks']]);
    }

    public function test_beranda_mahasiswa_memuat_jadwal_hari_ini_dan_ringkasan(): void
    {
        $k = $this->kelas('TI201');
        $this->ikut($this->mhs, $k);
        Invoice::create(['student_id' => $this->mhs->id, 'period_id' => $this->period->id, 'status' => Invoice::TERBIT, 'total' => 500000]);

        $this->masuk($this->mhs);
        $res = $this->getJson('/api/v1/dashboard')->assertOk()
            ->assertJsonPath('data.student.krsStatus', 'disetujui')->assertJsonPath('data.student.billing.state', 'belum_bayar')
            ->assertJsonPath('data.student.billing.remaining', 500000)->assertJsonPath('data.student.gpa', null);
        $this->assertSame('TI201', $res->json('data.today.0.courseCode'));
        $this->assertArrayNotHasKey('student', $this->tapi('dosen01'));

        $this->masuk($this->dosen);
        $this->assertSame('TI201', $this->getJson('/api/v1/dashboard')->json('data.today.0.courseCode'));
    }

    private function tapi(string $u): array
    {
        $this->masuk($u);

        return $this->getJson('/api/v1/dashboard')->assertOk()->json('data');
    }

    public function test_beranda_staf_memuat_tugas_menunggu(): void
    {
        LetterRequest::create(['student_id' => $this->mhs->id, 'type' => 'aktif_kuliah', 'purpose' => 'Beasiswa kampus', 'status' => 'diproses']);
        $this->masuk('stafakademik');
        $tasks = $this->getJson('/api/v1/dashboard')->assertOk()->json('data.tasks');
        $this->assertSame('/akademik/surat', $tasks[0]['url']);
        $this->assertSame(1, $tasks[0]['count']);
        $this->assertSame([], $this->tapi('pimpinan')['tasks']);
    }
}
