<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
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

    private function pertemuan(ClassOffering $k, int $no, string $tgl, ?Room $r = null): ClassMeeting
    {
        $asal = $r ?? Room::firstOrCreate(['code' => 'RL-U9'], ['name' => 'Umum', 'capacity' => 40]);

        return ClassMeeting::create(['class_id' => $k->id, 'number' => $no, 'meeting_date' => $tgl, 'start_minute' => 480, 'end_minute' => 540, 'room_id' => $asal->id, 'created_by' => $this->dosen->id]);
    }

    private function pindah(ClassMeeting $m, string $tgl)
    {
        return $this->patchJson("/api/v1/class-meetings/{$m->id}", ['date' => $tgl, 'startTime' => '08:00', 'endTime' => '09:00', 'roomId' => $this->labSi->id]);
    }

    public function test_pinjaman_satu_tanggal_dan_rentang_hanya_membuka_tanggal_itu(): void
    {
        $kelas = $this->kelas($this->ti);
        [$t1, $t2, $t3] = array_map(fn ($n) => ClassMeeting::now()->addDays($n)->format('Y-m-d'), [10, 11, 12]);
        $m4 = $this->pertemuan($kelas, 4, $t1);
        $m5 = $this->pertemuan($kelas, 5, $t2);
        $m6 = $this->pertemuan($kelas, 6, $t3);
        $body = fn (array $extra) => ['classId' => $kelas->id, 'roomId' => $this->labSi->id, 'reason' => 'Praktikum satu kali'] + $extra;
        $kemarin = ClassMeeting::now()->subDay()->format('Y-m-d');

        $this->masuk('stafprodi');
        $this->postJson('/api/v1/room-loans', $body(['dateFrom' => $kemarin]))->assertStatus(422)->assertJsonValidationErrors(['dateFrom'], 'error.details');
        $this->postJson('/api/v1/room-loans', $body(['dateFrom' => 'besok']))->assertStatus(422);
        $this->postJson('/api/v1/room-loans', $body(['dateTo' => $t2]))->assertStatus(422)->assertJsonValidationErrors(['dateFrom'], 'error.details');
        $this->postJson('/api/v1/room-loans', $body(['dateFrom' => $t2, 'dateTo' => $t1]))->assertStatus(422)->assertJsonValidationErrors(['dateTo'], 'error.details');
        $this->postJson('/api/v1/room-loans', $body(['dateFrom' => $t1, 'dates' => [$t2]]))->assertStatus(422)->assertJsonValidationErrors(['dates'], 'error.details');
        $id = $this->postJson('/api/v1/room-loans', $body(['dateFrom' => $t1]))->assertStatus(201)->assertJsonPath('data.dateFrom', $t1)->assertJsonPath('data.dateTo', null)->assertJsonPath('data.status', 'diajukan')->json('data.id');
        $this->postJson('/api/v1/room-loans', $body(['dateFrom' => $t1, 'dateTo' => $t2]))->assertStatus(422);
        $this->postJson('/api/v1/room-loans', $body(['dates' => [$t3, $t1]]))->assertStatus(422);
        $this->postJson('/api/v1/room-loans', $body([]))->assertStatus(422);

        $this->masuk('sp-si');
        $this->postJson("/api/v1/room-loans/{$id}/decision", ['decision' => 'setuju'])->assertOk();

        $this->masuk('stafprodi');
        $this->pindah($m4, $t1)->assertOk();
        $this->pindah($m5, $t2)->assertStatus(422)->assertJsonValidationErrors(['roomId'], 'error.details');
        $this->jadwal($kelas)->assertStatus(422);
        // Rentang t2 sampai t3 tidak beririsan dengan pinjaman t1, jadi boleh diajukan dan setelah disetujui membuka keduanya.
        $id2 = $this->postJson('/api/v1/room-loans', $body(['dateFrom' => $t2, 'dateTo' => $t3]))->assertStatus(201)->assertJsonPath('data.dateTo', $t3)->json('data.id');
        $this->masuk('sp-si');
        $this->postJson("/api/v1/room-loans/{$id2}/decision", ['decision' => 'setuju'])->assertOk();
        $this->masuk('stafprodi');
        $this->pindah($m5, $t2)->assertOk();
        $this->pindah($m6, $t3)->assertOk();
    }

    public function test_pinjaman_tanggal_lompat_dan_semua_tanggal(): void
    {
        $kelas = $this->kelas($this->ti);
        [$t1, $t2, $t3] = array_map(fn ($n) => ClassMeeting::now()->addDays($n)->format('Y-m-d'), [10, 11, 12]);
        $m4 = $this->pertemuan($kelas, 4, $t1);
        $m5 = $this->pertemuan($kelas, 5, $t2);
        $m6 = $this->pertemuan($kelas, 6, $t3);
        $body = fn (array $extra) => ['classId' => $kelas->id, 'roomId' => $this->labSi->id, 'reason' => 'Praktikum lompat'] + $extra;

        $this->masuk('stafprodi');
        $id = $this->postJson('/api/v1/room-loans', $body(['dates' => [$t3, $t1]]))->assertStatus(201)->assertJsonPath('data.dates', [$t1, $t3])->json('data.id');
        $this->postJson('/api/v1/room-loans', $body(['dateFrom' => $t3]))->assertStatus(422);
        $this->postJson('/api/v1/room-loans', $body(['dates' => [$t2]]))->assertStatus(201);
        $this->masuk('sp-si');
        $this->postJson("/api/v1/room-loans/{$id}/decision", ['decision' => 'setuju'])->assertOk();

        $this->masuk('stafprodi');
        $this->pindah($m4, $t1)->assertOk();
        $this->pindah($m5, $t2)->assertStatus(422)->assertJsonValidationErrors(['roomId'], 'error.details');
        $this->pindah($m6, $t3)->assertOk();

        // Ajuan tanpa tanggal (semua) beririsan dengan ajuan aktif lain; setelah yang aktif dicabut baru boleh.
        $this->postJson('/api/v1/room-loans', $body([]))->assertStatus(422);
        $this->masuk('sp-si');
        $this->postJson("/api/v1/room-loans/{$id}/decision", ['decision' => 'cabut', 'note' => 'Dipakai sendiri'])->assertOk();
        $kode = collect($this->getJson('/api/v1/rooms?owned=1&status=aktif')->assertOk()->json('data'))->pluck('studyProgramCode');
        $this->assertTrue($kode->isNotEmpty() && ! $kode->contains(null));
    }

    public function test_persetujuan_memindah_pertemuan_ke_ruang_pinjaman_dan_pencabutan_mengembalikan(): void
    {
        $kelas = $this->kelas($this->ti);
        [$t1, $t2, $t3] = array_map(fn ($n) => ClassMeeting::now()->addDays($n)->format('Y-m-d'), [10, 11, 12]);
        $m4 = $this->pertemuan($kelas, 4, $t1);
        $m5 = $this->pertemuan($kelas, 5, $t2);
        $m6 = $this->pertemuan($kelas, 6, $t3);
        $asalId = $m4->room_id;
        $this->pertemuan($this->kelas($this->si), 1, $t3, $this->labSi); // bentrok di ruang pinjaman pada t3

        $this->masuk('stafprodi');
        $id = $this->postJson('/api/v1/room-loans', ['classId' => $kelas->id, 'roomId' => $this->labSi->id, 'reason' => 'Praktikum tiga hari', 'dates' => [$t1, $t2, $t3]])->assertStatus(201)->json('data.id');

        $this->masuk('sp-si');
        $this->postJson("/api/v1/room-loans/{$id}/decision", ['decision' => 'setuju'])->assertOk()
            ->assertJsonPath('data.scheduleUpdate.moved', 2)->assertJsonPath('data.scheduleUpdate.skipped', 1);
        $this->assertSame($this->labSi->id, $m4->fresh()->room_id);
        $this->assertSame($this->labSi->id, $m5->fresh()->room_id);
        $this->assertSame($asalId, $m6->fresh()->room_id);
        $this->getJson("/api/v1/rooms/{$this->labSi->id}/day?date={$t1}")->assertOk()->assertJsonCount(1, 'data.entries')->assertJsonPath('data.entries.0.label', 'Pertemuan 4');
        $this->assertGreaterThan(0, UserNotification::where('user_id', $this->dosen->id)->where('kind', 'pembelajaran')->count());

        $this->postJson("/api/v1/room-loans/{$id}/decision", ['decision' => 'cabut', 'note' => 'Dipakai sendiri'])->assertOk()
            ->assertJsonPath('data.scheduleUpdate.reverted', 2)->assertJsonPath('data.scheduleUpdate.stuck', 0);
        $this->assertSame($asalId, $m4->fresh()->room_id);
        $this->assertSame($asalId, $m5->fresh()->room_id);
        $this->getJson("/api/v1/rooms/{$this->labSi->id}/day?date={$t1}")->assertOk()->assertJsonCount(0, 'data.entries');
    }

    public function test_jadwal_ruang_tujuh_hari_berpaginasi(): void
    {
        $kelas = $this->kelas($this->si);
        [$d1, $d2, $d3, $d9, $akhir] = array_map(fn ($n) => ClassMeeting::now()->addDays($n)->format('Y-m-d'), [1, 2, 3, 9, 7]);
        $this->pertemuan($kelas, 1, $d2, $this->labSi);
        $this->pertemuan($kelas, 2, $d1, $this->labSi);
        $this->pertemuan($kelas, 3, $d3, $this->labSi);
        $this->pertemuan($kelas, 4, $d9, $this->labSi);
        $url = "/api/v1/rooms/{$this->labSi->id}/day?date={$d1}&days=7&perPage=2";

        $this->masuk('sp-si');
        $this->getJson($url)->assertOk()->assertJsonPath('data.days', 7)->assertJsonPath('data.to', $akhir)
            ->assertJsonPath('meta.total', 3)->assertJsonPath('meta.totalPages', 2)->assertJsonCount(2, 'data.entries')
            ->assertJsonPath('data.entries.0.date', $d1)->assertJsonPath('data.entries.1.date', $d2);
        $this->getJson($url.'&page=2')->assertOk()->assertJsonCount(1, 'data.entries')->assertJsonPath('data.entries.0.date', $d3);
        $this->getJson("/api/v1/rooms/{$this->labSi->id}/day?date={$d1}&days=31")->assertStatus(422);
        $this->getJson("/api/v1/rooms/{$this->labSi->id}/day?date={$d1}&days=30")->assertOk()->assertJsonPath('data.days', 30);
        $this->getJson("/api/v1/rooms/{$this->labSi->id}/day?date={$d1}&days=all")->assertOk();
        $this->getJson("/api/v1/rooms/{$this->labSi->id}/day?date={$d1}")->assertOk()->assertJsonCount(1, 'data.entries')->assertJsonPath('meta', null);
    }

    public function test_jadwal_ruang_memuat_jadwal_mingguan_dan_pinjaman_disetujui(): void
    {
        $kelas = $this->kelas($this->ti);
        $umum = Room::create(['code' => 'RL-U7', 'name' => 'Umum 7', 'capacity' => 40]);
        ClassSchedule::create(['class_id' => $kelas->id, 'day' => 1, 'start_minute' => 480, 'end_minute' => 540, 'room_id' => $umum->id]);
        $senin = ClassMeeting::now()->next('monday');
        $selasa = $senin->addDay();
        [$sen, $sel] = [$senin->format('Y-m-d'), $selasa->format('Y-m-d')];
        $hari = fn (Room $r, string $tgl) => "/api/v1/rooms/{$r->id}/day?date={$tgl}";

        $this->masuk('sp-si');
        $this->getJson($hari($umum, $sen))->assertOk()->assertJsonCount(1, 'data.entries')
            ->assertJsonPath('data.entries.0.kind', 'mingguan')->assertJsonPath('data.entries.0.startTime', '08:00')->assertJsonPath('data.entries.0.date', $sen);
        $this->getJson($hari($umum, $sel))->assertOk()->assertJsonCount(0, 'data.entries');

        $this->masuk('stafprodi');
        $id1 = $this->postJson('/api/v1/room-loans', ['classId' => $kelas->id, 'roomId' => $this->labSi->id, 'reason' => 'Praktikum Senin', 'dateFrom' => $sen])->assertStatus(201)->json('data.id');
        $id2 = $this->postJson('/api/v1/room-loans', ['classId' => $kelas->id, 'roomId' => $this->labSi->id, 'reason' => 'Praktikum Selasa', 'dateFrom' => $sel])->assertStatus(201)->json('data.id');
        $this->masuk('sp-si');
        $this->getJson($hari($this->labSi, $sen))->assertOk()->assertJsonCount(0, 'data.entries'); // belum disetujui
        $this->postJson("/api/v1/room-loans/{$id1}/decision", ['decision' => 'setuju'])->assertOk();
        $this->postJson("/api/v1/room-loans/{$id2}/decision", ['decision' => 'setuju'])->assertOk();

        // Senin: ada jadwal mingguan jam 08:00, jadi pinjaman tampil di ruang pinjaman dan hilang dari ruang asal.
        $this->getJson($hari($this->labSi, $sen))->assertOk()->assertJsonCount(1, 'data.entries')
            ->assertJsonPath('data.entries.0.kind', 'pinjaman')->assertJsonPath('data.entries.0.startTime', '08:00')->assertJsonPath('data.entries.0.courseCode', 'RL1');
        $this->getJson($hari($umum, $sen))->assertOk()->assertJsonCount(0, 'data.entries');
        // Selasa: tidak ada jadwal mingguan, tampil tanpa jam.
        $this->getJson($hari($this->labSi, $sel))->assertOk()->assertJsonCount(1, 'data.entries')
            ->assertJsonPath('data.entries.0.kind', 'pinjaman')->assertJsonPath('data.entries.0.startTime', null);
        // Tampilan 7 hari memuat keduanya, urut tanggal.
        $this->getJson($hari($this->labSi, $sen).'&days=7')->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.entries.0.date', $sen)->assertJsonPath('data.entries.1.date', $sel);

        // Dicabut: kembali ke ruang asal.
        $this->postJson("/api/v1/room-loans/{$id1}/decision", ['decision' => 'cabut', 'note' => 'Dipakai sendiri'])->assertOk();
        $this->getJson($hari($this->labSi, $sen))->assertOk()->assertJsonCount(0, 'data.entries');
        $this->getJson($hari($umum, $sen))->assertOk()->assertJsonCount(1, 'data.entries')->assertJsonPath('data.entries.0.kind', 'mingguan');
    }
}
