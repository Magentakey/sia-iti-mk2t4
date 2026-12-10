<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Mail\NotificationMail;
use App\Models\AcademicEvent;
use App\Models\AcademicPeriod;
use App\Models\AdvisorAssignment;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\Course;
use App\Models\Krs;
use App\Models\Room;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Lonceng dan email notifikasi, pengingat terjadwal (I-01, E-02, R-02). */
#[Group('stride')]
class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private AcademicPeriod $period;

    private User $dosen;

    private User $mhs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
            'class_start_at' => '2027-01-04 00:00:00', 'class_end_at' => '2027-04-30 00:00:00',
        ]);
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    public static function semuaRole(): array
    {
        return array_map(fn (Role $r) => [$r->value], Role::cases());
    }

    // ---- API lonceng ----

    #[DataProvider('semuaRole')]
    public function test_semua_role_membaca_dan_menandai_notifikasi_sendiri(string $role): void
    {
        $user = User::factory()->create(['role' => $role, 'username' => 'u-'.$role]);
        Notifier::send($user, 'umum', 'Halo', 'Isi satu');
        Notifier::send($user, 'umum', 'Halo dua', 'Isi dua');
        $this->masuk($user);

        $res = $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('data.unread', 2)->assertJsonCount(2, 'data.items');
        $id = $res->json('data.items.0.id');
        $this->postJson("/api/v1/notifications/{$id}/read")->assertOk()->assertJsonPath('data.read', true);
        $this->getJson('/api/v1/notifications?unread=1')->assertOk()->assertJsonPath('data.unread', 1)->assertJsonCount(1, 'data.items');
        $this->postJson('/api/v1/notifications/read-all')->assertOk()->assertJsonPath('data.marked', 1);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('data.unread', 0);
    }

    public function test_notifikasi_orang_lain_tidak_terbaca_dan_butuh_login(): void
    {
        Notifier::send($this->mhs, 'umum', 'Rahasia mahasiswa', 'Isi');
        $id = UserNotification::where('user_id', $this->mhs->id)->value('id');

        $this->masuk('dosen01');
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(0, 'data.items');
        $this->postJson("/api/v1/notifications/{$id}/read")->assertStatus(404);
        $this->postJson('/api/v1/notifications/read-all')->assertOk()->assertJsonPath('data.marked', 0);
        $this->assertNull(UserNotification::find($id)->read_at);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/notifications')->assertStatus(401);
    }

    // ---- Pengirim ----

    public function test_kunci_dedupe_mencegah_notifikasi_ganda_dan_akun_nonaktif_dilewati(): void
    {
        $this->assertSame(1, Notifier::send($this->mhs, 'k', 'T', 'B', null, 'kunci-1'));
        $this->assertSame(0, Notifier::send($this->mhs, 'k', 'T', 'B', null, 'kunci-1'));
        $this->assertSame(1, Notifier::send($this->dosen, 'k', 'T', 'B', null, 'kunci-1'));   // akun lain boleh

        $this->mhs->update(['status' => 'nonaktif']);
        $this->assertSame(0, Notifier::send($this->mhs, 'k', 'T', 'B', null, 'kunci-2'));
    }

    public function test_email_terkirim_dengan_tautan_dan_teks_di_escape(): void
    {
        Mail::fake();
        Notifier::send($this->mhs, 'umum', 'Judul <b>x</b>', 'Isi <script>alert(1)</script>', '/krs');

        Mail::assertSent(NotificationMail::class, function (NotificationMail $m) {
            $html = $m->render();

            return $m->hasTo($this->mhs->email)
                && str_contains($html, config('notifications.frontend_url').'/krs')
                && ! str_contains($html, '<script>') && str_contains($html, '&lt;script&gt;');
        });
    }

    public function test_email_gagal_tidak_menggagalkan_aksi_dan_lonceng_tetap_ada(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP mati'));
        $this->assertSame(1, Notifier::send($this->mhs, 'umum', 'T', 'B'));
        $this->assertSame(1, UserNotification::where('user_id', $this->mhs->id)->count());
    }

    // ---- Pengingat terjadwal ----

    public function test_jadwal_akademik_diingatkan_sehari_sebelumnya_sekali_saja(): void
    {
        AcademicEvent::create(['title' => 'Seminar Nasional', 'kind' => 'seminar', 'start_date' => '2027-01-20', 'end_date' => '2027-01-21']);

        Carbon::setTestNow(Carbon::parse('2027-01-19 06:00:00', 'Asia/Jakarta'));   // sebelum jam pengingat
        $this->artisan('notifications:remind')->assertExitCode(0);
        $this->assertSame(0, UserNotification::where('kind', 'kalender')->count());

        Carbon::setTestNow(Carbon::parse('2027-01-19 08:00:00', 'Asia/Jakarta'));
        $this->artisan('notifications:remind')->assertExitCode(0);
        $aktif = User::where('status', 'aktif')->count();
        $this->assertSame($aktif, UserNotification::where('kind', 'kalender')->count());   // semua role
        $this->assertSame(1, UserNotification::where('user_id', $this->dosen->id)->where('kind', 'kalender')->count());

        $this->artisan('notifications:remind')->assertExitCode(0);                           // diulang: tidak ganda
        $this->assertSame($aktif, UserNotification::where('kind', 'kalender')->count());

        Carbon::setTestNow(Carbon::parse('2027-01-20 08:00:00', 'Asia/Jakarta'));           // hari H: tidak diingatkan lagi
        $this->artisan('notifications:remind')->assertExitCode(0);
        $this->assertSame($aktif, UserNotification::where('kind', 'kalender')->count());
    }

    private function kelasSenin(): ClassOffering
    {
        $ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $mk = Course::create(['code' => 'TI101', 'name' => 'Algoritma', 'credits' => 3, 'study_program_id' => $ti->id]);
        $k = ClassOffering::create(['course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => $this->dosen->id, 'study_program_id' => $ti->id, 'name' => 'A', 'quota' => 40]);
        $room = Room::firstOrCreate(['code' => 'R1'], ['name' => 'R1', 'capacity' => 40]);
        ClassSchedule::create(['class_id' => $k->id, 'day' => 1, 'start_minute' => 600, 'end_minute' => 700, 'room_id' => $room->id]);   // Senin 10:00
        AdvisorAssignment::create(['student_id' => $this->mhs->id, 'lecturer_id' => $this->dosen->id]);
        $krs = Krs::create(['student_id' => $this->mhs->id, 'period_id' => $this->period->id, 'status' => 'disetujui']);
        DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $k->id]);

        return $k;
    }

    public function test_pertemuan_diingatkan_dua_jam_sebelum_untuk_mahasiswa_dan_dosen(): void
    {
        $this->kelasSenin();

        Carbon::setTestNow(Carbon::parse('2027-01-04 07:00:00', 'Asia/Jakarta'));   // 3 jam sebelum
        $this->artisan('notifications:remind')->assertExitCode(0);
        $this->assertSame(0, UserNotification::where('kind', 'pembelajaran')->count());

        Carbon::setTestNow(Carbon::parse('2027-01-04 08:30:00', 'Asia/Jakarta'));   // 90 menit sebelum
        $this->artisan('notifications:remind')->assertExitCode(0);
        $this->assertSame(1, UserNotification::where('user_id', $this->mhs->id)->where('kind', 'pembelajaran')->count());
        $this->assertSame(1, UserNotification::where('user_id', $this->dosen->id)->where('kind', 'pembelajaran')->count());
        $this->assertStringContainsString('Pertemuan 1', UserNotification::where('kind', 'pembelajaran')->value('body'));
        $this->assertSame(2, UserNotification::where('kind', 'pembelajaran')->count());      // tidak ke role lain

        $this->artisan('notifications:remind')->assertExitCode(0);                              // diulang: tidak ganda
        $this->assertSame(2, UserNotification::where('kind', 'pembelajaran')->count());

        Carbon::setTestNow(Carbon::parse('2027-01-11 08:30:00', 'Asia/Jakarta'));            // minggu berikutnya = pertemuan 2
        $this->artisan('notifications:remind')->assertExitCode(0);
        $this->assertSame(4, UserNotification::where('kind', 'pembelajaran')->count());
    }

    public function test_pertemuan_pada_hari_libur_tidak_diingatkan(): void
    {
        $this->kelasSenin();
        AcademicEvent::create(['title' => 'Libur', 'kind' => 'libur', 'start_date' => '2027-01-04', 'end_date' => '2027-01-04']);

        Carbon::setTestNow(Carbon::parse('2027-01-04 08:30:00', 'Asia/Jakarta'));
        $this->artisan('notifications:remind')->assertExitCode(0);
        $this->assertSame(0, UserNotification::where('kind', 'pembelajaran')->count());
    }

    public function test_krs_yang_masih_draf_tidak_diingatkan(): void
    {
        $this->kelasSenin();
        Krs::query()->update(['status' => 'draf']);

        Carbon::setTestNow(Carbon::parse('2027-01-04 08:30:00', 'Asia/Jakarta'));
        $this->artisan('notifications:remind')->assertExitCode(0);
        $this->assertSame(0, UserNotification::where('user_id', $this->mhs->id)->where('kind', 'pembelajaran')->count());
        $this->assertSame(1, UserNotification::where('user_id', $this->dosen->id)->where('kind', 'pembelajaran')->count());
    }
}
