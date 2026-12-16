<?php

namespace Tests\Feature;

use App\Models\AcademicEvent;
use App\Models\AcademicPeriod;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\Course;
use App\Models\Room;
use App\Models\StudyProgram;
use App\Models\User;
use App\Support\MeetingPlanner;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Jadwal seluruh akademik: lintas prodi, filter, dan penanda bentrok ruang atau dosen. */
#[Group('stride')]
class AcademicScheduleTest extends TestCase
{
    use RefreshDatabase;

    private AcademicPeriod $period;

    private Room $ruang;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        AcademicEvent::query()->delete();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00', 'Asia/Jakarta'));
        $this->period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
            'class_start_at' => '2026-12-14', 'class_end_at' => '2027-05-28',
        ]);
        $this->ruang = Room::create(['code' => 'T-901', 'name' => 'T-901', 'capacity' => 60]);
    }

    private function masuk(string $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', $user)->firstOrFail());
    }

    private function kelas(string $prodi, Room $room, ?string $dosen = null): ClassOffering
    {
        $p = StudyProgram::where('code', $prodi)->firstOrFail();
        $mk = Course::create(['code' => 'J'.(++$this->seq), 'name' => 'MK J'.$this->seq, 'credits' => 3, 'study_program_id' => $p->id]);
        $lecturer = $dosen ? User::where('username', $dosen)->value('id') : User::factory()->create(['role' => 'dosen', 'username' => 'd'.$this->seq])->id;
        $k = ClassOffering::create(['course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => $lecturer, 'study_program_id' => $p->id, 'name' => 'A', 'quota' => 40]);
        ClassSchedule::create(['class_id' => $k->id, 'day' => 1, 'start_minute' => 480, 'end_minute' => 600, 'room_id' => $room->id]);

        return $k;
    }

    private function ambil(string $query = ''): array
    {
        $this->masuk('stafakademik');

        return $this->getJson('/api/v1/schedule/academic'.$query)->assertOk()->json('data');
    }

    public function test_menampilkan_satu_minggu_seluruh_prodi_dan_bisa_difilter(): void
    {
        $a = $this->kelas('TI', $this->ruang);
        $this->kelas('SI', Room::create(['code' => 'T-902', 'name' => 'T-902', 'capacity' => 60]));
        $data = $this->ambil();
        $this->assertSame('2026-12-14', $data['week']['from']);
        $this->assertCount(2, $data['items']);
        $this->assertSame(0, $data['clashCount']);   // waktu sama, ruang dan dosen beda
        $this->assertCount(2, $data['options']['programs']);
        $this->assertSame([$a->id], array_column($this->ambil('?programId='.$a->study_program_id)['items'], 'classId'));
        $this->assertSame([], $this->ambil('?day=2')['items']);
        $this->assertSame([$a->id], array_column($this->ambil('?roomId='.$this->ruang->id)['items'], 'classId'));
        $this->assertSame(0, ClassMeeting::count());   // hanya membaca
    }

    public function test_bentrok_ruang_ditandai_walau_kelas_lawannya_tersaring(): void
    {
        $a = $this->kelas('TI', $this->ruang);
        $this->kelas('SI', $this->ruang);
        $data = $this->ambil('?programId='.$a->study_program_id);
        $this->assertSame(['ruang'], $data['items'][0]['clashes'][0]['types']);
        $this->assertSame(32, $data['clashCount']);
        $this->assertCount(32, $this->ambil('?onlyClashes=1')['items']);
    }

    public function test_bentrok_dosen_ditandai(): void
    {
        $this->kelas('TI', $this->ruang, 'dosen01');
        $this->kelas('SI', Room::create(['code' => 'T-902', 'name' => 'T-902', 'capacity' => 60]), 'dosen01');
        $this->assertSame(['dosen'], $this->ambil()['items'][0]['clashes'][0]['types']);
    }

    public function test_pertemuan_yang_dipindah_atau_batal_ikut_dipakai(): void
    {
        $a = $this->kelas('TI', $this->ruang);
        $this->kelas('SI', $this->ruang);
        MeetingPlanner::sync($a);
        $m = ClassMeeting::where('class_id', $a->id)->where('number', 1)->firstOrFail();
        $m->forceFill(['original_date' => '2026-12-14', 'original_start_minute' => 480, 'meeting_date' => '2026-12-15'])->save();
        $data = $this->ambil();
        $this->assertSame(['2026-12-14', '2026-12-15'], array_column($data['items'], 'date'));
        $this->assertSame([], $data['items'][0]['clashes']);
        $this->assertSame('2026-12-14', $data['items'][1]['movedFromDate']);
        ClassMeeting::where('class_id', $a->id)->update(['cancelled_at' => now()]);
        $this->assertSame(0, $this->ambil()['clashCount']);
    }

    public function test_hanya_staf_akademik(): void
    {
        foreach (['admin', 'stafprodi', 'dosen01', 'mahasiswa01'] as $user) {
            $this->masuk($user);
            $this->getJson('/api/v1/schedule/academic')->assertStatus(403);
        }
    }
}
