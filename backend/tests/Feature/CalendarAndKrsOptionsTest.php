<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicEvent;
use App\Models\AcademicPeriod;
use App\Models\AdvisorAssignment;
use App\Models\AuditLog;
use App\Models\ClassGrade;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\Course;
use App\Models\Curriculum;
use App\Models\Krs;
use App\Models\Room;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Pilihan KRS dengan prasyarat dan batas semester (T-01, E-01), jadwal akademik (kalender kegiatan, E-01, R-02),
 * dan jadwal pembelajaran 16 pertemuan (I-01).
 */
#[Group('stride')]
class CalendarAndKrsOptionsTest extends TestCase
{
    use RefreshDatabase;

    private StudyProgram $ti;

    private AcademicPeriod $period;

    private User $dosen;

    private User $mhs;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $this->period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
            'class_start_at' => '2027-01-04 00:00:00', 'class_end_at' => '2027-04-30 00:00:00',
        ]);
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        AdvisorAssignment::create(['student_id' => $this->mhs->id, 'lecturer_id' => $this->dosen->id]);
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function mk(string $kode, int $semester, ?Curriculum $kur = null): Course
    {
        $c = Course::create(['code' => $kode, 'name' => 'MK '.$kode, 'credits' => 3, 'study_program_id' => $this->ti->id]);
        $kur ??= Curriculum::firstOrCreate(['study_program_id' => $this->ti->id, 'name' => 'K', 'year' => 2026], ['status' => 'aktif']);
        $kur->courses()->attach($c->id, ['semester' => $semester, 'type' => 'wajib']);

        return $c;
    }

    private function kelas(Course $mk, array $slots = []): ClassOffering
    {
        $k = ClassOffering::create([
            'course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => $this->dosen->id,
            'study_program_id' => $this->ti->id, 'name' => 'A', 'quota' => 40,
        ]);
        $room = Room::firstOrCreate(['code' => 'R1'], ['name' => 'R1', 'capacity' => 40]);
        foreach ($slots as [$day, $start, $end]) {
            ClassSchedule::create(['class_id' => $k->id, 'day' => $day, 'start_minute' => $start, 'end_minute' => $end, 'room_id' => $room->id]);
        }

        return $k;
    }

    // ---- Pilihan KRS: prasyarat dan semester ----

    public function test_pilihan_krs_hanya_untuk_mahasiswa(): void
    {
        foreach (['admin', 'stafakademik', 'stafprodi', 'dosen01', 'pimpinan', 'stafkeuangan'] as $u) {
            $this->masuk($u);
            $this->getJson('/api/v1/krs/mine/options')->assertStatus(403);
        }
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/krs/mine/options')->assertStatus(401);
    }

    public function test_pilihan_menampilkan_prasyarat_dan_batas_semester(): void
    {
        $this->mhs->forceFill(['entry_year' => 2025])->save(); // 2026/2027 ganjil = semester 3
        $dasar = $this->mk('TI101', 1);
        $lanjut = $this->mk('TI301', 3);
        $lanjut->prerequisites()->sync([$dasar->id]);
        $atas = $this->mk('TI501', 5);
        $this->kelas($dasar);
        $this->kelas($lanjut);
        $this->kelas($atas);

        $this->masuk($this->mhs);
        $res = $this->getJson('/api/v1/krs/mine/options')->assertOk()->assertJsonPath('data.studentSemester', 3);
        $rows = collect($res->json('data.classes'))->keyBy('courseCode');

        $this->assertTrue($rows['TI101']['eligible']);
        $this->assertFalse($rows['TI301']['eligible']);
        $this->assertFalse($rows['TI301']['prerequisites'][0]['passed']);
        $this->assertStringContainsString('Selesaikan dulu', $rows['TI301']['reasons'][0]);
        $this->assertSame(5, $rows['TI501']['minSemester']);
        $this->assertFalse($rows['TI501']['eligible']);
        $this->assertStringContainsString('semester 5', $rows['TI501']['reasons'][0]);

        // Setelah lulus prasyarat, kelas lanjutan boleh dipilih.
        $lalu = ClassOffering::create(['course_id' => $dasar->id, 'period_id' => AcademicPeriod::create(['academic_year' => '2025/2026', 'semester' => 'genap', 'status' => 'selesai'])->id, 'lecturer_id' => $this->dosen->id, 'study_program_id' => $this->ti->id, 'name' => 'A', 'quota' => 40]);
        ClassGrade::create(['class_id' => $lalu->id, 'student_id' => $this->mhs->id, 'final_score' => 80, 'letter' => 'B', 'points' => 3.0]);
        $res = $this->getJson('/api/v1/krs/mine/options')->assertOk();
        $this->assertTrue(collect($res->json('data.classes'))->firstWhere('courseCode', 'TI301')['eligible']);
    }

    public function test_simpan_krs_menolak_mata_kuliah_semester_atas(): void
    {
        $this->mhs->forceFill(['entry_year' => 2025])->save();
        $atas = $this->kelas($this->mk('TI501', 5));
        $bawah = $this->kelas($this->mk('TI101', 1));

        $this->masuk($this->mhs);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => [$atas->id]])->assertStatus(422)->assertJsonValidationErrors(['classIds.0'], 'error.details');
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => [$bawah->id]])->assertOk();
    }

    public function test_mahasiswa_semester_lima_boleh_mengambil_mata_kuliah_semester_lima(): void
    {
        $this->mhs->forceFill(['entry_year' => 2024])->save(); // semester 5
        $atas = $this->kelas($this->mk('TI501', 5));
        $this->masuk($this->mhs);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => [$atas->id]])->assertOk();
    }

    public function test_tanpa_angkatan_batas_semester_tidak_diterapkan(): void
    {
        $atas = $this->kelas($this->mk('TI501', 5));
        $this->masuk($this->mhs);
        $this->assertNull($this->mhs->fresh()->entry_year);
        $this->getJson('/api/v1/krs/mine/options')->assertOk()->assertJsonPath('data.studentSemester', null);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => [$atas->id]])->assertOk();
    }

    public function test_semester_genap_dihitung_dari_angkatan(): void
    {
        $this->period->update(['academic_year' => '2026/2027', 'semester' => 'genap']);
        $this->mhs->forceFill(['entry_year' => 2024])->save(); // (2026-2024)*2+2 = 6
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/krs/mine/options')->assertOk()->assertJsonPath('data.studentSemester', 6);
    }

    public function test_angkatan_diatur_lewat_akun_dan_divalidasi(): void
    {
        $this->masuk('admin');
        $base = ['username' => 'mhs-baru', 'name' => 'Mhs Baru', 'role' => 'mahasiswa', 'studyProgramId' => $this->ti->id, 'password' => 'password123'];
        $this->postJson('/api/v1/users', $base + ['entryYear' => 1999])->assertStatus(422);
        $this->postJson('/api/v1/users', $base + ['entryYear' => 2024])->assertStatus(201)->assertJsonPath('data.entryYear', 2024);

        $dosen = ['username' => 'dosen-baru', 'name' => 'Dosen', 'role' => 'dosen', 'studyProgramId' => $this->ti->id, 'password' => 'password123', 'entryYear' => 2024];
        $this->postJson('/api/v1/users', $dosen)->assertStatus(201)->assertJsonPath('data.entryYear', null);

        $id = User::where('username', 'mhs-baru')->value('id');
        $this->patchJson("/api/v1/users/{$id}", ['entryYear' => 2023])->assertOk()->assertJsonPath('data.entryYear', 2023);
        $this->patchJson("/api/v1/users/{$id}", ['entryYear' => 3000])->assertStatus(422);
    }

    // ---- Jadwal akademik ----

    public static function aksesProvider(): array
    {
        return [
            'admin' => ['admin', 403], 'staf_akademik' => ['stafakademik', 201], 'staf_prodi' => ['stafprodi', 403],
            'dosen' => ['dosen01', 403], 'mahasiswa' => ['mahasiswa01', 403], 'pimpinan' => ['pimpinan', 403], 'staf_keuangan' => ['stafkeuangan', 403],
        ];
    }

    #[DataProvider('aksesProvider')]
    public function test_semua_role_membaca_hanya_staf_akademik_menulis(string $username, int $write): void
    {
        $this->masuk($username);
        $this->getJson('/api/v1/academic-events')->assertOk();
        $this->postJson('/api/v1/academic-events', ['title' => 'Seminar', 'kind' => 'seminar', 'startDate' => '2027-02-01', 'endDate' => '2027-02-01'])->assertStatus($write);
    }

    public function test_jadwal_akademik_butuh_login(): void
    {
        $this->getJson('/api/v1/academic-events')->assertStatus(401);
        $this->postJson('/api/v1/academic-events', [])->assertStatus(401);
        $this->getJson('/api/v1/schedule/learning')->assertStatus(401);
    }

    public function test_tambah_ubah_hapus_kegiatan_diaudit(): void
    {
        $this->masuk('stafakademik');
        $id = $this->postJson('/api/v1/academic-events', ['title' => 'Seminar Nasional', 'kind' => 'seminar', 'startDate' => '2027-02-01', 'endDate' => '2027-02-02', 'description' => 'Aula'])
            ->assertStatus(201)->json('data.id');
        $this->putJson("/api/v1/academic-events/{$id}", ['title' => 'Seminar Nasional 2027', 'kind' => 'seminar', 'startDate' => '2027-02-03', 'endDate' => '2027-02-03'])
            ->assertOk()->assertJsonPath('data.startDate', '2027-02-03');
        $this->deleteJson("/api/v1/academic-events/{$id}")->assertOk();
        $this->assertSame(0, AcademicEvent::count());
        $this->putJson("/api/v1/academic-events/{$id}", ['title' => 'x y z', 'kind' => 'seminar', 'startDate' => '2027-02-03', 'endDate' => '2027-02-03'])->assertStatus(404);

        foreach (['calendar.event.create', 'calendar.event.update', 'calendar.event.delete'] as $a) {
            $this->assertTrue(AuditLog::where('action', $a)->exists(), "Audit {$a} hilang.");
        }
    }

    public function test_validasi_kegiatan(): void
    {
        $this->masuk('stafakademik');
        $ok = ['title' => 'Seminar', 'kind' => 'seminar', 'startDate' => '2027-02-01', 'endDate' => '2027-02-01'];
        $this->postJson('/api/v1/academic-events', ['kind' => 'rapat'] + $ok)->assertStatus(422);
        $this->postJson('/api/v1/academic-events', ['title' => 'ab'] + $ok)->assertStatus(422);
        $this->postJson('/api/v1/academic-events', ['title' => '  a  '] + $ok)->assertStatus(422);
        $this->postJson('/api/v1/academic-events', ['endDate' => '2027-01-31'] + $ok)->assertStatus(422);
        $this->postJson('/api/v1/academic-events', ['startDate' => '01/02/2027'] + $ok)->assertStatus(422);
        $this->postJson('/api/v1/academic-events', ['endDate' => '2028-12-31'] + $ok)->assertStatus(422);
        $this->assertSame(0, AcademicEvent::count());
    }

    public function test_filter_rentang_tanggal(): void
    {
        AcademicEvent::create(['title' => 'A', 'kind' => 'seminar', 'start_date' => '2027-01-10', 'end_date' => '2027-01-12']);
        AcademicEvent::create(['title' => 'B', 'kind' => 'libur', 'start_date' => '2027-03-01', 'end_date' => '2027-03-01']);
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/academic-events?from=2027-01-12&to=2027-02-01')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'A');
        $this->getJson('/api/v1/academic-events?from=2027-02-01&to=2027-01-01')->assertStatus(422);
    }

    // ---- Jadwal pembelajaran ----

    /** Kelas Senin 08.00-10.00 dan Rabu 08.00-10.00, mulai kuliah Senin 4 Jan 2027. */
    private function kelasMingguan(): ClassOffering
    {
        return $this->kelas($this->mk('TI101', 1), [[1, 480, 600], [3, 480, 600]]);
    }

    private function ikutKrs(User $mhs, ClassOffering $k, string $status = 'diajukan'): void
    {
        $krs = Krs::create(['student_id' => $mhs->id, 'period_id' => $this->period->id, 'status' => $status]);
        DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $k->id]);
    }

    public function test_pertemuan_dinomori_urut_dan_dibatasi_enam_belas(): void
    {
        $k = $this->kelasMingguan();
        $this->ikutKrs($this->mhs, $k);
        $this->masuk($this->mhs);

        $e = collect($this->getJson('/api/v1/schedule/learning')->assertOk()->json('data.entries'));
        $this->assertCount(16, $e);
        $this->assertSame([1, 2, 3], $e->take(3)->pluck('number')->all());
        $this->assertSame(['2027-01-04', '2027-01-06', '2027-01-11'], $e->take(3)->pluck('date')->all());
        $this->assertSame(16, $e->last()['number']);
        $this->assertSame('2027-02-24', $e->last()['date']);
        $this->assertSame('08:00', $e[0]['startTime']);
        $this->assertSame($e->pluck('date')->sort()->values()->all(), $e->pluck('date')->all());
    }

    public function test_libur_dan_cuti_bersama_dilewati_tanpa_menghabiskan_nomor(): void
    {
        $k = $this->kelasMingguan();
        $this->ikutKrs($this->mhs, $k);
        AcademicEvent::create(['title' => 'Libur', 'kind' => 'libur', 'start_date' => '2027-01-04', 'end_date' => '2027-01-05']);
        AcademicEvent::create(['title' => 'Cuti bersama', 'kind' => 'cuti_bersama', 'start_date' => '2027-01-11', 'end_date' => '2027-01-11']);
        AcademicEvent::create(['title' => 'Seminar', 'kind' => 'seminar', 'start_date' => '2027-01-13', 'end_date' => '2027-01-13']);

        $this->masuk($this->mhs);
        $e = collect($this->getJson('/api/v1/schedule/learning')->assertOk()->json('data.entries'));
        $this->assertSame(['2027-01-06', '2027-01-13', '2027-01-18'], $e->take(3)->pluck('date')->all());
        $this->assertSame([1, 2, 3], $e->take(3)->pluck('number')->all());
        $this->assertCount(16, $e);
    }

    public function test_slot_banyak_dalam_seminggu_semuanya_menjadi_pertemuan(): void
    {
        $k = $this->kelas($this->mk('TI101', 1), [[1, 480, 540], [2, 480, 540], [3, 480, 540], [4, 480, 540], [5, 480, 540], [6, 480, 540]]);
        $this->ikutKrs($this->mhs, $k);
        $this->masuk($this->mhs);
        $e = collect($this->getJson('/api/v1/schedule/learning')->assertOk()->json('data.entries'));
        $this->assertCount(16, $e);
        $this->assertSame(['2027-01-04', '2027-01-05', '2027-01-06', '2027-01-07', '2027-01-08', '2027-01-09', '2027-01-11'], $e->take(7)->pluck('date')->all());
    }

    public function test_mahasiswa_hanya_melihat_kelas_krs_miliknya(): void
    {
        $k = $this->kelasMingguan();
        $lain = User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'mhs-lain', 'study_program_id' => $this->ti->id]);
        $this->ikutKrs($this->mhs, $k);

        $this->masuk($lain);
        $this->getJson('/api/v1/schedule/learning')->assertOk()->assertJsonCount(0, 'data.entries');
        $this->masuk($this->mhs);
        $this->assertNotEmpty($this->getJson('/api/v1/schedule/learning')->json('data.entries'));
    }

    public function test_krs_draf_belum_muncul_di_jadwal_pembelajaran(): void
    {
        $this->ikutKrs($this->mhs, $this->kelasMingguan(), 'draf');
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/schedule/learning')->assertOk()->assertJsonCount(0, 'data.entries');
    }

    public function test_dosen_melihat_kelas_yang_diampu_dan_role_lain_ditolak(): void
    {
        $this->kelasMingguan();
        $this->masuk($this->dosen);
        $this->assertCount(16, $this->getJson('/api/v1/schedule/learning')->assertOk()->json('data.entries'));

        foreach (['admin', 'stafakademik', 'stafprodi', 'pimpinan', 'stafkeuangan'] as $u) {
            $this->masuk($u);
            $this->getJson('/api/v1/schedule/learning')->assertStatus(403);
        }
    }

    public function test_periode_tanpa_rentang_kuliah_menghasilkan_daftar_kosong(): void
    {
        $this->ikutKrs($this->mhs, $this->kelasMingguan());
        $this->period->update(['class_start_at' => null, 'class_end_at' => null]);
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/schedule/learning')->assertOk()->assertJsonCount(0, 'data.entries');
    }

    public function test_mengulang_mata_kuliah_memakai_kelas_periode_ini(): void
    {
        $mk = $this->mk('TI101', 1);
        $lama = AcademicPeriod::create(['academic_year' => '2025/2026', 'semester' => 'ganjil', 'status' => 'selesai', 'class_start_at' => '2025-09-01', 'class_end_at' => '2025-12-20']);
        $kelasLama = ClassOffering::create(['course_id' => $mk->id, 'period_id' => $lama->id, 'lecturer_id' => $this->dosen->id, 'study_program_id' => $this->ti->id, 'name' => 'A', 'quota' => 40]);
        $room = Room::firstOrCreate(['code' => 'R1'], ['name' => 'R1', 'capacity' => 40]);
        ClassSchedule::create(['class_id' => $kelasLama->id, 'day' => 2, 'start_minute' => 480, 'end_minute' => 600, 'room_id' => $room->id]);
        ClassGrade::create(['class_id' => $kelasLama->id, 'student_id' => $this->mhs->id, 'final_score' => 40, 'letter' => 'E', 'points' => 0]);

        $baru = $this->kelas($mk, [[1, 480, 600]]);
        $this->ikutKrs($this->mhs, $baru);
        $this->masuk($this->mhs);
        $e = collect($this->getJson('/api/v1/schedule/learning')->assertOk()->json('data.entries'));
        $this->assertSame([$baru->id], $e->pluck('classId')->unique()->values()->all());
        $this->assertGreaterThanOrEqual('2027-01-04', $e->first()['date']);
    }
}
