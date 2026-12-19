<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicEvent;
use App\Models\AcademicPeriod;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\Course;
use App\Models\ExamSession;
use App\Models\Krs;
use App\Models\Room;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\AttendanceStats;
use App\Support\LearningSchedule;
use App\Support\MeetingPlanner;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Pertemuan terjadwal 1-16: dibuat dari slot, dipindah satu per satu, bentrok dosen dan ruang, penanda UTS/UAS. */
#[Group('stride')]
class MeetingPlanTest extends TestCase
{
    use RefreshDatabase;

    private AcademicPeriod $period;

    private User $dosen;

    private User $mhs;

    private ClassOffering $kelas;

    private Room $ruang;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        AcademicEvent::query()->delete();
        $this->jam('2026-12-10 09:00');   // Kamis, sebelum perkuliahan mulai
        $this->period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
            'class_start_at' => '2026-12-14', 'class_end_at' => '2027-05-28',
        ]);
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        $this->ruang = $this->ruang('T-901');
        $this->kelas = $this->buatKelas($this->dosen, 1, 480, 600, $this->ruang);
        $krs = Krs::create(['student_id' => $this->mhs->id, 'period_id' => $this->period->id, 'status' => 'disetujui']);
        DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $this->kelas->id]);
    }

    private function jam(string $waktu): void
    {
        $this->travelTo(CarbonImmutable::parse($waktu, 'Asia/Jakarta'));
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    /** Ruang milik prodi SI (bukan prodi kelas uji) dan stafnya, untuk uji ruang yang perlu pengajuan. */
    private function ruangSi(): array
    {
        $si = StudyProgram::where('code', 'SI')->firstOrFail();
        $ruang = Room::create(['code' => 'S-RG', 'name' => 'Ruang SI', 'capacity' => 60, 'study_program_id' => $si->id]);
        $staf = User::factory()->create(['role' => Role::StafProdi, 'username' => 'staf-si-rg', 'study_program_id' => $si->id]);

        return [$ruang, $staf];
    }

    private function ruang(string $kode): Room
    {
        return Room::create(['code' => $kode, 'name' => $kode, 'capacity' => 60]);
    }

    private function buatKelas(User $dosen, int $hari, int $mulai, int $selesai, Room $room): ClassOffering
    {
        $ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $mk = Course::create(['code' => 'R'.(++$this->seq), 'name' => 'MK R'.$this->seq, 'credits' => 3, 'study_program_id' => $ti->id]);
        $k = ClassOffering::create(['course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => $dosen->id, 'study_program_id' => $ti->id, 'name' => 'A', 'quota' => 40]);
        ClassSchedule::create(['class_id' => $k->id, 'day' => $hari, 'start_minute' => $mulai, 'end_minute' => $selesai, 'room_id' => $room->id]);

        return $k;
    }

    private function ke(int $nomor, ?ClassOffering $k = null): ClassMeeting
    {
        return ClassMeeting::where('class_id', ($k ?? $this->kelas)->id)->where('number', $nomor)->firstOrFail();
    }

    private function tanggal(int $nomor): string
    {
        return $this->ke($nomor)->meeting_date->format('Y-m-d');
    }

    private function pindah(ClassMeeting $m, string $tanggal, string $mulai = '08:00', string $selesai = '10:00', array $lain = [])
    {
        return $this->patchJson("/api/v1/class-meetings/{$m->id}", ['date' => $tanggal, 'startTime' => $mulai, 'endTime' => $selesai] + $lain);
    }

    public function test_daftar_ruang_kelas_memuat_ruang_prodi_lain_dengan_tanda_perlu_diajukan(): void
    {
        Room::create(['code' => 'T-LAB', 'name' => 'Lab TI', 'capacity' => 60, 'type' => 'lab', 'study_program_id' => $this->kelas->study_program_id]);
        Room::create(['code' => 'S-LAB', 'name' => 'Lab SI', 'capacity' => 60, 'study_program_id' => StudyProgram::where('code', 'SI')->value('id')]);
        Room::create(['code' => 'T-KECIL', 'name' => 'Kecil', 'capacity' => 10]);
        $url = "/api/v1/rooms?classId={$this->kelas->id}&perPage=100";

        $this->masuk($this->dosen);
        $daftar = collect($this->getJson($url)->assertOk()->json('data'))->keyBy('code');
        $this->assertTrue($daftar->has('T-901') && $daftar->has('T-LAB') && $daftar->has('S-LAB'));
        $this->assertFalse($daftar->has('T-KECIL'));   // kapasitas kurang dari kuota tetap disaring
        $this->assertFalse($daftar['T-901']['needsRequest'] || $daftar['T-LAB']['needsRequest']);
        $this->assertTrue($daftar['S-LAB']['needsRequest']);   // ruang prodi lain: wajib pengajuan
        $this->assertNotEmpty($daftar['S-LAB']['requestReason']);

        $this->masuk(User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-asing']));
        $this->getJson($url)->assertStatus(404);
        $this->masuk($this->mhs);
        $this->getJson($url)->assertStatus(403);
    }

    public function test_dosen_ganti_ruang_saja_ke_ruang_prodi_tetapi_prodi_lain_ditolak(): void
    {
        $labTi = Room::create(['code' => 'T-LAB', 'name' => 'Lab TI', 'capacity' => 60, 'study_program_id' => $this->kelas->study_program_id]);
        $labSi = Room::create(['code' => 'S-LAB', 'name' => 'Lab SI', 'capacity' => 60, 'study_program_id' => StudyProgram::where('code', 'SI')->value('id')]);

        MeetingPlanner::sync($this->kelas);
        $this->masuk($this->dosen);
        $this->pindah($this->ke(1), '2026-12-14', '08:00', '10:00', ['roomId' => $labSi->id])->assertStatus(422);
        $this->pindah($this->ke(1), '2026-12-14', '08:00', '10:00', ['roomId' => $labTi->id])->assertOk()->assertJsonPath('data.roomCode', 'T-LAB');
        $this->assertSame($labTi->id, $this->ke(1)->room_id);
    }

    public function test_bentrok_menyebut_kelas_dan_periode_jam_untuk_ruang_dosen_mingguan_dan_ujian(): void
    {
        $lain = User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-lain']);
        $ruangX = $this->ruang('T-X');
        $b = $this->buatKelas($lain, 2, 480, 600, $ruangX);   // Selasa 08:00-10:00, ruang X (belum disinkron: jadwal mingguan)
        MeetingPlanner::sync($this->kelas);
        $this->masuk($this->dosen);

        $msg = $this->pindah($this->ke(1), '2026-12-15', '08:00', '10:00', ['roomId' => $ruangX->id])->assertStatus(422)->json('error.details.roomId.0');
        $this->assertStringContainsString("Ruang T-X bentrok dengan {$b->course->code} kelas A (jadwal mingguan) pada 15/12/2026 08:00-10:00.", $msg);

        MeetingPlanner::sync($b);
        $msg = $this->pindah($this->ke(1), '2026-12-15', '09:00', '11:00', ['roomId' => $ruangX->id])->assertStatus(422)->json('error.details.roomId.0');
        $this->assertStringContainsString('kelas A (pertemuan', $msg);
        $this->assertStringContainsString('pada 15/12/2026 08:00-10:00.', $msg);

        $c = $this->buatKelas($this->dosen, 2, 480, 600, $this->ruang('T-C'));   // dosen yang sama
        MeetingPlanner::sync($c);
        $msg = $this->pindah($this->ke(1), '2026-12-15', '08:00', '10:00')->assertStatus(422)->json('error.details.startTime.0');
        $this->assertStringContainsString("Dosen bentrok dengan {$c->course->code} kelas A (pertemuan", $msg);

        $e = $this->buatKelas($lain, 5, 900, 960, $this->ruang('T-E'));
        ExamSession::create(['class_id' => $e->id, 'kind' => 'uts', 'exam_date' => '2026-12-16', 'start_minute' => 480, 'end_minute' => 600, 'room_id' => $ruangX->id]);
        $msg = $this->pindah($this->ke(1), '2026-12-16', '08:00', '10:00', ['roomId' => $ruangX->id])->assertStatus(422)->json('error.details.roomId.0');
        $this->assertStringContainsString("{$e->course->code} kelas A (UTS) pada 16/12/2026 08:00-10:00.", $msg);

        $this->pindah($this->ke(1), '2026-12-16', '10:30', '12:00', ['roomId' => $ruangX->id])->assertOk();
    }

    public function test_ruang_lab_untuk_matkul_teori_langsung_bisa_dipakai_tanpa_pengajuan(): void
    {
        $lab = Room::create(['code' => 'T-LB', 'name' => 'Lab', 'capacity' => 60, 'type' => 'lab']);
        MeetingPlanner::sync($this->kelas);

        $this->masuk($this->dosen);
        $item = collect($this->getJson("/api/v1/rooms?classId={$this->kelas->id}&perPage=100")->assertOk()->json('data'))->firstWhere('code', 'T-LB');
        $this->assertFalse($item['needsRequest']);
        $this->pindah($this->ke(1), '2026-12-14', '08:00', '10:00', ['roomId' => $lab->id])->assertOk()->assertJsonPath('data.roomCode', 'T-LB');
    }

    public function test_ruang_prodi_lain_perlu_pengajuan_yang_disetujui_hanya_untuk_jam_itu(): void
    {
        [$ruangSi, $stafSi] = $this->ruangSi();
        MeetingPlanner::sync($this->kelas);

        $this->masuk($this->dosen);
        $this->pindah($this->ke(1), '2026-12-14', '08:00', '10:00', ['roomId' => $ruangSi->id])->assertStatus(422);
        $id = $this->postJson('/api/v1/room-requests', ['roomId' => $ruangSi->id, 'title' => 'Kuliah tamu', 'date' => '2026-12-14', 'startTime' => '08:00', 'endTime' => '10:00', 'reason' => 'Butuh ruang SI'])->assertStatus(201)->json('data.id');
        $this->pindah($this->ke(1), '2026-12-14', '08:00', '10:00', ['roomId' => $ruangSi->id])->assertStatus(422);

        $this->masuk($stafSi);
        $this->postJson("/api/v1/room-requests/{$id}/decision", ['decision' => 'setuju'])->assertOk();
        $this->masuk($this->dosen);
        $this->pindah($this->ke(1), '2026-12-14', '08:00', '10:00', ['roomId' => $ruangSi->id])->assertOk()->assertJsonPath('data.roomCode', 'S-RG');
        $this->pindah($this->ke(2), '2026-12-21', '08:00', '10:00', ['roomId' => $ruangSi->id])->assertStatus(422);   // izin hanya untuk tanggal dan jam yang disetujui
    }

    public function test_pengajuan_ruang_disetujui_langsung_memindah_pertemuan_otomatis(): void
    {
        [$lab, $stafSi] = $this->ruangSi();
        MeetingPlanner::sync($this->kelas);
        $pertemuan = $this->ke(1);
        $body = ['roomId' => $lab->id, 'title' => 'Praktikum', 'date' => '2026-12-15', 'startTime' => '09:00', 'endTime' => '11:00', 'reason' => 'Butuh peralatan lab', 'meetingId' => $pertemuan->id];

        $this->masuk(User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-asing']));
        $this->postJson('/api/v1/room-requests', $body)->assertStatus(422);

        $this->masuk($this->dosen);
        $id = $this->postJson('/api/v1/room-requests', $body)->assertStatus(201)->assertJsonPath('data.canApply', false)->json('data.id');
        $this->postJson("/api/v1/room-requests/{$id}/apply")->assertStatus(409);

        $this->masuk($stafSi);
        $this->postJson("/api/v1/room-requests/{$id}/decision", ['decision' => 'setuju'])->assertOk()->assertJsonPath('data.applied', true);   // pertemuan langsung pindah

        $this->masuk($this->dosen);
        $this->getJson('/api/v1/room-requests')->assertOk()->assertJsonPath('data.0.canApply', false)->assertJsonPath('data.0.applied', true)
            ->assertJsonPath('data.0.meetingLabel', $this->kelas->course->code.' kelas A pertemuan 1');
        $this->pindah($this->ke(1), '2026-12-14', '08:00', '10:00', ['roomId' => $lab->id])->assertStatus(422);   // hari lain di ruang yang sama perlu pengajuan lagi
        $this->assertSame($lab->id, $this->ke(1)->room_id);
        $this->assertSame('2026-12-15', $this->tanggal(1));   // pertemuan ikut pindah ke tanggal dan jam pengajuan
        $this->assertSame(540, $this->ke(1)->start_minute);
        $this->postJson("/api/v1/room-requests/{$id}/apply")->assertStatus(409);

        $this->masuk($this->mhs);
        $this->postJson("/api/v1/room-requests/{$id}/apply")->assertStatus(404);
    }

    public function test_staf_akademik_mengajukan_ruang_prodi_lain_dan_pertemuan_pindah_saat_disetujui(): void
    {
        [$ruangSi, $stafSi] = $this->ruangSi();
        MeetingPlanner::sync($this->kelas);
        $body = ['roomId' => $ruangSi->id, 'title' => 'Kuliah di ruang SI', 'date' => '2026-12-15', 'startTime' => '09:00', 'endTime' => '11:00', 'reason' => 'Butuh ruang SI', 'meetingId' => $this->ke(1)->id];

        $this->masuk('stafakademik');
        $this->postJson('/api/v1/room-requests', ['roomId' => $this->ruang->id] + $body)->assertStatus(422);   // ruang umum bisa diatur sendiri
        $id = $this->postJson('/api/v1/room-requests', $body)->assertStatus(201)->json('data.id');
        $this->pindah($this->ke(1), '2026-12-15', '09:00', '11:00', ['roomId' => $ruangSi->id])->assertStatus(422);
        $this->getJson('/api/v1/room-requests?mine=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.canDecide', false)->assertJsonPath('data.0.canApply', false);
        $this->postJson("/api/v1/room-requests/{$id}/decision", ['decision' => 'setuju'])->assertStatus(404);

        $this->masuk($stafSi);
        $this->postJson("/api/v1/room-requests/{$id}/decision", ['decision' => 'setuju'])->assertOk()->assertJsonPath('data.applied', true);

        $this->masuk('stafakademik');   // pertemuan sudah dipindah otomatis, tombol terapkan tidak diperlukan
        $this->getJson('/api/v1/room-requests?mine=1')->assertOk()->assertJsonPath('data.0.applied', true)->assertJsonPath('data.0.canApply', false);
        $this->postJson("/api/v1/room-requests/{$id}/apply")->assertStatus(409);
        $this->assertSame($ruangSi->id, $this->ke(1)->room_id);
        $this->assertSame('2026-12-15', $this->tanggal(1));
    }

    public function test_pertemuan_hasil_pengajuan_bisa_diedit_lagi_tanpa_bentrok_dengan_dirinya_sendiri(): void
    {
        [$ruangSi, $stafSi] = $this->ruangSi();
        MeetingPlanner::sync($this->kelas);
        $body = ['roomId' => $ruangSi->id, 'title' => 'Kuliah di ruang SI', 'date' => '2026-12-15', 'startTime' => '09:00', 'endTime' => '11:00', 'reason' => 'Butuh ruang SI', 'meetingId' => $this->ke(1)->id];

        $this->masuk('stafakademik');
        $id = $this->postJson('/api/v1/room-requests', $body)->assertStatus(201)->json('data.id');
        $this->masuk($stafSi);
        $this->postJson("/api/v1/room-requests/{$id}/decision", ['decision' => 'setuju'])->assertOk();

        $this->masuk('stafakademik');   // edit ulang di ruang, tanggal, dan jam yang sama tidak boleh bentrok dengan pengajuannya sendiri
        $this->pindah($this->ke(1), '2026-12-15', '09:00', '11:00', ['roomId' => $ruangSi->id])->assertOk();
        $this->pindah($this->ke(1), '2026-12-15', '09:30', '10:30', ['roomId' => $ruangSi->id])->assertOk();
    }

    public function test_persetujuan_tidak_memindah_otomatis_bila_dosen_bentrok_dan_tombol_terapkan_tetap_ada(): void
    {
        [$ruangSi, $stafSi] = $this->ruangSi();
        $lain = $this->buatKelas($this->dosen, 2, 540, 660, $this->ruang('T-902'));   // dosen yang sama mengajar Selasa 09:00-11:00
        MeetingPlanner::sync($this->kelas);
        MeetingPlanner::sync($lain);

        $this->masuk($this->dosen);
        $id = $this->postJson('/api/v1/room-requests', ['roomId' => $ruangSi->id, 'title' => 'Kuliah di ruang SI', 'date' => '2026-12-15', 'startTime' => '09:00', 'endTime' => '11:00', 'reason' => 'Butuh ruang SI', 'meetingId' => $this->ke(1)->id])->assertStatus(201)->json('data.id');

        $this->masuk($stafSi);
        $this->postJson("/api/v1/room-requests/{$id}/decision", ['decision' => 'setuju'])->assertOk()->assertJsonPath('data.status', 'disetujui')->assertJsonPath('data.applied', false)->assertJsonPath('data.canApply', false);
        $this->assertSame($this->ruang->id, $this->ke(1)->room_id);   // pertemuan tidak berpindah

        $this->masuk($this->dosen);
        $this->getJson('/api/v1/room-requests')->assertOk()->assertJsonPath('data.0.canApply', true);   // tombol cadangan tetap ada
    }

    public function test_daftar_pertemuan_membuat_16_pertemuan_mingguan_dengan_uts_dan_uas(): void
    {
        $this->masuk($this->dosen);
        $this->getJson("/api/v1/class-offerings/{$this->kelas->id}/meetings")->assertOk()
            ->assertJsonCount(16, 'data.meetings')->assertJsonPath('data.planned', true)
            ->assertJsonPath('data.meetings.0.date', '2026-12-14')->assertJsonPath('data.meetings.1.date', '2026-12-21')
            ->assertJsonPath('data.meetings.0.roomCode', 'T-901')
            ->assertJsonPath('data.meetings.7.examType', 'uts')->assertJsonPath('data.meetings.15.examType', 'uas');
        $this->assertSame(0, MeetingPlanner::sync($this->kelas));
        $this->assertSame(16, ClassMeeting::count());
    }

    public function test_durasi_bawaan_mengikuti_sks_lima_puluh_menit(): void
    {
        $this->masuk($this->dosen);
        $this->getJson("/api/v1/class-offerings/{$this->kelas->id}/meetings")->assertOk()->assertJsonPath('data.defaultMinutes', 150);

        $this->kelas->course->update(['credits' => 2]);
        $this->getJson("/api/v1/class-offerings/{$this->kelas->id}/meetings")->assertOk()->assertJsonPath('data.defaultMinutes', 100);
    }

    public function test_libur_dilewati_tanpa_menghabiskan_nomor(): void
    {
        AcademicEvent::create(['title' => 'Libur uji', 'kind' => AcademicEvent::NO_CLASS[0], 'start_date' => '2026-12-21', 'end_date' => '2026-12-21']);
        MeetingPlanner::sync($this->kelas);
        $this->assertSame('2026-12-28', $this->tanggal(2));
    }

    public function test_memindah_satu_pertemuan_ke_minggu_depan_tidak_menggeser_yang_lain(): void
    {
        MeetingPlanner::sync($this->kelas);
        $this->masuk($this->dosen);
        // Pertemuan 2 (Senin 21) pindah ke Selasa 29, melewati pertemuan 3 (Senin 28).
        $this->pindah($this->ke(2), '2026-12-29')->assertOk()
            ->assertJsonPath('data.movedFrom.date', '2026-12-21')->assertJsonPath('data.number', 2);
        MeetingPlanner::sync($this->kelas);
        $this->assertSame('2026-12-29', $this->tanggal(2));
        $this->assertSame('2026-12-28', $this->tanggal(3));
        $this->assertSame('2027-01-04', $this->tanggal(4));

        $entri = collect(LearningSchedule::entries(collect([$this->kelas->load(['schedules.room', 'course', 'lecturer'])]), $this->period))->firstWhere('number', 2);
        $this->assertSame(['2026-12-29', '2026-12-21'], [$entri['date'], $entri['movedFromDate']]);

        // Dikembalikan ke jadwal asal: penanda pindah hilang.
        $this->pindah($this->ke(2), '2026-12-21')->assertOk()->assertJsonPath('data.movedFrom', null);
    }

    public function test_jadwal_mingguan_berubah_hanya_menggeser_pertemuan_yang_belum_tersentuh(): void
    {
        MeetingPlanner::sync($this->kelas);
        $this->masuk($this->dosen);
        $this->pindah($this->ke(3), '2026-12-30')->assertOk();
        $this->masuk('stafakademik');
        $this->putJson("/api/v1/class-offerings/{$this->kelas->id}/schedules", ['slots' => [['day' => 5, 'startTime' => '08:00', 'endTime' => '10:00', 'roomId' => $this->ruang->id]]])->assertOk();
        $this->assertSame('2026-12-18', $this->tanggal(1));   // Jumat
        $this->assertSame('2026-12-30', $this->tanggal(3));   // yang dipindah tetap
        $this->assertSame('uts', $this->ke(8)->exam_type);
        $this->assertSame(16, ClassMeeting::count());
    }

    public function test_bentrok_ruang_atau_dosen_ditolak_tetapi_waktu_sama_ruang_beda_boleh(): void
    {
        $lain = User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-lain']);
        $b = $this->buatKelas($lain, 2, 480, 600, $this->ruang);   // Selasa, ruang sama
        MeetingPlanner::sync($this->kelas);
        MeetingPlanner::sync($b);
        $this->masuk($this->dosen);
        $msg = $this->pindah($this->ke(1), '2026-12-15')->assertStatus(422)->json('error.details.roomId.0');
        $this->assertStringContainsString('Ruang '.$this->ruang->code.' bentrok dengan '.$b->course->code.' kelas A (pertemuan', $msg);
        $this->assertStringContainsString('pada 15/12/2026 08:00-10:00.', $msg);
        $this->pindah($this->ke(1), '2026-12-15', '08:00', '10:00', ['roomId' => $this->ruang('T-902')->id])->assertOk()->assertJsonPath('data.roomCode', 'T-902');

        $c = $this->buatKelas($this->dosen, 3, 480, 600, $this->ruang('T-903'));
        MeetingPlanner::sync($c);
        $this->pindah($this->ke(2), '2026-12-23')->assertStatus(422)->assertJsonValidationErrorFor('startTime', 'error.details');
    }

    public function test_slot_yang_ditinggalkan_pertemuan_lain_bisa_dipakai(): void
    {
        $lain = User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-lain']);
        $b = $this->buatKelas($lain, 2, 480, 600, $this->ruang);
        MeetingPlanner::sync($this->kelas);
        MeetingPlanner::sync($b);
        $this->masuk($lain);
        $this->pindah($this->ke(1, $b), '2026-12-17')->assertOk();
        $this->masuk($this->dosen);
        $this->pindah($this->ke(1), '2026-12-15')->assertOk();
    }

    public function test_bisa_dipindah_ke_hari_libur_dengan_catatan_libur(): void
    {
        MeetingPlanner::sync($this->kelas);
        AcademicEvent::create(['title' => 'Libur uji', 'kind' => AcademicEvent::NO_CLASS[0], 'start_date' => '2026-12-16', 'end_date' => '2026-12-16']);
        $this->masuk($this->dosen);
        $this->pindah($this->ke(1), '2026-12-16')->assertOk()->assertJsonPath('data.holiday', 'Libur uji');
        $this->assertSame('2026-12-16', $this->tanggal(1));
        $this->pindah($this->ke(1), '2026-12-17')->assertOk()->assertJsonPath('data.holiday', null);
    }

    public function test_pengajuan_ruang_di_hari_libur_disetujui_dan_pertemuan_ikut_pindah(): void
    {
        [$ruangSi, $stafSi] = $this->ruangSi();
        MeetingPlanner::sync($this->kelas);
        AcademicEvent::create(['title' => 'Libur uji', 'kind' => AcademicEvent::NO_CLASS[0], 'start_date' => '2026-12-16', 'end_date' => '2026-12-16']);

        $this->masuk($this->dosen);
        $id = $this->postJson('/api/v1/room-requests', ['roomId' => $ruangSi->id, 'title' => 'Kuliah pengganti', 'date' => '2026-12-16', 'startTime' => '09:00', 'endTime' => '11:00', 'reason' => 'Kuliah pengganti di hari libur', 'meetingId' => $this->ke(1)->id])->assertStatus(201)->json('data.id');
        $this->masuk($stafSi);
        $this->postJson("/api/v1/room-requests/{$id}/decision", ['decision' => 'setuju'])->assertOk()->assertJsonPath('data.applied', true);
        $this->assertSame('2026-12-16', $this->tanggal(1));
        $this->assertSame($ruangSi->id, $this->ke(1)->room_id);
    }

    public function test_staf_boleh_mengganti_jadwal_sesuai_cakupan_dan_tidak_bila_sudah_ada_presensi(): void
    {
        MeetingPlanner::sync($this->kelas);
        $this->masuk('stafakademik');
        $this->pindah($this->ke(1), '2026-12-15')->assertOk();
        $this->masuk('stafprodi');
        $this->pindah($this->ke(1), '2026-12-16')->assertOk();
        $si = StudyProgram::where('code', 'SI')->firstOrFail();
        $this->masuk(User::factory()->create(['role' => Role::StafProdi, 'username' => 'staf-si', 'study_program_id' => $si->id]));
        $this->pindah($this->ke(1), '2026-12-17')->assertStatus(404);
        $this->masuk('mahasiswa01');
        $this->pindah($this->ke(1), '2026-12-17')->assertStatus(403);

        $this->jam('2026-12-21 08:30');
        $this->masuk($this->dosen);
        $this->putJson("/api/v1/class-meetings/{$this->ke(2)->id}/attendance", ['entries' => [['studentId' => $this->mhs->id, 'status' => 'hadir']]])->assertOk();
        $this->masuk('stafakademik');
        $this->pindah($this->ke(2), '2026-12-22')->assertStatus(409)->assertJsonPath('error.type', 'meeting_started');
    }

    public function test_pertemuan_tanpa_presensi_terlewat_dan_tidak_dihitung_alpa(): void
    {
        MeetingPlanner::sync($this->kelas);
        $this->jam('2026-12-21 11:00');
        $this->assertSame('terlewat', $this->ke(1)->state());
        $rekap = AttendanceStats::summarize(ClassMeeting::where('class_id', $this->kelas->id)->get(), [$this->mhs->id])[$this->mhs->id];
        $this->assertSame([0, 0], [$rekap['total'], $rekap['alpa']]);
        $this->masuk('stafakademik');
        $this->postJson("/api/v1/class-meetings/{$this->ke(1)->id}/attendance/correction", ['studentId' => $this->mhs->id, 'status' => 'hadir', 'reason' => 'Surat tugas'])
            ->assertStatus(409)->assertJsonPath('error.type', 'meeting_not_held');
    }

    public function test_presensi_diisi_saat_jam_mulai_lalu_terhitung(): void
    {
        MeetingPlanner::sync($this->kelas);
        $this->masuk($this->dosen);
        $isi = fn () => $this->putJson("/api/v1/class-meetings/{$this->ke(1)->id}/attendance", ['entries' => [['studentId' => $this->mhs->id, 'status' => 'hadir']]]);
        $isi()->assertStatus(409)->assertJsonPath('error.type', 'meeting_not_started');
        $this->jam('2026-12-14 08:05');
        $isi()->assertOk();
        $this->jam('2026-12-14 11:00');
        $this->assertSame('terkunci', $this->ke(1)->state());
        $this->assertTrue($this->ke(1)->isFinished());
    }

    public function test_tombol_slot_membuka_pertemuan_terjadwal_tanpa_membuat_baru(): void
    {
        MeetingPlanner::sync($this->kelas);
        $this->jam('2026-12-14 08:05');
        $this->masuk($this->dosen);
        $slot = ClassSchedule::where('class_id', $this->kelas->id)->value('id');
        $this->postJson("/api/v1/class-offerings/{$this->kelas->id}/meetings", ['slotId' => $slot])->assertStatus(201)->assertJsonPath('data.number', 1);
        $this->assertSame(16, ClassMeeting::count());
    }

    public function test_pertemuan_tidak_bisa_dibatalkan(): void
    {
        MeetingPlanner::sync($this->kelas);
        $this->masuk($this->dosen);
        $this->deleteJson("/api/v1/class-meetings/{$this->ke(1)->id}")->assertStatus(405);
        $this->assertSame('dijadwalkan', $this->ke(1)->state());
        $this->assertSame(16, ClassMeeting::count());
    }

    public function test_penanda_uts_bisa_dipindah_ke_pertemuan_lain(): void
    {
        MeetingPlanner::sync($this->kelas);
        $this->masuk($this->dosen);
        $this->patchJson("/api/v1/class-meetings/{$this->ke(9)->id}/exam", ['examType' => 'uts'])->assertOk()->assertJsonPath('data.examType', 'uts');
        $this->assertNull($this->ke(8)->exam_type);
        $this->patchJson("/api/v1/class-meetings/{$this->ke(9)->id}/exam", ['examType' => null])->assertOk();
        $this->assertSame(0, ClassMeeting::where('exam_type', 'uts')->count());
        MeetingPlanner::sync($this->kelas);
        $this->assertNull($this->ke(8)->exam_type);
        $this->patchJson("/api/v1/class-meetings/{$this->ke(9)->id}/exam", ['examType' => 'kuis'])->assertStatus(422);
        $this->masuk('mahasiswa01');
        $this->patchJson("/api/v1/class-meetings/{$this->ke(9)->id}/exam", ['examType' => 'uts'])->assertStatus(403);
    }

    public function test_perintah_generate_dry_run_tidak_menulis(): void
    {
        $this->artisan('meetings:generate', ['--dry-run' => true])->expectsOutputToContain('16 pertemuan pada 1 kelas')->assertSuccessful();
        $this->assertSame(0, ClassMeeting::count());
        $this->artisan('meetings:generate')->assertSuccessful();
        $this->artisan('meetings:generate')->expectsOutputToContain('0 pertemuan')->assertSuccessful();
        $this->assertSame(16, ClassMeeting::count());
    }

    public function test_dibuat_di_tengah_semester_pertemuan_lampau_tidak_dihitung(): void
    {
        $this->jam('2027-01-05 09:00');
        MeetingPlanner::sync($this->kelas);
        $this->assertSame(16, ClassMeeting::count());
        $this->assertSame(0, ClassMeeting::all()->filter->isFinished()->count());
    }

    public function test_hadir_yang_disimpan_langsung_terlihat_mahasiswa_walau_belum_ditutup(): void
    {
        MeetingPlanner::sync($this->kelas);
        $this->jam('2026-12-14 08:05');
        $this->masuk($this->dosen);
        $this->putJson("/api/v1/class-meetings/{$this->ke(1)->id}/attendance", ['entries' => [['studentId' => $this->mhs->id, 'status' => 'hadir']]])->assertOk();
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/attendance/mine')->assertOk()
            ->assertJsonPath('data.classes.0.hadir', 1)->assertJsonPath('data.classes.0.total', 1)
            ->assertJsonPath('data.classes.0.meetings.0.status', 'hadir')->assertJsonPath('data.classes.0.meetings.0.ongoing', true);
    }

    public function test_ganti_jadwal_memberi_tahu_mahasiswa_dan_staf_bila_bentrok(): void
    {
        $lain = User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-lain']);
        $b = $this->buatKelas($lain, 2, 480, 600, $this->ruang('T-902'));   // Selasa, ruang lain
        $krs = Krs::where('student_id', $this->mhs->id)->firstOrFail();
        DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $b->id]);
        MeetingPlanner::sync($this->kelas);
        $this->masuk($this->dosen);

        $this->pindah($this->ke(1), '2026-12-17')->assertOk()->assertJsonPath('data.studentConflicts', 0);
        $this->assertSame(1, UserNotification::where('user_id', $this->mhs->id)->where('title', 'like', 'Jadwal berubah%')->count());

        $this->pindah($this->ke(1), '2026-12-15')->assertOk()->assertJsonPath('data.studentConflicts', 1);
        $this->assertSame(1, UserNotification::where('user_id', $this->mhs->id)->where('title', 'like', 'Jadwal bentrok%')->count());
        $staf = User::where('username', 'stafakademik')->value('id');
        $this->assertSame(1, UserNotification::where('user_id', $staf)->where('title', 'like', 'Bentrok jadwal mahasiswa%')->count());

        $this->masuk($this->mhs);
        $entri = collect($this->getJson('/api/v1/schedule/learning')->assertOk()->json('data.entries'))
            ->first(fn ($e) => $e['classId'] === $this->kelas->id && $e['number'] === 1);
        $this->assertSame([$b->course->code], $entri['conflictWith']);
        $this->getJson("/api/v1/schedule/learning/{$this->kelas->id}/1")->assertOk()->assertJsonPath('data.meeting.conflictWith.0', $b->course->code);
    }

    public function test_hanya_ganti_topik_tidak_mengirim_notifikasi(): void
    {
        MeetingPlanner::sync($this->kelas);
        $this->masuk($this->dosen);
        $this->pindah($this->ke(1), '2026-12-14', '08:00', '10:00', ['topic' => 'Pengantar'])->assertOk();
        $this->assertSame(0, UserNotification::count());
    }

    public function test_jadwal_mingguan_ditolak_bila_menimpa_pertemuan_pindahan(): void
    {
        $lain = User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-lain']);
        $b = $this->buatKelas($lain, 3, 480, 600, $this->ruang('T-902'));
        MeetingPlanner::sync($this->kelas);
        MeetingPlanner::sync($b);
        $this->masuk($lain);
        $this->pindah($this->ke(1, $b), '2026-12-18', '08:00', '10:00', ['roomId' => $this->ruang->id])->assertOk();   // Jumat, ruang T-901

        $this->masuk('stafakademik');
        $jumat = ['slots' => [['day' => 5, 'startTime' => '08:00', 'endTime' => '10:00', 'roomId' => $this->ruang->id]]];
        $this->putJson("/api/v1/class-offerings/{$this->kelas->id}/schedules", $jumat)->assertStatus(422);
        $this->assertSame(1, ClassSchedule::where('class_id', $this->kelas->id)->value('day'));
        $this->assertSame('2026-12-14', $this->tanggal(1));

        $jumat['slots'][0]['startTime'] = '13:00';
        $jumat['slots'][0]['endTime'] = '15:00';
        $this->putJson("/api/v1/class-offerings/{$this->kelas->id}/schedules", $jumat)->assertOk();
        $this->assertSame(1, UserNotification::where('user_id', $this->mhs->id)->where('title', 'like', 'Jadwal mingguan%')->count());
    }

    public function test_dosen_ganti_hari_dari_kalender_pembelajaran(): void
    {
        $this->masuk($this->dosen);
        // Alur tombol Ganti hari: daftar pertemuan kelas (membuat 1-16), cari nomornya, pindahkan, kalender ikut berubah.
        $row = collect($this->getJson("/api/v1/class-offerings/{$this->kelas->id}/meetings")->assertOk()->json('data.meetings'))->firstWhere('number', 2);
        $this->assertSame('2026-12-21', $row['date']);
        $this->patchJson("/api/v1/class-meetings/{$row['id']}", ['date' => '2026-12-22', 'startTime' => '13:30', 'endTime' => '16:00'])->assertOk();

        $entri = collect($this->getJson('/api/v1/schedule/learning')->assertOk()->json('data.entries'))->firstWhere('number', 2);
        $this->assertSame(['2026-12-22', '13:30', '16:00', '2026-12-21'], [$entri['date'], $entri['startTime'], $entri['endTime'], $entri['movedFromDate']]);

        // Mahasiswa tidak boleh memindahkan.
        $this->masuk($this->mhs);
        $this->patchJson("/api/v1/class-meetings/{$row['id']}", ['date' => '2026-12-23', 'startTime' => '08:00', 'endTime' => '10:00'])->assertStatus(403);
    }
}
