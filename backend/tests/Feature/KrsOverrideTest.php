<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\Course;
use App\Models\Krs;
use App\Models\Room;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Pembatalan KRS yang sudah disetujui (Mahasiswa) dan override Staf Akademik (T-01, E-01, E-03, R-01). */
#[Group('stride')]
class KrsOverrideTest extends TestCase
{
    use RefreshDatabase;

    private StudyProgram $ti;

    private StudyProgram $si;

    private AcademicPeriod $period;

    private User $mhs;

    private User $dosen;

    private Room $room;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $this->si = StudyProgram::where('code', 'SI')->firstOrFail();
        $this->period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->room = Room::create(['code' => 'R-1', 'name' => 'Ruang 1', 'capacity' => 60]);
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function kelas(int $sks = 3, int $kuota = 40, ?StudyProgram $prodi = null, ?int $hari = null, int $mulai = 480, int $selesai = 600, ?Course $mk = null): ClassOffering
    {
        $prodi ??= $this->ti;
        $mk ??= Course::create(['code' => 'O'.(++$this->seq), 'name' => 'MK O'.$this->seq, 'credits' => $sks, 'study_program_id' => $prodi->id]);
        $k = ClassOffering::create([
            'course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => $this->dosen->id,
            'study_program_id' => $prodi->id, 'name' => 'A'.$this->seq, 'quota' => $kuota,
        ]);
        if ($hari !== null) {
            ClassSchedule::create(['class_id' => $k->id, 'day' => $hari, 'start_minute' => $mulai, 'end_minute' => $selesai, 'room_id' => $this->room->id]);
        }

        return $k;
    }

    /** KRS disetujui penuh berisi kelas-kelas ini; kursi ditahan. */
    private function disetujui(User $mhs, array $kelas, string $status = 'disetujui'): Krs
    {
        $krs = Krs::create(['student_id' => $mhs->id, 'period_id' => $this->period->id, 'status' => $status]);
        foreach ($kelas as $k) {
            DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $k->id]);
            ClassOffering::whereKey($k->id)->increment('filled');
        }

        return $krs;
    }

    private function terisi(ClassOffering $k): int
    {
        return (int) ClassOffering::whereKey($k->id)->value('filled');
    }

    private function batal(array $body = ['reason' => 'Salah memilih kelas'])
    {
        return $this->postJson('/api/v1/krs/mine/cancel', $body);
    }

    private function override(Krs $krs, string $aksi, ClassOffering $k, string $alasan = 'Persetujuan dekan fakultas')
    {
        return $this->postJson("/api/v1/krs/{$krs->id}/override", ['action' => $aksi, 'classId' => $k->id, 'reason' => $alasan]);
    }

    // ---- Hak akses ----

    public function test_butuh_login(): void
    {
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/krs/mine/cancel', [])->assertStatus(401);
        $this->postJson('/api/v1/krs/'.Str::ulid().'/override', [])->assertStatus(401);
    }

    #[DataProvider('role')]
    public function test_matriks_izin_batal_dan_override(string $username, int $batal, int $override): void
    {
        $this->masuk($username);
        // Body kosong: yang lolos izin berhenti di validasi (422) atau data (404/409); yang ditolak izin 403.
        $this->assertSame($batal === 403, $this->postJson('/api/v1/krs/mine/cancel', [])->status() === 403);
        $this->assertSame($override === 403, $this->postJson('/api/v1/krs/'.Str::ulid().'/override', [])->status() === 403);
    }

    public static function role(): array
    {
        return [
            'mahasiswa' => ['mahasiswa01', 200, 403], 'dosen' => ['dosen01', 403, 403], 'staf akademik' => ['stafakademik', 403, 200],
            'staf prodi' => ['stafprodi', 403, 403], 'admin' => ['admin', 403, 403], 'pimpinan' => ['pimpinan', 403, 403],
        ];
    }

    // ---- Pembatalan oleh Mahasiswa ----

    public function test_batal_krs_disetujui_melepas_kursi_dan_kembali_draf(): void
    {
        $a = $this->kelas();
        $b = $this->kelas();
        $krs = $this->disetujui($this->mhs, [$a, $b]);
        $krs->forceFill(['pa_note' => 'oke', 'pa_decided_at' => now()])->save();

        $this->masuk($this->mhs);
        $this->batal()->assertOk()->assertJsonPath('data.status', 'draf');
        $this->assertSame(0, $this->terisi($a));
        $this->assertSame(0, $this->terisi($b));
        $krs->refresh();
        $this->assertNull($krs->pa_note);
        $this->assertNull($krs->pa_decided_at);
        $this->assertSame(2, $krs->classes()->count());       // pilihan tetap ada di draf

        $log = AuditLog::where('action', 'krs.cancel')->sole();
        $this->assertSame('Salah memilih kelas', $log->reason);
        $this->assertSame('disetujui', $log->old_values['status']);
    }

    public function test_batal_butuh_alasan_dan_status_disetujui(): void
    {
        $a = $this->kelas();
        $krs = $this->disetujui($this->mhs, [$a], 'diajukan');
        $this->masuk($this->mhs);
        $this->batal([])->assertStatus(422);
        $this->batal(['reason' => 'abc'])->assertStatus(422);
        $this->batal()->assertStatus(409)->assertJsonPath('error.type', 'invalid_status');
        $krs->update(['status' => 'draf']);
        $this->batal()->assertStatus(409);
        $this->assertSame(1, $this->terisi($a));
    }

    public function test_batal_hanya_pada_jendela_krs_atau_jendela_perubahan(): void
    {
        $a = $this->kelas();
        $this->disetujui($this->mhs, [$a]);
        $this->period->update(['krs_close_at' => now()->subHour()]);
        $this->masuk($this->mhs);
        $this->batal()->assertStatus(409)->assertJsonPath('error.type', 'krs_closed');
        $this->assertSame(1, $this->terisi($a));

        $this->period->update(['krs_change_open_at' => now()->subHour(), 'krs_change_close_at' => now()->addHour()]);
        $this->batal()->assertOk();
        $this->assertSame(0, $this->terisi($a));
    }

    public function test_batal_ditolak_bila_kelas_sudah_berjalan(): void
    {
        $a = $this->kelas();
        $krs = $this->disetujui($this->mhs, [$a]);
        $p = ClassMeeting::create(['class_id' => $a->id, 'number' => 1, 'meeting_date' => '2026-12-01', 'start_minute' => 480, 'end_minute' => 600, 'created_by' => $this->dosen->id]);
        Attendance::create(['meeting_id' => $p->id, 'student_id' => $this->mhs->id, 'status' => 'hadir', 'recorded_by' => $this->dosen->id]);
        $this->masuk($this->mhs);
        $this->batal()->assertStatus(409)->assertJsonPath('error.type', 'krs_in_use');
        $this->assertSame('disetujui', $krs->fresh()->status);
        $this->assertSame(1, $this->terisi($a));
        $this->assertSame(0, AuditLog::where('action', 'krs.cancel')->count());
    }

    public function test_batal_ditolak_bila_sudah_ada_nilai(): void
    {
        $a = $this->kelas();
        $this->disetujui($this->mhs, [$a]);
        DB::table('class_grades')->insert(['id' => (string) Str::ulid(), 'class_id' => $a->id, 'student_id' => $this->mhs->id, 'final_score' => 80, 'letter' => 'AB', 'points' => 3.5, 'created_at' => now(), 'updated_at' => now()]);
        $this->masuk($this->mhs);
        $this->batal()->assertStatus(409)->assertJsonPath('error.type', 'krs_in_use');
    }

    // ---- Override Staf Akademik: tambah ----

    public function test_override_tambah_melewati_jendela_prasyarat_dan_kuota(): void
    {
        $a = $this->kelas();
        $krs = $this->disetujui($this->mhs, [$a]);
        $this->period->update(['krs_close_at' => now()->subDay()]);                  // jendela tutup
        $penuh = $this->kelas(3, 1);
        ClassOffering::whereKey($penuh->id)->update(['filled' => 1]);                   // kuota penuh
        $pra = Course::create(['code' => 'PRA'.$this->seq, 'name' => 'Prasyarat', 'credits' => 3, 'study_program_id' => $this->ti->id]);
        $penuh->course->prerequisites()->attach($pra->id);                              // prasyarat belum lulus

        $this->masuk('stafakademik');
        $this->override($krs, 'add', $penuh)->assertOk()->assertJsonCount(2, 'data.classes');
        $this->assertSame(2, $this->terisi($penuh));                                    // melewati kuota 1
        $this->assertSame(2, (int) ClassOffering::whereKey($penuh->id)->value('quota'));  // kuota naik satu
        $log = AuditLog::where('action', 'krs.override')->sole();
        $this->assertSame('Persetujuan dekan fakultas', $log->reason);
        $this->assertTrue($log->new_values['overQuota']);
        $this->assertSame(1, $log->new_values['quotaBefore']);
        $this->assertFalse($log->new_values['prerequisitesMet']);
        $this->assertSame('add', $log->new_values['action']);
        $this->assertCount(1, $log->old_values['classIds']);
        $this->assertCount(2, $log->new_values['classIds']);
    }

    public function test_override_tidak_melewati_batas_mutlak_24_sks(): void
    {
        $ks = [];
        for ($i = 0; $i < 7; $i++) {
            $ks[] = $this->kelas(3);                                                    // 21 SKS
        }
        $krs = $this->disetujui($this->mhs, $ks);
        $this->masuk('stafakademik');
        $this->override($krs, 'add', $this->kelas(3))->assertOk();                      // 24 SKS tepat: boleh
        $this->override($krs, 'add', $this->kelas(1))->assertStatus(422)->assertJsonValidationErrors(['classId'], 'error.details');
        $this->assertSame(8, $krs->classes()->count());
    }

    public function test_override_tidak_melewati_bentrok_duplikat_dan_prodi(): void
    {
        $a = $this->kelas(3, 40, null, 1, 480, 600);
        $krs = $this->disetujui($this->mhs, [$a]);
        $this->masuk('stafakademik');
        $this->override($krs, 'add', $this->kelas(3, 40, null, 1, 540, 660))->assertStatus(422);             // bentrok jadwal
        $this->override($krs, 'add', $this->kelas(3, 40, null, null, 480, 600, $a->course))->assertStatus(422); // mata kuliah sama
        $this->override($krs, 'add', $this->kelas(3, 40, $this->si))->assertStatus(422);                        // bukan prodi mahasiswa
        $this->override($krs, 'add', $a)->assertStatus(422);                                                    // sudah ada
        $this->postJson("/api/v1/krs/{$krs->id}/override", ['action' => 'add', 'classId' => (string) Str::ulid(), 'reason' => 'kelas tidak ada'])->assertStatus(422);
        $this->assertSame(1, $krs->classes()->count());
        $this->assertSame(0, AuditLog::where('action', 'krs.override')->count());
    }

    public function test_override_butuh_alasan_aksi_valid_dan_status_disetujui(): void
    {
        $a = $this->kelas();
        $b = $this->kelas();
        $krs = $this->disetujui($this->mhs, [$a], 'disetujui_pa');
        $this->masuk('stafakademik');
        $this->override($krs, 'add', $b)->assertStatus(409)->assertJsonPath('error.type', 'invalid_status');
        $krs->update(['status' => 'disetujui']);
        $this->override($krs, 'add', $b, 'abc')->assertStatus(422);
        $this->postJson("/api/v1/krs/{$krs->id}/override", ['action' => 'ganti', 'classId' => $b->id, 'reason' => 'alasan cukup'])->assertStatus(422);
        $this->postJson("/api/v1/krs/{$krs->id}/override", ['action' => 'add', 'classId' => $b->id])->assertStatus(422);
        $this->postJson('/api/v1/krs/'.Str::ulid().'/override', ['action' => 'add', 'classId' => $b->id, 'reason' => 'alasan cukup'])->assertStatus(404);
        $this->period->update(['status' => 'selesai']);
        $this->override($krs, 'add', $b)->assertStatus(409)->assertJsonPath('error.type', 'period_closed');
    }

    // ---- Override: lepas ----

    public function test_override_lepas_kelas_melepas_kursi_dan_tercatat(): void
    {
        $a = $this->kelas();
        $b = $this->kelas();
        $krs = $this->disetujui($this->mhs, [$a, $b]);
        $this->masuk('stafakademik');
        $this->override($krs, 'remove', $b, 'Mata kuliah dibatalkan fakultas')->assertOk()->assertJsonCount(1, 'data.classes');
        $this->assertSame(0, $this->terisi($b));
        $this->assertSame(1, $this->terisi($a));
        $this->assertSame('remove', AuditLog::where('action', 'krs.override')->sole()->new_values['action']);

        $this->override($krs, 'remove', $b)->assertStatus(422);                         // sudah tidak ada
        $this->override($krs, 'remove', $a)->assertStatus(422);                         // kelas terakhir
        $this->assertSame(1, $krs->classes()->count());
    }

    public function test_override_lepas_ditolak_bila_kelas_sudah_berjalan(): void
    {
        $a = $this->kelas();
        $b = $this->kelas();
        $krs = $this->disetujui($this->mhs, [$a, $b]);
        DB::table('class_grades')->insert(['id' => (string) Str::ulid(), 'class_id' => $b->id, 'student_id' => $this->mhs->id, 'final_score' => 70, 'letter' => 'B', 'points' => 3.0, 'created_at' => now(), 'updated_at' => now()]);
        $this->masuk('stafakademik');
        $this->override($krs, 'remove', $b)->assertStatus(409)->assertJsonPath('error.type', 'krs_in_use');
        $this->assertSame(2, $krs->classes()->count());
        $this->assertSame(1, $this->terisi($b));
    }
}
