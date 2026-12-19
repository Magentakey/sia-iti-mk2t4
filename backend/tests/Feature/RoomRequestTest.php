<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicEvent;
use App\Models\ClassMeeting;
use App\Models\Room;
use App\Models\RoomRequest;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\ScheduleConflict;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Peminjaman ruang untuk kegiatan oleh mahasiswa dan dosen: ajuan, keputusan staf pemilik, bentrok, jadwal ruang (v1.74.0). */
class RoomRequestTest extends TestCase
{
    use RefreshDatabase;

    private Room $umum;

    private Room $labSi;

    private string $tgl;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $si = StudyProgram::where('code', 'SI')->firstOrFail();
        User::factory()->create(['role' => Role::StafProdi, 'username' => 'sp-si', 'study_program_id' => $si->id]);
        $this->umum = Room::create(['code' => 'RQ-U1', 'name' => 'Aula', 'capacity' => 50]);
        $this->labSi = Room::create(['code' => 'RQ-S1', 'name' => 'Lab SI', 'capacity' => 30, 'study_program_id' => $si->id]);
        $this->tgl = ClassMeeting::now()->addDays(5)->format('Y-m-d');
    }

    private function masuk(string $username): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', $username)->firstOrFail());
    }

    private function ajukan(?Room $r = null, array $lain = [])
    {
        return $this->postJson('/api/v1/room-requests', $lain + ['roomId' => ($r ?? $this->umum)->id, 'title' => 'Rapat HMTI', 'date' => $this->tgl, 'startTime' => '13:00', 'endTime' => '15:00', 'participants' => 20, 'reason' => 'Rapat kerja himpunan']);
    }

    private function putuskan(string $id, string $keputusan, ?string $catatan = null)
    {
        return $this->postJson("/api/v1/room-requests/{$id}/decision", ['decision' => $keputusan, 'note' => $catatan]);
    }

    public function test_mahasiswa_dan_dosen_mengajukan_dan_hanya_staf_pemilik_memutuskan(): void
    {
        $this->masuk('mahasiswa01');
        $a = $this->ajukan()->assertStatus(201)->assertJsonPath('data.status', 'diajukan')->assertJsonPath('data.canCancel', true)->json('data.id');
        $b = $this->ajukan($this->labSi)->assertStatus(201)->assertJsonPath('data.ownerCode', 'SI')->json('data.id');
        $this->assertSame(1, UserNotification::where('user_id', User::where('username', 'stafakademik')->value('id'))->where('kind', 'ruang')->count());
        $this->assertSame(1, UserNotification::where('user_id', User::where('username', 'sp-si')->value('id'))->where('kind', 'ruang')->count());
        $this->putuskan($a, 'setuju')->assertStatus(403);
        $this->getJson('/api/v1/room-requests')->assertOk()->assertJsonCount(2, 'data');

        $this->masuk('dosen01');
        $this->getJson('/api/v1/room-requests')->assertOk()->assertJsonCount(0, 'data');
        $this->ajukan($this->umum, ['startTime' => '16:00', 'endTime' => '17:00'])->assertStatus(201);

        $this->masuk('stafprodi');
        $this->putuskan($b, 'setuju')->assertStatus(404);
        $this->masuk('stafakademik');
        $this->putuskan($b, 'setuju')->assertStatus(404);
        $this->putuskan($a, 'tolak')->assertStatus(422);
        $this->putuskan($a, 'setuju')->assertOk()->assertJsonPath('data.status', 'disetujui');
        $this->putuskan($a, 'setuju')->assertStatus(409);
        $this->getJson('/api/v1/room-requests')->assertOk()->assertJsonCount(2, 'data');

        $this->masuk('sp-si');
        $this->putuskan($b, 'setuju')->assertOk();
        $this->putuskan($b, 'cabut', 'Ruang dipakai ujian')->assertOk()->assertJsonPath('data.status', 'dicabut');
        $this->assertSame(3, UserNotification::where('user_id', User::where('username', 'mahasiswa01')->value('id'))->where('kind', 'ruang')->count());
    }

    public function test_ruang_tetap_bisa_diajukan_dan_disetujui_pada_hari_libur(): void
    {
        AcademicEvent::create(['title' => 'Libur uji', 'kind' => 'libur', 'start_date' => $this->tgl, 'end_date' => $this->tgl]);
        $this->masuk('mahasiswa01');
        $id = $this->ajukan()->assertStatus(201)->json('data.id');
        $this->masuk('stafakademik');
        $this->putuskan($id, 'setuju')->assertOk()->assertJsonPath('data.status', 'disetujui');
    }

    public function test_validasi_dan_bentrok_menyebut_kegiatan_yang_memakai_ruang(): void
    {
        $this->masuk('mahasiswa01');
        $this->ajukan(null, ['date' => ClassMeeting::now()->subDay()->format('Y-m-d')])->assertStatus(422);
        $this->ajukan(null, ['startTime' => '15:00', 'endTime' => '14:00'])->assertStatus(422);
        $this->ajukan(null, ['participants' => 500])->assertStatus(422);
        $this->postJson('/api/v1/room-requests', ['roomId' => $this->umum->id, 'title' => 'x'])->assertStatus(422);
        $a = $this->ajukan()->assertStatus(201)->json('data.id');
        $this->ajukan()->assertStatus(422);   // pengajuan ganda untuk jam yang beririsan

        $this->masuk('dosen01');
        $b = $this->ajukan(null, ['title' => 'Seminar dosen', 'startTime' => '14:00', 'endTime' => '16:00'])->assertStatus(201)->json('data.id');

        $this->masuk('stafakademik');
        $this->putuskan($a, 'setuju')->assertOk();
        $msg = $this->putuskan($b, 'setuju')->assertStatus(422)->json('error.details.decision.0');
        $this->assertStringContainsString('bentrok dengan kegiatan "Rapat HMTI" oleh', $msg);

        $this->masuk('dosen01');
        $msg = $this->ajukan(null, ['startTime' => '14:30', 'endTime' => '15:30', 'title' => 'Lain'])->assertStatus(422)->json('error.details.roomId.0');
        $this->assertStringContainsString("pada {$this->tglFormat()} 13:00-15:00.", $msg);
        $this->postJson("/api/v1/room-requests/{$a}/cancel")->assertStatus(404);

        $this->masuk('mahasiswa01');
        $this->postJson("/api/v1/room-requests/{$a}/cancel")->assertOk()->assertJsonPath('data.status', 'dibatalkan');
        $this->postJson("/api/v1/room-requests/{$a}/cancel")->assertStatus(409);
        $this->assertNull(ScheduleConflict::roomBusy($this->umum->id, $this->tgl, 13 * 60, 15 * 60));
    }

    public function test_kegiatan_disetujui_tampil_di_jadwal_ruang_dan_menjadi_bentrok(): void
    {
        $this->masuk('mahasiswa01');
        $id = $this->ajukan()->json('data.id');
        $this->masuk('stafakademik');
        $this->getJson("/api/v1/rooms/{$this->umum->id}/day?date={$this->tgl}")->assertOk()->assertJsonCount(0, 'data.entries');
        $this->putuskan($id, 'setuju')->assertOk();

        $this->getJson("/api/v1/rooms/{$this->umum->id}/day?date={$this->tgl}")->assertOk()
            ->assertJsonCount(1, 'data.entries')->assertJsonPath('data.entries.0.kind', 'kegiatan')
            ->assertJsonPath('data.entries.0.courseName', 'Rapat HMTI')->assertJsonPath('data.entries.0.startTime', '13:00');
        $this->assertStringContainsString('kegiatan "Rapat HMTI"', (string) ScheduleConflict::roomBusy($this->umum->id, $this->tgl, 14 * 60, 15 * 60));
        $this->assertSame(RoomRequest::DISETUJUI, RoomRequest::findOrFail($id)->status);
    }

    private function tglFormat(): string
    {
        return implode('/', array_reverse(explode('-', $this->tgl)));
    }
}
