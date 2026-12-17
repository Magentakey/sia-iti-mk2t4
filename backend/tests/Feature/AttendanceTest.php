<?php

namespace Tests\Feature;

use App\Enums\Role;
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
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Pertemuan dan presensi: buka menurut jam server, kunci setelah jam selesai, koreksi, rekap 75% (T-02, E-01, I-01, R-01). */
#[Group('stride')]
class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private StudyProgram $ti;

    private StudyProgram $si;

    private AcademicPeriod $period;

    private User $dosen;

    private User $m1;

    private User $m2;

    private ClassOffering $kelas;

    private ClassSchedule $senin;   // Senin 08:00-10:00

    private ClassSchedule $rabu;    // Rabu 13:00-15:00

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
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->m1 = User::where('username', 'mahasiswa01')->firstOrFail();
        $this->m2 = User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'mhs2', 'study_program_id' => $this->ti->id]);

        $this->kelas = $this->buatKelas();
        $room = Room::create(['code' => 'T-901', 'name' => 'Teori 901', 'capacity' => 60]);
        $this->senin = $this->slot($this->kelas, 1, 480, 600, $room);
        $this->rabu = $this->slot($this->kelas, 3, 780, 900, $room);
        $this->peserta($this->m1, $this->kelas);
        $this->peserta($this->m2, $this->kelas);
    }

    // ---- Pembantu ----

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    /** Pindah jam server. Tanggal di bulan Desember 2026: Senin 14, Selasa 15, Rabu 16. */
    private function jam(string $waktu): void
    {
        $this->travelTo(CarbonImmutable::parse($waktu, 'Asia/Jakarta'));
    }

    private function buatKelas(?StudyProgram $prodi = null, ?User $dosen = null): ClassOffering
    {
        $mk = Course::create(['code' => 'P'.(++$this->seq), 'name' => 'MK P'.$this->seq, 'credits' => 3, 'study_program_id' => ($prodi ?? $this->ti)->id]);

        return ClassOffering::create([
            'course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => ($dosen ?? $this->dosen)->id,
            'study_program_id' => ($prodi ?? $this->ti)->id, 'name' => 'A', 'quota' => 40,
        ]);
    }

    private function slot(ClassOffering $k, int $hari, int $mulai, int $selesai, Room $room): ClassSchedule
    {
        return ClassSchedule::create(['class_id' => $k->id, 'day' => $hari, 'start_minute' => $mulai, 'end_minute' => $selesai, 'room_id' => $room->id]);
    }

    private function peserta(User $mhs, ClassOffering $k, string $status = 'disetujui'): void
    {
        $krs = Krs::firstOrCreate(['student_id' => $mhs->id, 'period_id' => $k->period_id], ['status' => $status]);
        DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $k->id]);
    }

    /** Buat pertemuan langsung di database (tanpa lewat jam server) untuk menyiapkan riwayat. */
    private function pertemuan(string $tanggal, int $mulai = 480, int $selesai = 600, ?ClassOffering $k = null, ?string $ditutup = null): ClassMeeting
    {
        $k ??= $this->kelas;

        return ClassMeeting::create([
            'class_id' => $k->id, 'number' => (int) ClassMeeting::where('class_id', $k->id)->max('number') + 1, 'meeting_date' => $tanggal,
            'start_minute' => $mulai, 'end_minute' => $selesai, 'closed_at' => $ditutup, 'created_by' => $this->dosen->id,
        ]);
    }

    private function catat(ClassMeeting $m, User $mhs, string $status): void
    {
        Attendance::create(['meeting_id' => $m->id, 'student_id' => $mhs->id, 'status' => $status, 'recorded_by' => $this->dosen->id]);
    }

    private function buka(?ClassOffering $k = null, ?ClassSchedule $s = null)
    {
        return $this->postJson('/api/v1/class-offerings/'.($k ?? $this->kelas)->id.'/meetings', ['slotId' => ($s ?? $this->senin)->id]);
    }

    private function simpan(ClassMeeting|string $m, array $entries)
    {
        return $this->putJson('/api/v1/class-meetings/'.(is_string($m) ? $m : $m->id).'/attendance', ['entries' => $entries]);
    }

    private function entri(User $mhs, string $status): array
    {
        return ['studentId' => $mhs->id, 'status' => $status];
    }

    // ---- Hak akses ----

    public function test_presensi_butuh_login(): void
    {
        $id = '01HZZZZZZZZZZZZZZZZZZZZZZZ';
        $this->getJson("/api/v1/class-offerings/{$id}/meetings")->assertStatus(401);
        $this->postJson("/api/v1/class-offerings/{$id}/meetings", [])->assertStatus(401);
        $this->getJson("/api/v1/class-offerings/{$id}/attendance")->assertStatus(401);
        $this->getJson("/api/v1/class-meetings/{$id}")->assertStatus(401);
        $this->putJson("/api/v1/class-meetings/{$id}/attendance", [])->assertStatus(401);
        $this->postJson("/api/v1/class-meetings/{$id}/close")->assertStatus(401);
        $this->postJson("/api/v1/class-meetings/{$id}/reopen")->assertStatus(401);
        $this->postJson("/api/v1/class-meetings/{$id}/attendance/correction", [])->assertStatus(401);
        $this->getJson('/api/v1/attendance/mine')->assertStatus(401);
    }

    public static function peranProvider(): array
    {
        // [username, baca kelas, kelola (buka/isi/tutup/buka lagi), presensi saya, koreksi]
        return [
            'admin' => ['admin', true, false, false, false],
            'stafakademik' => ['stafakademik', true, false, false, true],
            'stafprodi' => ['stafprodi', true, false, false, false],
            'pimpinan' => ['pimpinan', false, false, false, false],
            'dosen01' => ['dosen01', true, true, false, false],
            'mahasiswa01' => ['mahasiswa01', false, false, true, false],
        ];
    }

    #[DataProvider('peranProvider')]
    public function test_e01_izin_presensi_sesuai_matriks(string $u, bool $baca, bool $kelola, bool $mine, bool $koreksi): void
    {
        $m = $this->pertemuan('2026-12-07');
        $this->jam('2026-12-14 12:00');
        $id = '01HZZZZZZZZZZZZZZZZZZZZZZZ';
        $this->masuk($u);

        $this->getJson("/api/v1/class-offerings/{$this->kelas->id}/meetings")->assertStatus($baca ? 200 : 403);
        $this->getJson("/api/v1/class-offerings/{$this->kelas->id}/attendance")->assertStatus($baca ? 200 : 403);
        $this->getJson("/api/v1/class-meetings/{$m->id}")->assertStatus($baca ? 200 : 403);
        $this->postJson("/api/v1/class-offerings/{$this->kelas->id}/meetings", ['slotId' => $this->senin->id])->assertStatus($kelola ? 422 : 403); // di luar jam kuliah
        $this->putJson("/api/v1/class-meetings/{$m->id}/attendance", ['entries' => [$this->entri($this->m1, 'hadir')]])->assertStatus($kelola ? 409 : 403); // sudah terkunci
        $this->postJson("/api/v1/class-meetings/{$m->id}/close")->assertStatus($kelola ? 409 : 403);
        $this->postJson("/api/v1/class-meetings/{$m->id}/reopen")->assertStatus($kelola ? 409 : 403);
        $this->postJson("/api/v1/class-meetings/{$m->id}/attendance/correction", ['studentId' => $this->m1->id, 'status' => 'hadir', 'reason' => 'Surat sakit'])->assertStatus($koreksi ? 200 : 403);
        $this->getJson('/api/v1/attendance/mine')->assertStatus($mine ? 200 : 403);
        $this->postJson("/api/v1/class-meetings/{$id}/attendance/correction", ['studentId' => $this->m1->id, 'status' => 'hadir', 'reason' => 'Surat sakit'])->assertStatus($koreksi ? 404 : 403);
    }

    // ---- Membuka pertemuan menurut jam server ----

    public function test_buka_pertemuan_selama_jam_slot(): void
    {
        $this->jam('2026-12-14 08:30'); // Senin
        $this->masuk($this->dosen);

        $res = $this->buka()->assertStatus(201);
        $res->assertJsonPath('data.number', 1)->assertJsonPath('data.date', '2026-12-14')->assertJsonPath('data.startTime', '08:00')->assertJsonPath('data.endTime', '10:00')
            ->assertJsonPath('data.state', 'terbuka')->assertJsonPath('data.canEdit', true)->assertJsonCount(2, 'data.students');
        $this->assertSame($this->dosen->id, ClassMeeting::sole()->created_by);
        $this->assertSame(1, AuditLog::where('action', 'attendance.meeting.open')->count());
    }

    public function test_pertemuan_dari_slot_memakai_jam_slot_bukan_kiriman_klien(): void
    {
        $this->jam('2026-12-14 09:00');
        $this->masuk($this->dosen);
        $this->postJson("/api/v1/class-offerings/{$this->kelas->id}/meetings", ['slotId' => $this->senin->id, 'startTime' => '01:00', 'endTime' => '23:00'])->assertStatus(201)
            ->assertJsonPath('data.date', '2026-12-14')->assertJsonPath('data.startTime', '08:00');
    }

    public function test_waktu_buka_dihitung_pada_zona_kampus(): void
    {
        // 08:30 WIB = 01:30 UTC. Server UTC tidak boleh mengira ini belum jam kuliah.
        $this->travelTo(CarbonImmutable::parse('2026-12-14 01:30', 'UTC'));
        $this->masuk($this->dosen);
        $this->buka()->assertStatus(201)->assertJsonPath('data.date', '2026-12-14');
    }

    public function test_buka_ditolak_di_luar_jam_atau_hari_slot(): void
    {
        $this->masuk($this->dosen);
        foreach (['2026-12-14 07:59', '2026-12-14 10:00', '2026-12-14 13:30', '2026-12-15 08:30', '2026-12-13 08:30'] as $waktu) {
            $this->jam($waktu);
            $this->buka()->assertStatus(422)->assertJsonValidationErrors(['slotId'], 'error.details');
        }
        $this->assertSame(0, ClassMeeting::count());
        // Batas dalam: tepat jam mulai dan satu menit sebelum selesai.
        $this->jam('2026-12-14 08:00');
        $this->buka()->assertStatus(201);
    }

    public function test_slot_hari_lain_dan_slot_kelas_lain_ditolak(): void
    {
        $this->masuk($this->dosen);
        $this->jam('2026-12-14 08:30');
        $this->buka(null, $this->rabu)->assertStatus(422);
        $lain = $this->buatKelas();
        $slotLain = $this->slot($lain, 1, 480, 600, Room::create(['code' => 'T-902', 'name' => 'Teori 902', 'capacity' => 60]));
        $this->buka($this->kelas, $slotLain)->assertStatus(422)->assertJsonValidationErrors(['slotId'], 'error.details');
        $this->postJson("/api/v1/class-offerings/{$this->kelas->id}/meetings", [])->assertStatus(422);
        $this->postJson("/api/v1/class-offerings/{$this->kelas->id}/meetings", ['slotId' => 'bukan-ulid'])->assertStatus(422);
    }

    public function test_satu_pertemuan_per_slot_per_hari_dan_nomor_berurutan(): void
    {
        $this->masuk($this->dosen);
        $this->jam('2026-12-14 08:30');
        $this->buka()->assertStatus(201);
        $this->buka()->assertStatus(409)->assertJsonPath('error.type', 'meeting_exists');
        $this->jam('2026-12-16 13:30');
        $this->buka(null, $this->rabu)->assertStatus(201)->assertJsonPath('data.number', 2);
        $this->assertSame([1, 2], ClassMeeting::orderBy('number')->pluck('number')->all());
    }

    public function test_maksimal_16_pertemuan(): void
    {
        for ($i = 0; $i < 16; $i++) {
            $this->pertemuan(CarbonImmutable::parse('2026-08-03')->addWeeks($i)->format('Y-m-d'));
        }
        $this->jam('2026-12-14 08:30');
        $this->masuk($this->dosen);
        $this->buka()->assertStatus(422)->assertJsonValidationErrors(['slotId'], 'error.details');
        $this->assertSame(16, ClassMeeting::count());
    }

    public function test_hanya_pengampu_dan_periode_berjalan(): void
    {
        $this->jam('2026-12-14 08:30');
        $lain = User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-lain', 'study_program_id' => $this->ti->id]);
        $this->masuk($lain);
        $this->buka()->assertStatus(404);
        $this->assertSame(0, ClassMeeting::count());

        $this->masuk($this->dosen);
        $this->period->update(['status' => 'selesai']);
        $this->buka()->assertStatus(409)->assertJsonPath('error.type', 'period_closed');
    }

    // ---- Mengisi presensi ----

    public function test_isi_presensi_dan_ubah_selama_terbuka(): void
    {
        $this->jam('2026-12-14 08:30');
        $this->masuk($this->dosen);
        $id = $this->buka()->json('data.id');

        $res = $this->simpan($id, [$this->entri($this->m1, 'hadir'), $this->entri($this->m2, 'sakit')])->assertOk();
        $res->assertJsonPath('data.counts', ['hadir' => 1, 'izin' => 0, 'sakit' => 1, 'alpa' => 0]);
        $this->simpan($id, [$this->entri($this->m2, 'hadir')])->assertOk()->assertJsonPath('data.counts.hadir', 2);
        $this->assertSame(2, Attendance::count());
        $this->assertSame(2, AuditLog::where('action', 'attendance.save')->count());
    }

    public function test_validasi_dan_atomik_presensi(): void
    {
        $this->jam('2026-12-14 08:30');
        $this->masuk($this->dosen);
        $id = $this->buka()->json('data.id');
        $luar = User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'luar', 'study_program_id' => $this->ti->id]);
        $belum = User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'belum', 'study_program_id' => $this->ti->id]);
        $this->peserta($belum, $this->kelas, 'diajukan');

        $this->putJson("/api/v1/class-meetings/{$id}/attendance", [])->assertStatus(422);
        $this->simpan($id, [])->assertStatus(422);
        $this->simpan($id, [$this->entri($this->m1, 'bolos')])->assertStatus(422);
        $this->simpan($id, [['studentId' => $this->m1->id]])->assertStatus(422);
        $this->simpan($id, [$this->entri($luar, 'hadir')])->assertStatus(422)->assertJsonValidationErrors(['entries.0.studentId'], 'error.details');
        $this->simpan($id, [$this->entri($belum, 'hadir')])->assertStatus(422);   // KRS belum disetujui
        $this->simpan($id, [$this->entri($this->m1, 'hadir'), $this->entri($this->m1, 'izin')])->assertStatus(422)->assertJsonValidationErrors(['entries.1.studentId'], 'error.details');
        $this->simpan($id, [$this->entri($this->m1, 'hadir'), $this->entri($luar, 'hadir')])->assertStatus(422);
        $this->assertSame(0, Attendance::count());
    }

    public function test_hanya_pengampu_mengisi_presensi(): void
    {
        $this->jam('2026-12-14 08:30');
        $this->masuk($this->dosen);
        $id = $this->buka()->json('data.id');
        $lain = User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-lain', 'study_program_id' => $this->ti->id]);
        $this->masuk($lain);
        $this->simpan($id, [$this->entri($this->m1, 'hadir')])->assertStatus(404);
        $this->postJson("/api/v1/class-meetings/{$id}/close")->assertStatus(404);
        $this->postJson("/api/v1/class-meetings/{$id}/reopen")->assertStatus(404);
        $this->getJson("/api/v1/class-meetings/{$id}")->assertStatus(404);
        $this->assertSame(0, Attendance::count());
    }

    // ---- Kunci menurut jam server ----

    public function test_presensi_terkunci_tepat_saat_jam_selesai(): void
    {
        $this->jam('2026-12-14 08:30');
        $this->masuk($this->dosen);
        $id = $this->buka()->json('data.id');

        $this->jam('2026-12-14 09:59:59');
        $this->simpan($id, [$this->entri($this->m1, 'hadir')])->assertOk();
        $this->jam('2026-12-14 10:00:00');
        $this->simpan($id, [$this->entri($this->m2, 'hadir')])->assertStatus(409)->assertJsonPath('error.type', 'meeting_locked');
        $this->getJson("/api/v1/class-meetings/{$id}")->assertOk()->assertJsonPath('data.state', 'terkunci')->assertJsonPath('data.canEdit', false);
        $this->assertSame(1, Attendance::count());
    }

    public function test_pertemuan_hari_lalu_selalu_terkunci(): void
    {
        $m = $this->pertemuan('2026-12-07');
        $this->jam('2026-12-14 08:30');
        $this->masuk($this->dosen);
        $this->simpan($m, [$this->entri($this->m1, 'hadir')])->assertStatus(409)->assertJsonPath('error.type', 'meeting_locked');
    }

    public function test_tutup_mengisi_alpa_dan_bisa_dibuka_lagi_selama_jam_berjalan(): void
    {
        $this->jam('2026-12-14 08:30');
        $this->masuk($this->dosen);
        $id = $this->buka()->json('data.id');
        $this->simpan($id, [$this->entri($this->m1, 'hadir')])->assertOk();

        $this->jam('2026-12-14 09:00');
        $this->postJson("/api/v1/class-meetings/{$id}/close")->assertOk()->assertJsonPath('data.state', 'ditutup')->assertJsonPath('data.canReopen', true)->assertJsonPath('data.counts', ['hadir' => 1, 'izin' => 0, 'sakit' => 0, 'alpa' => 1]);
        $this->postJson("/api/v1/class-meetings/{$id}/close")->assertStatus(409)->assertJsonPath('error.type', 'meeting_closed');
        $this->simpan($id, [$this->entri($this->m2, 'hadir')])->assertStatus(409)->assertJsonPath('error.type', 'meeting_closed');

        // Lupa mengabsen: buka lagi dan perbaiki sebelum jam selesai.
        $this->jam('2026-12-14 09:20');
        $this->postJson("/api/v1/class-meetings/{$id}/reopen")->assertOk()->assertJsonPath('data.state', 'terbuka');
        $this->postJson("/api/v1/class-meetings/{$id}/reopen")->assertStatus(409)->assertJsonPath('error.type', 'meeting_open');
        $this->simpan($id, [$this->entri($this->m2, 'hadir')])->assertOk()->assertJsonPath('data.counts.hadir', 2);
        $this->assertSame(1, AuditLog::where('action', 'attendance.close')->count());
        $this->assertSame(1, AuditLog::where('action', 'attendance.reopen')->count());
    }

    public function test_tidak_bisa_dibuka_lagi_setelah_jam_selesai(): void
    {
        $this->jam('2026-12-14 08:30');
        $this->masuk($this->dosen);
        $id = $this->buka()->json('data.id');
        $this->postJson("/api/v1/class-meetings/{$id}/close")->assertOk();
        $this->jam('2026-12-14 10:00');
        $this->postJson("/api/v1/class-meetings/{$id}/reopen")->assertStatus(409)->assertJsonPath('error.type', 'meeting_locked');
        $this->assertNotNull(ClassMeeting::sole()->closed_at);
    }

    // ---- Koreksi Staf Akademik ----

    public function test_koreksi_hanya_setelah_terkunci_dan_beralasan(): void
    {
        $m = $this->pertemuan('2026-12-14');
        $this->catat($m, $this->m1, 'alpa');
        $this->masuk('stafakademik');
        $koreksi = fn (array $o = []) => $this->postJson("/api/v1/class-meetings/{$m->id}/attendance/correction", $o + ['studentId' => $this->m1->id, 'status' => 'sakit', 'reason' => 'Surat dokter diterima']);

        $this->jam('2026-12-14 09:00');                       // belum selesai
        $koreksi()->assertStatus(409)->assertJsonPath('error.type', 'meeting_open');
        $this->jam('2026-12-14 10:00');
        $koreksi(['reason' => 'ok'])->assertStatus(422);
        $koreksi(['reason' => '     '])->assertStatus(422);
        $koreksi(['status' => 'bolos'])->assertStatus(422);
        $koreksi(['status' => 'alpa'])->assertStatus(422)->assertJsonValidationErrors(['status'], 'error.details');
        $koreksi(['studentId' => User::where('username', 'dosen01')->value('id')])->assertStatus(422)->assertJsonValidationErrors(['studentId'], 'error.details');
        $this->assertSame('alpa', Attendance::sole()->status);

        $baris = collect($koreksi()->assertOk()->json('data.students'))->keyBy('studentId')[$this->m1->id];
        $this->assertSame(['sakit', true], [$baris['status'], $baris['corrected']]);
        $row = Attendance::sole();
        $this->assertSame(['sakit', 'Surat dokter diterima'], [$row->status, $row->correction_reason]);
        $this->assertNotNull($row->corrected_at);
        $log = AuditLog::where('action', 'attendance.correction')->sole();
        $this->assertSame('Surat dokter diterima', $log->reason);
        $this->assertSame('alpa', $log->old_values['status']);
        $this->assertSame('sakit', $log->new_values['status']);
    }

    public function test_koreksi_untuk_mahasiswa_tanpa_catatan_dihitung_dari_alpa(): void
    {
        $m = $this->pertemuan('2026-12-07');
        $this->jam('2026-12-14 12:00');
        $this->masuk('stafakademik');
        $this->postJson("/api/v1/class-meetings/{$m->id}/attendance/correction", ['studentId' => $this->m2->id, 'status' => 'alpa', 'reason' => 'Tidak ada perubahan'])->assertStatus(422);
        $this->postJson("/api/v1/class-meetings/{$m->id}/attendance/correction", ['studentId' => $this->m2->id, 'status' => 'hadir', 'reason' => 'Dosen lupa mengabsen'])->assertOk();
        $this->assertSame('hadir', Attendance::where('student_id', $this->m2->id)->sole()->status);
        $this->assertSame('alpa', AuditLog::where('action', 'attendance.correction')->sole()->old_values['status']);
    }

    public function test_dosen_tidak_bisa_mengoreksi_setelah_kunci(): void
    {
        $m = $this->pertemuan('2026-12-07');
        $this->masuk($this->dosen);
        $this->postJson("/api/v1/class-meetings/{$m->id}/attendance/correction", ['studentId' => $this->m1->id, 'status' => 'hadir', 'reason' => 'Mohon diubah'])->assertStatus(403);
        $this->simpan($m, [$this->entri($this->m1, 'hadir')])->assertStatus(409);
        $this->assertSame(0, Attendance::count());
    }

    // ---- Rekap 75% ----

    public function test_rekap_persen_dan_layak_ujian(): void
    {
        $this->jam('2026-12-21 12:00');
        $hadir = ['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10'];
        $pert = array_map(fn ($t) => $this->pertemuan($t), $hadir);
        foreach ($pert as $i => $m) {
            $this->catat($m, $this->m1, $i < 3 ? 'hadir' : 'izin');   // 3 dari 4 = 75% (izin tidak dihitung hadir)
            if ($i < 2) {
                $this->catat($m, $this->m2, 'hadir');                  // 2 dari 4 (dua sisanya tanpa catatan = alpa)
            }
        }
        $this->pertemuan('2026-12-21', 480, 780, null, null);            // masih berjalan (jam 12:00 sebelum 13:00): tidak dihitung

        $this->masuk($this->dosen);
        $res = $this->getJson("/api/v1/class-offerings/{$this->kelas->id}/attendance")->assertOk()->assertJsonPath('data.minPercent', 75)->assertJsonPath('data.finishedMeetings', 4);
        $baris = collect($res->json('data.students'))->keyBy('studentId');
        $a = $baris[$this->m1->id];
        $this->assertEquals([3, 1, 0, 0, 4, 75.0, true], [$a['hadir'], $a['izin'], $a['sakit'], $a['alpa'], $a['total'], $a['percent'], $a['eligible']]);
        $b = $baris[$this->m2->id];
        $this->assertEquals([2, 0, 0, 2, 4, 50.0, false], [$b['hadir'], $b['izin'], $b['sakit'], $b['alpa'], $b['total'], $b['percent'], $b['eligible']]);
    }

    public function test_rekap_tanpa_pertemuan_selesai_kosong_dan_pertemuan_ditutup_dihitung(): void
    {
        $this->jam('2026-12-14 09:00');
        $this->masuk($this->dosen);
        $this->getJson("/api/v1/class-offerings/{$this->kelas->id}/attendance")->assertOk()->assertJsonPath('data.students.0.percent', null)->assertJsonPath('data.students.0.eligible', null);
        $m = $this->pertemuan('2026-12-14', 480, 600, null, '2026-12-14 08:50:00');   // ditutup dosen, jam belum lewat
        $this->catat($m, $this->m1, 'hadir');
        $baris = collect($this->getJson("/api/v1/class-offerings/{$this->kelas->id}/attendance")->json('data.students'))->keyBy('studentId');
        $this->assertEquals([100.0, true, 0.0, false], [$baris[$this->m1->id]['percent'], $baris[$this->m1->id]['eligible'], $baris[$this->m2->id]['percent'], $baris[$this->m2->id]['eligible']]);
    }

    public function test_presensi_saya_hanya_milik_sendiri(): void
    {
        $this->jam('2026-12-21 12:00');
        $m = $this->pertemuan('2026-12-07');
        $this->catat($m, $this->m1, 'hadir');
        $this->catat($m, $this->m2, 'sakit');
        $lain = $this->buatKelas();                     // kelas yang tidak diambil mahasiswa01
        $this->pertemuan('2026-12-07', 480, 600, $lain);
        $diajukan = $this->buatKelas();
        $this->pertemuan('2026-12-07', 480, 600, $diajukan);

        $this->masuk($this->m1);
        $res = $this->getJson('/api/v1/attendance/mine')->assertOk()->assertJsonPath('data.minPercent', 75)->assertJsonCount(1, 'data.classes');
        $res->assertJsonPath('data.classes.0.classId', $this->kelas->id)->assertJsonPath('data.classes.0.hadir', 1)->assertJsonPath('data.classes.0.sakit', 0)
            ->assertJsonPath('data.classes.0.percent', 100)->assertJsonPath('data.classes.0.eligible', true)->assertJsonPath('data.classes.0.meetings.0.status', 'hadir');
        $this->masuk($this->m2);
        $this->getJson('/api/v1/attendance/mine')->assertJsonPath('data.classes.0.sakit', 1)->assertJsonPath('data.classes.0.percent', 0)->assertJsonPath('data.classes.0.eligible', false);
    }

    public function test_presensi_saya_tanpa_periode_aktif_kosong(): void
    {
        $this->period->update(['status' => 'selesai']);
        $this->masuk($this->m1);
        $this->getJson('/api/v1/attendance/mine')->assertOk()->assertJsonPath('data.period', null)->assertJsonCount(0, 'data.classes');
    }

    // ---- Pertemuan pengganti, urutan, ubah dan batalkan ----

    private function pengganti(string $tanggal, string $mulai = '08:00', string $selesai = '10:00', ?ClassOffering $k = null)
    {
        return $this->postJson('/api/v1/class-offerings/'.($k ?? $this->kelas)->id.'/meetings', ['date' => $tanggal, 'startTime' => $mulai, 'endTime' => $selesai, 'topic' => 'Kelas pengganti']);
    }

    public function test_pertemuan_pengganti_di_tanggal_dan_jam_pilihan_dosen(): void
    {
        $this->jam('2026-12-10 09:00');
        $this->masuk($this->dosen);

        $res = $this->pengganti('2026-12-17', '19:00', '21:00')->assertStatus(201);
        $res->assertJsonPath('data.number', 1)->assertJsonPath('data.date', '2026-12-17')->assertJsonPath('data.startTime', '19:00')
            ->assertJsonPath('data.extra', true)->assertJsonPath('data.state', 'dijadwalkan')->assertJsonPath('data.canEdit', false)->assertJsonPath('data.canReschedule', true);
        $id = $res->json('data.id');
        // Belum mulai: presensi belum bisa diisi atau ditutup.
        $this->simpan($id, [$this->entri($this->m1, 'hadir')])->assertStatus(409)->assertJsonPath('error.type', 'meeting_not_started');
        $this->postJson("/api/v1/class-meetings/{$id}/close")->assertStatus(409)->assertJsonPath('error.type', 'meeting_not_started');
        // Saat jamnya tiba, bisa diisi seperti pertemuan biasa.
        $this->jam('2026-12-17 19:05');
        $this->simpan($id, [$this->entri($this->m1, 'hadir')])->assertOk()->assertJsonPath('data.state', 'terbuka');
        $this->jam('2026-12-17 21:00');
        $this->simpan($id, [$this->entri($this->m2, 'hadir')])->assertStatus(409)->assertJsonPath('error.type', 'meeting_locked');
        $this->assertTrue(AuditLog::where('action', 'attendance.meeting.open')->sole()->new_values['extra']);
    }

    public function test_pertemuan_pengganti_hari_ini_dan_validasi_bentuk(): void
    {
        $this->jam('2026-12-10 09:00');
        $this->masuk($this->dosen);
        $url = "/api/v1/class-offerings/{$this->kelas->id}/meetings";

        $this->postJson($url, [])->assertStatus(422);
        $this->postJson($url, ['slotId' => $this->senin->id, 'date' => '2026-12-17', 'startTime' => '08:00', 'endTime' => '10:00'])->assertStatus(422);   // dua cara sekaligus
        $this->postJson($url, ['date' => '2026-12-17', 'startTime' => '08:00'])->assertStatus(422);
        $this->postJson($url, ['date' => '17/12/2026', 'startTime' => '08:00', 'endTime' => '10:00'])->assertStatus(422);
        $this->postJson($url, ['date' => '2026-12-17', 'startTime' => '8am', 'endTime' => '10:00'])->assertStatus(422);
        $this->pengganti('2026-12-17', '10:00', '08:00')->assertStatus(422)->assertJsonValidationErrors(['endTime'], 'error.details');
        $this->pengganti('2026-12-17', '10:00', '10:00')->assertStatus(422);
        $this->pengganti('2026-12-09')->assertStatus(422)->assertJsonValidationErrors(['date'], 'error.details');           // lampau
        $this->pengganti('2026-12-10', '07:00', '08:30')->assertStatus(422);                                                // sudah berakhir hari ini
        $this->assertSame(0, ClassMeeting::count());
        $this->pengganti('2026-12-10', '08:00', '12:00')->assertStatus(201)->assertJsonPath('data.state', 'terbuka');       // sedang berjalan
        $this->pengganti('2026-12-10', '08:00', '12:00')->assertStatus(409)->assertJsonPath('error.type', 'meeting_exists');
    }

    public function test_nomor_pertemuan_mengikuti_urutan_waktu(): void
    {
        $this->jam('2026-12-10 09:00');
        $this->masuk($this->dosen);
        $a = $this->pengganti('2026-12-15')->assertStatus(201)->json('data.id');             // ke-1
        $this->pengganti('2026-12-14')->assertStatus(422)->assertJsonValidationErrors(['startTime'], 'error.details');   // ke-2 tidak boleh lebih awal dari ke-1
        $this->pengganti('2026-12-15', '09:00', '11:00')->assertStatus(422);                  // beririsan dengan ke-1
        $b = $this->pengganti('2026-12-15', '10:00', '12:00')->assertStatus(201)->json('data.id');    // tepat sesudah ke-1: boleh
        $c = $this->pengganti('2026-12-17')->assertStatus(201)->json('data.id');

        // Sebaliknya: pertemuan yang lebih awal tidak boleh digeser melewati yang sesudahnya, dan yang sesudahnya tidak boleh mendahului yang lebih awal.
        $patch = fn ($id, $tgl, $m = '08:00', $s = '10:00') => $this->patchJson("/api/v1/class-meetings/{$id}", ['date' => $tgl, 'startTime' => $m, 'endTime' => $s]);
        $patch($a, '2026-12-16')->assertStatus(422);                    // ke-1 melewati ke-2 (15 Des 10:00)
        $patch($b, '2026-12-14')->assertStatus(422);                    // ke-2 mendahului ke-1
        $patch($c, '2026-12-15', '09:00', '10:00')->assertStatus(422);  // ke-3 mendahului ke-2
        $patch($a, '2026-12-15', '07:00', '09:00')->assertOk();         // masih sebelum ke-2
        $patch($c, '2026-12-20')->assertOk();
        $this->assertSame(['2026-12-15', '2026-12-15', '2026-12-20'], ClassMeeting::orderBy('number')->get()->map(fn ($m) => $m->meeting_date->format('Y-m-d'))->all());
        $this->assertSame(2, AuditLog::where('action', 'attendance.meeting.reschedule')->count());
    }

    public function test_slot_biasa_tidak_boleh_mendahului_pertemuan_pengganti_yang_sudah_ada(): void
    {
        $this->jam('2026-12-10 09:00');
        $this->masuk($this->dosen);
        $this->pengganti('2026-12-16')->assertStatus(201);        // ke-1 pada Rabu 16 Des
        $this->jam('2026-12-14 08:30');                           // Senin: slot biasa akan menjadi ke-2 tetapi lebih awal dari ke-1
        $this->buka()->assertStatus(422)->assertJsonValidationErrors(['slotId'], 'error.details');
        $this->assertSame(1, ClassMeeting::count());
    }

    public function test_pengganti_tidak_boleh_menabrak_waktu_dosen(): void
    {
        $lain = $this->buatKelas();
        $this->pertemuan('2026-12-17', 1140, 1260, $lain);                  // kelas lain dosen yang sama, 19:00-21:00
        $this->jam('2026-12-10 09:00');
        $this->masuk($this->dosen);
        $this->pengganti('2026-12-17', '20:00', '22:00')->assertStatus(422)->assertJsonValidationErrors(['startTime'], 'error.details');
        $this->pengganti('2026-12-17', '21:00', '22:00')->assertStatus(201);
        // Jadwal tetap kelas lain milik dosen yang sama (Senin 08:00-10:00 pada periode yang sama).
        $room = Room::create(['code' => 'T-903', 'name' => 'Teori 903', 'capacity' => 60]);
        $this->slot($lain, 1, 480, 600, $room);
        $this->pengganti('2026-12-21', '09:00', '11:00')->assertStatus(422);
    }

    public function test_ubah_jadwal_hanya_sebelum_mulai_dan_hanya_pengampu(): void
    {
        $this->jam('2026-12-10 09:00');
        $this->masuk($this->dosen);
        $id = $this->pengganti('2026-12-17')->json('data.id');
        $berjalan = $this->pengganti('2026-12-10', '08:00', '12:00')->assertStatus(422);        // tidak boleh mendahului ke-1? ke-1 17 Des, ini lebih awal
        $lain = User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-lain', 'study_program_id' => $this->ti->id]);
        $this->masuk($lain);
        $this->patchJson("/api/v1/class-meetings/{$id}", ['date' => '2026-12-18', 'startTime' => '08:00', 'endTime' => '10:00'])->assertStatus(404);
        // Sejak v1.31.0 Staf Akademik dan Staf Prodi boleh mengganti jadwal (MeetingPlanTest), tidak ada pembatalan.
        foreach (['admin', 'mahasiswa01'] as $u) {
            $this->masuk($u);
            $this->patchJson("/api/v1/class-meetings/{$id}", ['date' => '2026-12-18', 'startTime' => '08:00', 'endTime' => '10:00'])->assertStatus(403);
        }
        $this->assertSame('2026-12-17', ClassMeeting::find($id)->meeting_date->format('Y-m-d'));

        // Tidak ada pembatalan bagi siapa pun, termasuk dosen pengampu.
        $this->masuk($this->dosen);
        $this->deleteJson("/api/v1/class-meetings/{$id}")->assertStatus(405);
        $this->assertNotNull(ClassMeeting::find($id));
    }

    public function test_kelas_terlewat_dipindah_ke_hari_lain_dan_status_kembali_semula(): void
    {
        // Selasa 15 Des 08:00-10:00 tidak berlangsung (dosen sakit), baru dikabari Rabu; dipindah ke Sabtu 19 Des.
        $this->jam('2026-12-15 08:30');
        $this->masuk($this->dosen);
        $id = $this->pengganti('2026-12-15', '08:00', '10:00')->assertStatus(201)->json('data.id');
        $this->postJson("/api/v1/class-meetings/{$id}/close")->assertOk();                  // ditutup, belum dicatat menjadi alpa
        $this->assertGreaterThan(0, Attendance::where('meeting_id', $id)->count());
        $this->jam('2026-12-16 09:00');
        $this->getJson("/api/v1/class-meetings/{$id}")->assertJsonPath('data.state', 'terkunci');
        $this->getJson("/api/v1/class-offerings/{$this->kelas->id}/attendance")->assertJsonPath('data.finishedMeetings', 1);

        $this->patchJson("/api/v1/class-meetings/{$id}", ['date' => '2026-12-19', 'startTime' => '08:00', 'endTime' => '10:00'])
            ->assertOk()->assertJsonPath('data.date', '2026-12-19')->assertJsonPath('data.state', 'dijadwalkan')->assertJsonPath('data.number', 1);
        $this->assertSame(0, Attendance::where('meeting_id', $id)->count());
        $this->assertNull(ClassMeeting::find($id)->closed_at);
        $this->getJson("/api/v1/class-offerings/{$this->kelas->id}/attendance")->assertJsonPath('data.finishedMeetings', 0);
        $log = AuditLog::where('action', 'attendance.meeting.reschedule')->sole();
        $this->assertSame('2026-12-15', $log->old_values['date']);

        // Pada hari barunya dikerjakan seperti pertemuan biasa.
        $this->jam('2026-12-19 08:10');
        $this->simpan($id, [$this->entri($this->m1, 'hadir')])->assertOk()->assertJsonPath('data.state', 'terbuka');
    }

    public function test_pertemuan_yang_sudah_ada_presensinya_boleh_dipindah_dengan_alasan_dan_tercatat_di_audit(): void
    {
        $this->jam('2026-12-15 08:30');
        $this->masuk($this->dosen);
        $id = $this->pengganti('2026-12-15', '08:00', '10:00')->json('data.id');
        $this->simpan($id, [$this->entri($this->m1, 'hadir'), $this->entri($this->m2, 'sakit')])->assertOk();
        $body = ['date' => '2026-12-19', 'startTime' => '08:00', 'endTime' => '10:00'];
        $this->jam('2026-12-16 09:00');
        // Tanpa alasan atau alasan terlalu pendek: ditolak, tidak ada yang terhapus.
        $this->patchJson("/api/v1/class-meetings/{$id}", $body)->assertStatus(422)->assertJsonValidationErrors(['reason'], 'error.details');
        $this->patchJson("/api/v1/class-meetings/{$id}", $body + ['reason' => 'ab'])->assertStatus(422);
        $this->assertSame(2, Attendance::where('meeting_id', $id)->count());

        $this->patchJson("/api/v1/class-meetings/{$id}", $body + ['reason' => 'Dosen sakit, kelas tidak jadi berlangsung'])->assertOk()->assertJsonPath('data.state', 'dijadwalkan');
        $this->assertSame(0, Attendance::where('meeting_id', $id)->count());
        $log = AuditLog::where('action', 'attendance.meeting.reschedule')->sole();
        $this->assertSame(1, $log->old_values['removedAttendance']['hadir']);
        $this->assertSame(1, $log->old_values['removedAttendance']['sakit']);
        $this->assertSame('Dosen sakit, kelas tidak jadi berlangsung', $log->old_values['reason']);
    }

    public function test_pertemuan_terlewat_hanya_alpa_dipindah_tanpa_alasan(): void
    {
        $this->jam('2026-12-15 08:30');
        $this->masuk($this->dosen);
        $id = $this->pengganti('2026-12-15', '08:00', '10:00')->json('data.id');
        $this->postJson("/api/v1/class-meetings/{$id}/close")->assertOk();
        $this->jam('2026-12-16 09:00');
        $this->patchJson("/api/v1/class-meetings/{$id}", ['date' => '2026-12-19', 'startTime' => '08:00', 'endTime' => '10:00'])->assertOk();
        // Yang pernah dikoreksi dihitung sebagai presensi tercatat: alasan wajib.
        $this->jam('2026-12-19 08:30');
        $this->postJson("/api/v1/class-meetings/{$id}/close")->assertOk();
        $this->jam('2026-12-19 10:30');
        Attendance::where('meeting_id', $id)->where('student_id', $this->m1->id)->update(['correction_reason' => 'Salah catat', 'corrected_by' => $this->dosen->id]);
        $this->patchJson("/api/v1/class-meetings/{$id}", ['date' => '2026-12-26', 'startTime' => '08:00', 'endTime' => '10:00'])->assertStatus(422)->assertJsonValidationErrors(['reason'], 'error.details');
    }

    public function test_pindah_pertemuan_terlewat_tetap_menjaga_urutan(): void
    {
        $this->jam('2026-12-15 08:30');
        $this->masuk($this->dosen);
        $a = $this->pengganti('2026-12-15', '08:00', '10:00')->json('data.id');
        $this->pengganti('2026-12-18', '08:00', '10:00')->assertStatus(201);       // ke-2 Jumat
        $this->jam('2026-12-16 09:00');
        // Memindahkan ke-1 ke Sabtu melewati ke-2 (Jumat): ditolak. Hari Kamis masih sebelum ke-2: boleh.
        $this->patchJson("/api/v1/class-meetings/{$a}", ['date' => '2026-12-19', 'startTime' => '08:00', 'endTime' => '10:00'])->assertStatus(422);
        $this->patchJson("/api/v1/class-meetings/{$a}", ['date' => '2026-12-17', 'startTime' => '08:00', 'endTime' => '10:00'])->assertOk();
        // Tanggal baru yang sudah lewat tetap ditolak.
        $this->patchJson("/api/v1/class-meetings/{$a}", ['date' => '2026-12-15', 'startTime' => '08:00', 'endTime' => '10:00'])->assertStatus(422);
    }

    public function test_pertemuan_tidak_bisa_dihapus_dan_nomor_tetap(): void
    {
        $this->jam('2026-12-10 09:00');
        $this->masuk($this->dosen);
        $a = $this->pengganti('2026-12-15')->json('data.id');
        $this->pengganti('2026-12-16');

        $this->deleteJson("/api/v1/class-meetings/{$a}")->assertStatus(405);
        $this->assertSame([1, 2], ClassMeeting::orderBy('number')->pluck('number')->all());
    }

    public function test_pertemuan_dijadwalkan_tidak_dihitung_di_rekap(): void
    {
        $this->jam('2026-12-10 09:00');
        $this->masuk($this->dosen);
        $this->pengganti('2026-12-17');
        $baris = $this->getJson("/api/v1/class-offerings/{$this->kelas->id}/attendance")->assertOk()->assertJsonPath('data.finishedMeetings', 0)->json('data.students.0');
        $this->assertNull($baris['percent']);
        $this->getJson("/api/v1/class-offerings/{$this->kelas->id}/meetings")->assertJsonPath('data.meetings.0.state', 'dijadwalkan')->assertJsonPath('data.meetings.0.extra', true);
    }

    // ---- Cakupan baca ----

    public function test_cakupan_baca_per_role(): void
    {
        $m = $this->pertemuan('2026-12-07');
        $kelasSi = $this->buatKelas($this->si);
        $mSi = $this->pertemuan('2026-12-07', 480, 600, $kelasSi);
        $lain = User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-lain', 'study_program_id' => $this->ti->id]);

        $this->masuk('stafprodi');           // TI
        $this->getJson("/api/v1/class-offerings/{$this->kelas->id}/meetings")->assertOk();
        $this->getJson("/api/v1/class-offerings/{$kelasSi->id}/meetings")->assertStatus(404);
        $this->getJson("/api/v1/class-offerings/{$kelasSi->id}/attendance")->assertStatus(404);
        $this->getJson("/api/v1/class-meetings/{$mSi->id}")->assertStatus(404);
        foreach (['stafakademik', 'admin'] as $u) {
            $this->masuk($u);
            $this->getJson("/api/v1/class-meetings/{$mSi->id}")->assertOk();
            $this->getJson("/api/v1/class-meetings/{$m->id}")->assertOk()->assertJsonPath('data.canEdit', false)->assertJsonPath('data.canClose', false);
        }
        $this->masuk($lain);
        $this->getJson("/api/v1/class-offerings/{$this->kelas->id}/meetings")->assertStatus(404);
        $this->getJson("/api/v1/class-offerings/{$this->kelas->id}/attendance")->assertStatus(404);
    }

    public function test_daftar_pertemuan_memuat_slot_yang_bisa_dibuka_sekarang(): void
    {
        $this->pertemuan('2026-12-07');
        $this->jam('2026-12-14 08:30');
        $this->masuk($this->dosen);
        $res = $this->getJson("/api/v1/class-offerings/{$this->kelas->id}/meetings")->assertOk()->assertJsonPath('data.canManage', true)->assertJsonCount(1, 'data.meetings')->assertJsonCount(2, 'data.slots');
        $slots = collect($res->json('data.slots'))->pluck('openNow', 'id');
        $this->assertTrue($slots[$this->senin->id]);
        $this->assertFalse($slots[$this->rabu->id]);
        $res->assertJsonPath('data.meetings.0.state', 'terkunci');
    }

    // ---- Database ----

    public function test_database_menjaga_pertemuan_dan_presensi(): void
    {
        $tolak = function (callable $f, string $pesan) {
            try {
                DB::transaction($f);
                $this->fail($pesan);
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        };
        $m = $this->pertemuan('2026-12-07');

        $tolak(fn () => ClassMeeting::create(['class_id' => $this->kelas->id, 'number' => 17, 'meeting_date' => '2026-12-08', 'start_minute' => 480, 'end_minute' => 600]), 'Nomor 17 lolos');
        $tolak(fn () => ClassMeeting::create(['class_id' => $this->kelas->id, 'number' => 5, 'meeting_date' => '2026-12-08', 'start_minute' => 600, 'end_minute' => 480]), 'Jam terbalik lolos');
        $tolak(fn () => ClassMeeting::create(['class_id' => $this->kelas->id, 'number' => 1, 'meeting_date' => '2026-12-08', 'start_minute' => 480, 'end_minute' => 600]), 'Nomor kembar lolos');
        $tolak(fn () => ClassMeeting::create(['class_id' => $this->kelas->id, 'number' => 5, 'meeting_date' => '2026-12-07', 'start_minute' => 480, 'end_minute' => 600]), 'Slot kembar di hari yang sama lolos');
        $tolak(fn () => Attendance::create(['meeting_id' => $m->id, 'student_id' => $this->m1->id, 'status' => 'bolos']), 'Status liar lolos');
        $this->catat($m, $this->m1, 'hadir');
        $tolak(fn () => $this->catat($m, $this->m1, 'izin'), 'Presensi ganda lolos');
    }

    // ---- Presensi QR ----

    /** Buka pertemuan Senin 08:30 sebagai dosen dan kembalikan ID-nya. */
    private function bukaQr(): string
    {
        $this->jam('2026-12-14 08:30:00');
        $this->masuk($this->dosen);

        return $this->buka()->assertCreated()->json('data.id');
    }

    private function tokenQr(string $id): string
    {
        $this->masuk($this->dosen);

        return $this->getJson("/api/v1/class-meetings/{$id}/qr")->assertOk()->assertJsonPath('data.intervalSeconds', 5)->json('data.token');
    }

    private function pindai(string $token)
    {
        return $this->postJson('/api/v1/attendance/scan', ['token' => $token]);
    }

    public function test_qr_hanya_dosen_pengampu_yang_bisa_menampilkan(): void
    {
        $id = $this->bukaQr();
        $this->masuk($this->m1);
        $this->getJson("/api/v1/class-meetings/{$id}/qr")->assertForbidden();
        $this->masuk(User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-lain']));
        $this->getJson("/api/v1/class-meetings/{$id}/qr")->assertNotFound();
    }

    public function test_qr_tidak_tersedia_untuk_pertemuan_yang_belum_dibuka(): void
    {
        $this->jam('2026-12-14 08:30:00');
        $m = $this->pertemuan('2026-12-14', 660, 720);
        $this->masuk($this->dosen);
        $this->getJson("/api/v1/class-meetings/{$m->id}/qr")->assertStatus(409)->assertJsonPath('error.type', 'meeting_not_open')->assertJsonPath('message', 'Pertemuan belum dimulai.');
    }

    public function test_qr_scan_mencatat_hadir_dan_terlihat_di_layar_dosen(): void
    {
        $id = $this->bukaQr();
        $token = $this->tokenQr($id);

        $this->masuk($this->m1);
        $this->pindai($token)->assertOk()->assertJsonPath('data.status', 'hadir');
        $this->assertSame('hadir', Attendance::where('meeting_id', $id)->where('student_id', $this->m1->id)->value('status'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'attendance.scan', 'object_id' => $id]);

        $this->masuk($this->dosen);
        $this->getJson("/api/v1/class-meetings/{$id}/qr")->assertJsonPath('data.records.'.$this->m1->id, 'hadir');
    }

    public function test_qr_scan_dua_kali_tetap_hadir_tanpa_data_ganda(): void
    {
        $id = $this->bukaQr();
        $token = $this->tokenQr($id);
        $this->masuk($this->m1);
        $this->pindai($token)->assertOk();
        $this->pindai($token)->assertOk();
        $this->assertSame(1, Attendance::where('meeting_id', $id)->where('student_id', $this->m1->id)->count());
    }

    public function test_qr_berlaku_sekitar_semenit_lalu_kedaluwarsa(): void
    {
        $id = $this->bukaQr();
        $token = $this->tokenQr($id);

        $this->jam('2026-12-14 08:30:50');
        $this->masuk($this->m1);
        $this->pindai($token)->assertOk();

        $this->jam('2026-12-14 08:31:10');
        $this->pindai($token)->assertStatus(422)->assertJsonPath('error.type', 'qr_expired');
        $this->masuk($this->m2);
        $this->pindai($token)->assertStatus(422);
        $this->assertNull(Attendance::where('meeting_id', $id)->where('student_id', $this->m2->id)->first());
    }

    public function test_qr_token_palsu_atau_diubah_ditolak(): void
    {
        $id = $this->bukaQr();
        $token = $this->tokenQr($id);
        $this->masuk($this->m1);
        $this->pindai('sembarang')->assertStatus(422);
        $this->pindai(substr($token, 0, -1).(str_ends_with($token, 'a') ? 'b' : 'a'))->assertStatus(422);
        $this->pindai($id.'.1.abc')->assertStatus(422);
    }

    public function test_qr_izin_dan_sakit_dari_dosen_tidak_ditimpa(): void
    {
        $id = $this->bukaQr();
        $this->simpan($id, [$this->entri($this->m1, 'izin')])->assertOk();
        $token = $this->tokenQr($id);
        $this->masuk($this->m1);
        $this->pindai($token)->assertStatus(409)->assertJsonPath('error.type', 'already_marked');
        $this->assertSame('izin', Attendance::where('meeting_id', $id)->where('student_id', $this->m1->id)->value('status'));
    }

    public function test_qr_bukan_peserta_kelas_ditolak(): void
    {
        $id = $this->bukaQr();
        $token = $this->tokenQr($id);
        $luar = User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'mhs-luar', 'study_program_id' => $this->ti->id]);
        $this->masuk($luar);
        $this->pindai($token)->assertNotFound();
        $this->assertSame(0, Attendance::where('meeting_id', $id)->where('student_id', $luar->id)->count());
    }

    public function test_qr_tidak_bisa_dipindai_setelah_pertemuan_ditutup(): void
    {
        $id = $this->bukaQr();
        $token = $this->tokenQr($id);
        $this->masuk($this->dosen);
        $this->postJson("/api/v1/class-meetings/{$id}/close")->assertOk();
        $this->masuk($this->m1);
        $this->pindai($token)->assertStatus(409)->assertJsonPath('error.type', 'meeting_not_open');
        $this->masuk($this->dosen);
        $this->getJson("/api/v1/class-meetings/{$id}/qr")->assertStatus(409);
    }

    public function test_qr_scan_hanya_untuk_mahasiswa(): void
    {
        $id = $this->bukaQr();
        $token = $this->tokenQr($id);
        $this->masuk($this->dosen);
        $this->pindai($token)->assertForbidden();
    }
}
