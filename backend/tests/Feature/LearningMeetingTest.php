<?php

namespace Tests\Feature;

use App\Models\AcademicEvent;
use App\Models\AcademicPeriod;
use App\Models\AdvisorAssignment;
use App\Models\AuditLog;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\Course;
use App\Models\Krs;
use App\Models\MeetingComment;
use App\Models\Room;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Detail pertemuan pembelajaran dan komentar (E-02, I-01, T-01, R-02). */
#[Group('stride')]
class LearningMeetingTest extends TestCase
{
    use RefreshDatabase;

    private AcademicPeriod $period;

    private User $dosen;

    private User $mhs;

    private ClassOffering $kelas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'class_start_at' => '2027-01-04 00:00:00', 'class_end_at' => '2027-04-30 00:00:00',
        ]);
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        $this->kelas = $this->buatKelas($this->dosen);
        $this->ikut($this->mhs, $this->kelas);
    }

    private function buatKelas(User $dosen, string $kode = 'TI101'): ClassOffering
    {
        $ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $mk = Course::create(['code' => $kode, 'name' => 'Algoritma '.$kode, 'credits' => 3, 'study_program_id' => $ti->id]);
        $k = ClassOffering::create(['course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => $dosen->id, 'study_program_id' => $ti->id, 'name' => 'A', 'quota' => 40]);
        $room = Room::firstOrCreate(['code' => 'R1'], ['name' => 'R1', 'capacity' => 40]);
        ClassSchedule::create(['class_id' => $k->id, 'day' => 1, 'start_minute' => 600, 'end_minute' => 700, 'room_id' => $room->id]);

        return $k;
    }

    private function ikut(User $mhs, ClassOffering $k, string $status = 'disetujui'): void
    {
        $krs = Krs::firstOrCreate(['student_id' => $mhs->id, 'period_id' => $this->period->id], ['status' => $status]);
        DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $k->id]);
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function url(?ClassOffering $k = null, int $n = 1): string
    {
        return '/api/v1/schedule/learning/'.($k ?? $this->kelas)->id.'/'.$n;
    }

    public function test_butuh_login(): void
    {
        $this->getJson($this->url())->assertStatus(401);
        $this->postJson($this->url().'/comments', ['body' => 'x'])->assertStatus(401);
    }

    #[DataProvider('perananLain')]
    public function test_role_selain_dosen_dan_mahasiswa_ditolak(string $username): void
    {
        $this->masuk($username);
        $this->getJson($this->url())->assertStatus(403);
        $this->postJson($this->url().'/comments', ['body' => 'x'])->assertStatus(403);
    }

    public static function perananLain(): array
    {
        return array_map(fn ($u) => [$u], ['admin', 'stafakademik', 'stafprodi', 'pimpinan', 'stafkeuangan']);
    }

    public function test_dosen_pengampu_dan_mahasiswa_peserta_melihat_detail(): void
    {
        foreach ([$this->dosen, $this->mhs] as $u) {
            $this->masuk($u);
            $this->getJson($this->url(null, 2))->assertOk()
                ->assertJsonPath('data.meeting.number', 2)->assertJsonPath('data.meeting.date', '2027-01-11')
                ->assertJsonPath('data.meeting.startTime', '10:00')->assertJsonPath('data.meeting.participants', 1)
                ->assertJsonPath('data.comments', []);
        }
    }

    public function test_orang_di_luar_kelas_mendapat_404(): void
    {
        $lain = User::factory()->create(['role' => 'dosen', 'username' => 'dosen-lain']);
        $this->masuk($lain);
        $this->getJson($this->url())->assertStatus(404);
        $this->postJson($this->url().'/comments', ['body' => 'x'])->assertStatus(404);

        $mhsLain = User::factory()->create(['role' => 'mahasiswa', 'username' => 'mhs-lain']);
        $this->masuk($mhsLain);
        $this->getJson($this->url())->assertStatus(404);
        $this->postJson($this->url().'/comments', ['body' => 'x'])->assertStatus(404);
        $this->assertSame(0, MeetingComment::count());
    }

    public function test_krs_draf_tidak_boleh_masuk_dan_nomor_tak_valid_404(): void
    {
        $lain = User::factory()->create(['role' => 'mahasiswa', 'username' => 'mhs-draf']);
        $this->ikut($lain, $this->kelas, 'draf');
        $this->masuk($lain);
        $this->getJson($this->url())->assertStatus(404);

        $this->masuk($this->mhs);
        $this->getJson($this->url(null, 17))->assertStatus(404);
        $this->getJson($this->url(null, 0))->assertStatus(404);
        $this->getJson('/api/v1/schedule/learning/tidak-ada/1')->assertStatus(404);
    }

    public function test_dosen_dan_mahasiswa_berbalas_komentar_dan_saling_diberi_tahu(): void
    {
        $this->masuk($this->dosen);
        $this->postJson($this->url(null, 3).'/comments', ['body' => '  Maaf, pertemuan ini saya berhalangan.  '])->assertStatus(201)
            ->assertJsonPath('data.body', 'Maaf, pertemuan ini saya berhalangan.')->assertJsonPath('data.authorRole', 'dosen');
        $this->assertSame(1, UserNotification::where('user_id', $this->mhs->id)->where('kind', 'komentar')->count());
        $this->assertSame(0, UserNotification::where('user_id', $this->dosen->id)->count());

        $this->masuk($this->mhs);
        $this->postJson($this->url(null, 3).'/comments', ['body' => 'Baik Pak, terima kasih.'])->assertStatus(201);
        $this->assertSame(1, UserNotification::where('user_id', $this->dosen->id)->where('kind', 'komentar')->count());

        $res = $this->getJson($this->url(null, 3))->assertOk()->assertJsonCount(2, 'data.comments');
        $this->assertSame(['dosen', 'mahasiswa'], array_column($res->json('data.comments'), 'authorRole'));
        // Komentar pertemuan lain tidak ikut.
        $this->getJson($this->url(null, 4))->assertOk()->assertJsonCount(0, 'data.comments');
        $this->assertSame(2, AuditLog::where('action', 'meeting.comment.post')->count());
    }

    public function test_komentar_divalidasi_dan_teks_dibiarkan_apa_adanya_untuk_di_escape_klien(): void
    {
        $this->masuk($this->mhs);
        $this->postJson($this->url().'/comments', [])->assertStatus(422);
        $this->postJson($this->url().'/comments', ['body' => '   '])->assertStatus(422);
        $this->postJson($this->url().'/comments', ['body' => str_repeat('a', 1001)])->assertStatus(422);
        $this->postJson($this->url().'/comments', ['body' => 'a', 'userId' => 'orang-lain', 'class_id' => 'x'])->assertStatus(201);
        $this->assertSame($this->mhs->id, MeetingComment::sole()->user_id);   // pengirim selalu dari sesi (E-02)
        $this->assertSame($this->kelas->id, MeetingComment::sole()->class_id);
    }

    public function test_tidak_ada_api_ubah_atau_hapus_komentar(): void
    {
        $this->masuk($this->mhs);
        $id = $this->postJson($this->url().'/comments', ['body' => 'x'])->json('data.id');
        $this->putJson($this->url().'/comments/'.$id, ['body' => 'y'])->assertStatus(404);
        $this->deleteJson($this->url().'/comments/'.$id)->assertStatus(404);
    }

    public function test_pertemuan_pada_hari_libur_dilewati_nomornya(): void
    {
        AcademicEvent::create(['title' => 'Libur', 'kind' => 'libur', 'start_date' => '2027-01-04', 'end_date' => '2027-01-04']);
        $this->masuk($this->mhs);
        $this->getJson($this->url(null, 1))->assertOk()->assertJsonPath('data.meeting.date', '2027-01-11');
    }

    public function test_dosen_pa_bukan_pengampu_tidak_mendapat_akses(): void
    {
        $pa = User::factory()->create(['role' => 'dosen', 'username' => 'dosen-pa']);
        AdvisorAssignment::create(['student_id' => $this->mhs->id, 'lecturer_id' => $pa->id]);
        $this->masuk($pa);
        $this->getJson($this->url())->assertStatus(404);
    }

    public function test_jadwal_pembelajaran_memuat_jumlah_komentar_semua_penulis_per_pertemuan(): void
    {
        $this->masuk($this->dosen);
        $this->postJson($this->url(null, 2).'/comments', ['body' => 'satu'])->assertStatus(201);
        $this->masuk($this->mhs);
        $this->postJson($this->url(null, 2).'/comments', ['body' => 'dua'])->assertStatus(201);
        $this->postJson($this->url(null, 5).'/comments', ['body' => 'tiga'])->assertStatus(201);

        foreach ([$this->mhs, $this->dosen] as $u) {
            $this->masuk($u);
            $e = collect($this->getJson('/api/v1/schedule/learning')->assertOk()->json('data.entries'))->keyBy('number');
            $this->assertSame([0, 2, 0, 1], [$e[1]['commentCount'], $e[2]['commentCount'], $e[3]['commentCount'], $e[5]['commentCount']]);
        }
        $this->getJson($this->url(null, 2))->assertOk()->assertJsonPath('data.meeting.commentCount', 2);
    }
}
