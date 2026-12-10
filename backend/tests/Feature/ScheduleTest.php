<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\AdvisorAssignment;
use App\Models\AuditLog;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\Course;
use App\Models\Room;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Jadwal kelas: hak akses, bentrok ruang dan dosen, KRS bentrok, kunci saat KRS menahan kelas (T-01, E-01, I-02, R-01). */
#[Group('stride')]
class ScheduleTest extends TestCase
{
    use RefreshDatabase;

    private StudyProgram $ti;

    private StudyProgram $si;

    private AcademicPeriod $period;

    private User $dosen;

    private Room $r1;

    private Room $r2;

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
        $this->r1 = Room::create(['code' => 'T-101', 'name' => 'Teori 101', 'capacity' => 40]);
        $this->r2 = Room::create(['code' => 'T-102', 'name' => 'Teori 102', 'capacity' => 40]);
        // mahasiswa01 butuh Dosen PA supaya bisa mengajukan KRS.
        AdvisorAssignment::create(['student_id' => User::where('username', 'mahasiswa01')->value('id'), 'lecturer_id' => $this->dosen->id]);
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function kelas(string $kode, int $kuota = 30, ?User $dosen = null, ?StudyProgram $prodi = null, ?AcademicPeriod $periode = null): ClassOffering
    {
        $prodi ??= $this->ti;
        $mk = Course::create(['code' => $kode, 'name' => 'MK '.$kode, 'credits' => 3, 'study_program_id' => $prodi->id]);

        return ClassOffering::create([
            'course_id' => $mk->id, 'period_id' => ($periode ?? $this->period)->id, 'lecturer_id' => ($dosen ?? $this->dosen)->id,
            'study_program_id' => $prodi->id, 'name' => 'A', 'quota' => $kuota,
        ]);
    }

    private function slot(int $day, string $start, string $end, ?Room $room = null): array
    {
        return ['day' => $day, 'startTime' => $start, 'endTime' => $end, 'roomId' => ($room ?? $this->r1)->id];
    }

    private function jadwal(ClassOffering $k, array $slots)
    {
        return $this->putJson("/api/v1/class-offerings/{$k->id}/schedules", ['slots' => $slots]);
    }

    private function dosenLain(string $username): User
    {
        return User::factory()->create(['role' => Role::Dosen, 'username' => $username, 'study_program_id' => $this->ti->id]);
    }

    // ---- Hak akses ----

    public static function peranProvider(): array
    {
        // [username, boleh tulis jadwal, boleh jadwal saya]
        return [
            'admin' => ['admin', false, false],
            'stafakademik' => ['stafakademik', true, false],
            'stafprodi' => ['stafprodi', true, false],
            'pimpinan' => ['pimpinan', false, false],
            'dosen01' => ['dosen01', false, true],
            'mahasiswa01' => ['mahasiswa01', false, true],
        ];
    }

    public function test_jadwal_butuh_login(): void
    {
        $this->getJson('/api/v1/class-offerings/01HZZZZZZZZZZZZZZZZZZZZZZZ/schedules')->assertStatus(401);
        $this->putJson('/api/v1/class-offerings/01HZZZZZZZZZZZZZZZZZZZZZZZ/schedules', ['slots' => []])->assertStatus(401);
        $this->getJson('/api/v1/schedule/mine')->assertStatus(401);
    }

    #[DataProvider('peranProvider')]
    public function test_e01_izin_jadwal_sesuai_matriks(string $username, bool $tulis, bool $mine): void
    {
        $k = $this->kelas('K1');
        $this->masuk($username);

        $this->putJson("/api/v1/class-offerings/{$k->id}/schedules", ['slots' => []])->assertStatus($tulis ? 200 : 403);
        $this->getJson('/api/v1/schedule/mine')->assertStatus($mine ? 200 : 403);
        // Baca jadwal kelas terbuka untuk semua role login (Mahasiswa TI: kelas prodinya).
        $this->getJson("/api/v1/class-offerings/{$k->id}/schedules")->assertOk();
    }

    // ---- Menyusun jadwal ----

    public function test_susun_jadwal_dan_baca_kembali_terurut(): void
    {
        $k = $this->kelas('K1');
        $this->masuk('stafakademik');

        $this->jadwal($k, [$this->slot(1, '08:00', '10:00')])->assertOk()
            ->assertJsonPath('data.slots.0.dayLabel', 'Senin')
            ->assertJsonPath('data.slots.0.startTime', '08:00')
            ->assertJsonPath('data.slots.0.roomCode', 'T-101');

        $this->getJson("/api/v1/class-offerings/{$k->id}/schedules")->assertOk()->assertJsonCount(1, 'data.slots');
        // Daftar kelas memuat ringkasan jadwal.
        $this->getJson("/api/v1/class-offerings/{$k->id}")->assertOk()->assertJsonPath('data.schedule.0.roomCode', 'T-101');

        // Diganti seluruhnya, bisa dikosongkan.
        $this->jadwal($k, [$this->slot(2, '09:00', '11:00')])->assertOk()->assertJsonCount(1, 'data.slots');
        $this->jadwal($k, [])->assertOk()->assertJsonCount(0, 'data.slots');
        $this->assertSame(0, ClassSchedule::where('class_id', $k->id)->count());
    }

    public function test_validasi_bentuk_slot(): void
    {
        $k = $this->kelas('K1');
        $this->masuk('stafakademik');

        $this->putJson("/api/v1/class-offerings/{$k->id}/schedules", [])->assertStatus(422);
        $this->putJson("/api/v1/class-offerings/{$k->id}/schedules", ['slots' => 'x'])->assertStatus(422);
        $this->jadwal($k, array_fill(0, 7, $this->slot(1, '08:00', '09:00')))->assertStatus(422);
        // Satu mata kuliah satu hari per minggu: dua slot ditolak walau tidak bertabrakan.
        $this->jadwal($k, [$this->slot(1, '08:00', '10:00'), $this->slot(3, '08:00', '10:00')])->assertStatus(422)->assertJsonValidationErrors(['slots'], 'error.details');
        $this->jadwal($k, [$this->slot(0, '08:00', '09:00')])->assertStatus(422);
        $this->jadwal($k, [$this->slot(8, '08:00', '09:00')])->assertStatus(422);
        $this->jadwal($k, [$this->slot(1, '8am', '09:00')])->assertStatus(422)->assertJsonPath('error.details', ['slots.0.startTime' => ['Format jam HH:MM.']]);
        $this->jadwal($k, [$this->slot(1, '25:00', '26:00')])->assertStatus(422);
        $this->jadwal($k, [$this->slot(1, '10:00', '09:00')])->assertStatus(422)->assertJsonPath('error.details', ['slots.0.endTime' => ['Jam selesai harus setelah jam mulai.']]);
        $this->jadwal($k, [$this->slot(1, '10:00', '10:00')])->assertStatus(422);
        $this->jadwal($k, [['day' => 1, 'startTime' => '08:00', 'endTime' => '09:00', 'roomId' => '01HZZZZZZZZZZZZZZZZZZZZZZZ']])->assertStatus(422);
        $this->assertSame(0, ClassSchedule::where('class_id', $k->id)->count());
    }

    public function test_satu_kelas_hanya_satu_slot_mingguan(): void
    {
        $k = $this->kelas('K1');
        $this->masuk('stafakademik');

        $this->jadwal($k, [$this->slot(1, '08:00', '10:00'), $this->slot(1, '10:00', '12:00')])->assertStatus(422);
        $this->jadwal($k, [$this->slot(1, '08:00', '10:00')])->assertOk()->assertJsonCount(1, 'data.slots');
        $this->assertSame(1, ClassSchedule::where('class_id', $k->id)->count());
    }

    public function test_ruang_nonaktif_dan_kapasitas_kurang_ditolak(): void
    {
        $kecil = Room::create(['code' => 'K-1', 'name' => 'Kecil', 'capacity' => 20]);
        $mati = Room::create(['code' => 'M-1', 'name' => 'Mati', 'capacity' => 100, 'status' => 'nonaktif']);
        $k = $this->kelas('K1', 30);
        $this->masuk('stafakademik');

        $this->jadwal($k, [$this->slot(1, '08:00', '10:00', $kecil)])->assertStatus(422)->assertJsonValidationErrors(['slots.0.roomId'], 'error.details');
        $this->jadwal($k, [$this->slot(1, '08:00', '10:00', $mati)])->assertStatus(422)->assertJsonValidationErrors(['slots.0.roomId'], 'error.details');
        $this->jadwal($k, [$this->slot(1, '08:00', '10:00')])->assertOk();
    }

    // ---- Bentrok ruang dan dosen (T-01) ----

    public function test_bentrok_ruang_antar_kelas_ditolak_dengan_petunjuk(): void
    {
        $a = $this->kelas('K1');
        $b = $this->kelas('K2', 30, $this->dosenLain('dosen-b'));
        $this->masuk('stafakademik');
        $this->jadwal($a, [$this->slot(1, '08:00', '10:00')])->assertOk();

        $this->jadwal($b, [$this->slot(1, '09:00', '11:00')])->assertStatus(422)
            ->assertJsonPath('error.details', ['slots.0.roomId' => ['Ruang T-101 sudah dipakai K1 kelas A pada Senin 08:00-10:00.']]);

        // Berurutan, ruang lain, atau hari lain tidak bentrok.
        $this->jadwal($b, [$this->slot(1, '10:00', '12:00')])->assertOk();
        $this->jadwal($b, [$this->slot(1, '09:00', '11:00', $this->r2)])->assertOk();
        $this->jadwal($b, [$this->slot(2, '09:00', '11:00')])->assertOk();
    }

    public function test_bentrok_dosen_antar_kelas_ditolak(): void
    {
        $a = $this->kelas('K1');
        $b = $this->kelas('K2'); // dosen yang sama
        $this->masuk('stafakademik');
        $this->jadwal($a, [$this->slot(1, '08:00', '10:00')])->assertOk();

        $this->jadwal($b, [$this->slot(1, '09:00', '11:00', $this->r2)])->assertStatus(422)
            ->assertJsonPath('error.details', ['slots.0.startTime' => ['Dosen sudah mengajar K1 kelas A pada Senin 08:00-10:00.']]);
        $this->jadwal($b, [$this->slot(1, '10:00', '12:00', $this->r2)])->assertOk();
    }

    public function test_bentrok_hanya_dalam_periode_yang_sama(): void
    {
        $lain = AcademicPeriod::create(['academic_year' => '2027/2028', 'semester' => 'ganjil', 'status' => 'draft']);
        $a = $this->kelas('K1');
        $b = $this->kelas('K2', 30, null, null, $lain);
        $this->masuk('stafakademik');

        $this->jadwal($a, [$this->slot(1, '08:00', '10:00')])->assertOk();
        $this->jadwal($b, [$this->slot(1, '08:00', '10:00')])->assertOk();
    }

    public function test_menyimpan_ulang_jadwal_sendiri_tidak_dianggap_bentrok(): void
    {
        $a = $this->kelas('K1');
        $this->masuk('stafakademik');
        $this->jadwal($a, [$this->slot(1, '08:00', '10:00')])->assertOk();
        $this->jadwal($a, [$this->slot(1, '08:00', '10:00')])->assertOk();
        $this->jadwal($a, [$this->slot(1, '09:00', '11:00')])->assertOk();
    }

    // ---- Cakupan prodi dan periode ----

    public function test_i02_staf_prodi_hanya_menyusun_jadwal_kelas_prodinya(): void
    {
        $milikTi = $this->kelas('K1');
        $milikSi = $this->kelas('S1', 30, $this->dosenLain('dosen-si'), $this->si);

        $this->masuk('stafprodi'); // TI
        $this->jadwal($milikTi, [$this->slot(1, '08:00', '10:00')])->assertOk();
        $this->jadwal($milikSi, [$this->slot(1, '08:00', '10:00', $this->r2)])->assertStatus(404);
        $this->assertSame(0, ClassSchedule::where('class_id', $milikSi->id)->count());

        $this->masuk('stafakademik');
        $this->jadwal($milikSi, [$this->slot(1, '08:00', '10:00', $this->r2)])->assertOk();
    }

    public function test_i02_mahasiswa_tidak_membaca_jadwal_kelas_prodi_lain(): void
    {
        $milikSi = $this->kelas('S1', 30, null, $this->si);
        $this->masuk('mahasiswa01'); // TI
        $this->getJson("/api/v1/class-offerings/{$milikSi->id}/schedules")->assertStatus(404);
    }

    public function test_periode_selesai_mengunci_jadwal(): void
    {
        $k = $this->kelas('K1');
        $this->period->update(['status' => 'selesai']);
        $this->masuk('stafakademik');
        $this->jadwal($k, [$this->slot(1, '08:00', '10:00')])->assertStatus(409)->assertJsonPath('error.type', 'period_closed');
    }

    // ---- KRS menahan kelas ----

    private function ajukanKrs(User $mhs, array $kelas): string
    {
        $this->masuk($mhs);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => array_map(fn ($k) => $k->id, $kelas)])->assertOk();

        return $this->postJson('/api/v1/krs/mine/submit')->assertOk()->json('data.id');
    }

    public function test_kelas_ditahan_krs_boleh_ganti_hari_jam_ruang_asal_tidak_bentrok_di_krs_pemilihnya(): void
    {
        $lain = $this->dosenLain('dosen-lain');
        $a = $this->kelas('K1');
        $b = $this->kelas('K2', 30, $lain);
        $this->masuk('stafakademik');
        $this->jadwal($a, [$this->slot(1, '08:00', '10:00')])->assertOk();
        $this->jadwal($b, [$this->slot(2, '08:00', '10:00', $this->r2)])->assertOk();
        $this->ajukanKrs(User::where('username', 'mahasiswa01')->firstOrFail(), [$a, $b]);

        $this->masuk('stafakademik');
        // Pindah ke jam yang bentrok dengan K2 di KRS mahasiswa: ditolak, jadwal lama tetap.
        $this->jadwal($a, [$this->slot(2, '09:00', '11:00')])->assertStatus(409)->assertJsonPath('error.type', 'class_in_use');
        $this->assertSame(480, ClassSchedule::where('class_id', $a->id)->value('start_minute'));
        // Pindah ke hari, jam, atau ruang yang tidak bentrok: boleh.
        $this->jadwal($a, [$this->slot(3, '13:00', '15:00')])->assertOk();
        $this->jadwal($a, [$this->slot(3, '13:00', '15:00', $this->r2)])->assertOk()->assertJsonPath('data.slots.0.roomCode', 'T-102');
        $this->jadwal($a, [$this->slot(4, '08:00', '10:00', $this->r2)])->assertOk();
        $this->assertSame(4, (int) ClassSchedule::where('class_id', $a->id)->value('day'));
        // Bentrok ruang dan dosen tetap ditolak seperti biasa.
        $this->jadwal($a, [$this->slot(2, '08:00', '10:00', $this->r2)])->assertStatus(422);
    }

    public function test_kelas_ditahan_krs_tanpa_jadwal_boleh_dijadwalkan_asal_tidak_bentrok_di_krs_pemilihnya(): void
    {
        $lain = $this->dosenLain('dosen-lain');
        $a = $this->kelas('K1');
        $b = $this->kelas('K2', 30, $lain);
        $this->masuk('stafakademik');
        $this->jadwal($b, [$this->slot(1, '08:00', '10:00', $this->r2)])->assertOk();
        $this->ajukanKrs(User::where('username', 'mahasiswa01')->firstOrFail(), [$a, $b]);   // K1 dipilih sebelum punya jadwal

        $this->masuk('stafakademik');
        $this->jadwal($a, [$this->slot(1, '09:00', '11:00')])->assertStatus(409)->assertJsonPath('error.type', 'class_in_use');
        $this->assertSame(0, ClassSchedule::where('class_id', $a->id)->count());
        $this->jadwal($a, [$this->slot(1, '10:00', '12:00')])->assertOk();
        $this->jadwal($a, [$this->slot(2, '10:00', '12:00')])->assertOk();
    }

    public function test_kuota_tidak_boleh_melebihi_kapasitas_ruang_terkecil(): void
    {
        $kecil = Room::create(['code' => 'K-1', 'name' => 'Kecil', 'capacity' => 25]);
        $k = $this->kelas('K1', 20);
        $this->masuk('stafakademik');
        $this->jadwal($k, [$this->slot(1, '08:00', '10:00', $kecil)])->assertOk();

        $this->patchJson("/api/v1/class-offerings/{$k->id}", ['quota' => 26])->assertStatus(422)->assertJsonValidationErrors(['quota'], 'error.details');
        $this->patchJson("/api/v1/class-offerings/{$k->id}", ['quota' => 25])->assertOk();
    }

    public function test_ganti_dosen_pengampu_tidak_boleh_bentrok_dengan_kelasnya_yang_lain(): void
    {
        $lain = $this->dosenLain('dosen-lain');
        $a = $this->kelas('K1');
        $b = $this->kelas('K2', 30, $lain);
        $this->masuk('stafakademik');
        $this->jadwal($a, [$this->slot(1, '08:00', '10:00')])->assertOk();
        $this->jadwal($b, [$this->slot(1, '09:00', '11:00', $this->r2)])->assertOk();

        $this->patchJson("/api/v1/class-offerings/{$b->id}", ['lecturerId' => $this->dosen->id])->assertStatus(422)->assertJsonValidationErrors(['lecturerId'], 'error.details');
        $this->assertSame($lain->id, $b->fresh()->lecturer_id);
    }

    // ---- Bentrok di KRS ----

    public function test_krs_menolak_kelas_yang_jadwalnya_bentrok(): void
    {
        $a = $this->kelas('K1');
        $b = $this->kelas('K2', 30, $this->dosenLain('dosen-b'));
        $c = $this->kelas('K3', 30, $this->dosenLain('dosen-c'));
        $d = $this->kelas('K4', 30, $this->dosenLain('dosen-d')); // tanpa jadwal
        $this->masuk('stafakademik');
        $this->jadwal($a, [$this->slot(1, '08:00', '10:00')])->assertOk();
        $this->jadwal($b, [$this->slot(1, '09:00', '11:00', $this->r2)])->assertOk();
        $this->jadwal($c, [$this->slot(1, '10:00', '12:00')])->assertOk();

        $this->masuk('mahasiswa01');
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => [$a->id, $b->id]])->assertStatus(422)
            ->assertJsonPath('error.details', ['classIds.1' => ['Jadwal bentrok dengan K1 kelas A (Senin 08:00-10:00).']]);
        // Berurutan lolos; kelas tanpa jadwal tidak bisa bentrok.
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => [$a->id, $c->id, $d->id]])->assertOk();
        $this->postJson('/api/v1/krs/mine/submit')->assertOk();
    }

    public function test_krs_memeriksa_ulang_bentrok_saat_diajukan(): void
    {
        $a = $this->kelas('K1');
        $b = $this->kelas('K2', 30, $this->dosenLain('dosen-b'));
        $this->masuk('mahasiswa01');
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => [$a->id, $b->id]])->assertOk(); // belum ada jadwal

        // Staf menjadwalkan keduanya bertabrakan sebelum diajukan (draf tidak menahan kelas).
        ClassSchedule::create(['class_id' => $a->id, 'day' => 1, 'start_minute' => 480, 'end_minute' => 600, 'room_id' => $this->r1->id]);
        ClassSchedule::create(['class_id' => $b->id, 'day' => 1, 'start_minute' => 540, 'end_minute' => 660, 'room_id' => $this->r2->id]);

        $this->postJson('/api/v1/krs/mine/submit')->assertStatus(422)->assertJsonValidationErrors(['classIds.1'], 'error.details');
        $this->assertSame(0, (int) ClassOffering::whereKey($a->id)->value('filled'));
    }

    // ---- Jadwal saya ----

    public function test_jadwal_saya_mahasiswa_dan_dosen(): void
    {
        $a = $this->kelas('K1');
        $b = $this->kelas('K2', 30, $this->dosenLain('dosen-b'));
        $c = $this->kelas('K3');
        $this->masuk('stafakademik');
        $this->jadwal($a, [$this->slot(1, '08:00', '10:00')])->assertOk();
        $this->jadwal($c, [$this->slot(3, '13:00', '15:00')])->assertOk();
        $this->jadwal($b, [$this->slot(2, '08:00', '10:00', $this->r2)])->assertOk();

        $this->masuk('mahasiswa01');
        // Draf belum muncul.
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => [$a->id, $c->id]])->assertOk();
        $this->getJson('/api/v1/schedule/mine')->assertOk()->assertJsonCount(0, 'data.entries');

        $this->postJson('/api/v1/krs/mine/submit')->assertOk();
        $res = $this->getJson('/api/v1/schedule/mine')->assertOk();
        $res->assertJsonCount(2, 'data.entries')
            ->assertJsonPath('data.entries.0.day', 1)
            ->assertJsonPath('data.entries.0.courseCode', 'K1')
            ->assertJsonPath('data.entries.0.krsStatus', 'diajukan')
            ->assertJsonPath('data.entries.1.dayLabel', 'Rabu')
            ->assertJsonPath('data.entries.1.courseCode', 'K3');

        // Dosen: hanya kelas yang ia ampu (K1, K3), bukan K2 milik dosen lain.
        $this->masuk($this->dosen);
        $res = $this->getJson('/api/v1/schedule/mine')->assertOk();
        $res->assertJsonCount(2, 'data.entries');
        $this->assertSame([null, null], collect($res->json('data.entries'))->pluck('krsStatus')->all());
        $this->assertSame(['K1', 'K3'], collect($res->json('data.entries'))->pluck('courseCode')->unique()->values()->all());
    }

    public function test_jadwal_saya_tanpa_periode_aktif_kosong(): void
    {
        $this->period->update(['status' => 'selesai']);
        $this->masuk('mahasiswa01');
        $this->getJson('/api/v1/schedule/mine')->assertOk()->assertJsonPath('data.period', null)->assertJsonCount(0, 'data.entries');
    }

    // ---- Audit dan database ----

    public function test_r01_perubahan_jadwal_tercatat_di_audit(): void
    {
        $k = $this->kelas('K1');
        $this->masuk('stafprodi');
        $this->jadwal($k, [$this->slot(1, '08:00', '10:00')])->assertOk();
        $this->jadwal($k, [$this->slot(2, '08:00', '10:00')])->assertOk();

        $log = AuditLog::where('action', 'class_schedule.update')->where('object_id', $k->id)->orderBy('created_at')->get();
        $this->assertCount(2, $log);
        $this->assertSame(User::where('username', 'stafprodi')->value('id'), $log->last()->user_id);
        $this->assertStringStartsWith('Senin 08:00-10:00', $log->last()->old_values['slots'][0]);
        $this->assertStringStartsWith('Selasa 08:00-10:00', $log->last()->new_values['slots'][0]);
    }

    public function test_database_menolak_jam_dan_hari_tidak_masuk_akal(): void
    {
        $k = $this->kelas('K1');
        foreach ([[0, 480, 540], [8, 480, 540], [1, 540, 480], [1, 480, 1500]] as [$day, $s, $e]) {
            try {
                DB::transaction(fn () => DB::table('class_schedules')->insert([
                    'id' => (string) Str::ulid(), 'class_id' => $k->id, 'day' => $day,
                    'start_minute' => $s, 'end_minute' => $e, 'room_id' => $this->r1->id,
                ]));
                $this->fail("Baris tidak valid lolos: $day $s $e");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_ruang_yang_dipakai_jadwal_tidak_bisa_dihapus_dari_database(): void
    {
        $k = $this->kelas('K1');
        ClassSchedule::create(['class_id' => $k->id, 'day' => 1, 'start_minute' => 480, 'end_minute' => 540, 'room_id' => $this->r1->id]);

        $this->expectException(QueryException::class);
        DB::table('rooms')->where('id', $this->r1->id)->delete();
    }
}
