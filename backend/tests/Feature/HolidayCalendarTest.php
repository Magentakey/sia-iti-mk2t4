<?php

namespace Tests\Feature;

use App\Models\AcademicEvent;
use App\Models\User;
use App\Support\HolidaySync;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Libur resmi otomatis per tahun dan jenis cuti_akademik (E-01, R-02). */
#[Group('stride')]
class HolidayCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function masuk(string $username): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', $username)->firstOrFail());
    }

    public function test_sinkron_mengisi_libur_resmi_dan_aman_diulang(): void
    {
        $done = HolidaySync::run();
        $this->assertSame([2026, 2027], array_keys($done));
        $this->assertSame(25, $done[2026]);   // 17 libur nasional + 8 cuti bersama
        $this->assertSame(26, $done[2027]);   // 18 + 8
        $this->assertSame(51, AcademicEvent::where('source', 'resmi')->count());
        $this->assertTrue(AcademicEvent::where('start_date', '2027-03-10')->where('kind', 'libur')->exists());
        $this->assertTrue(AcademicEvent::where('start_date', '2027-03-09')->where('kind', 'cuti_bersama')->exists());

        $this->assertSame([], HolidaySync::run());           // sekali per tahun
        $this->assertSame(51, AcademicEvent::count());
    }

    public function test_libur_resmi_yang_dihapus_staf_tidak_muncul_lagi_kecuali_dipaksa(): void
    {
        HolidaySync::run(2027);
        $this->masuk('stafakademik');
        $id = AcademicEvent::where('start_date', '2027-08-15')->value('id');

        $this->deleteJson("/api/v1/academic-events/{$id}")->assertOk();
        HolidaySync::run(2027);
        $this->assertFalse(AcademicEvent::where('start_date', '2027-08-15')->exists());

        $this->assertSame([2027 => 1], HolidaySync::run(2027, true));   // hanya yang hilang diisi ulang
        $this->assertSame(26, AcademicEvent::where('source', 'resmi')->count());
    }

    public function test_staf_bisa_menambah_manual_dan_mengubah_libur_resmi(): void
    {
        HolidaySync::run(2026);
        $this->masuk('stafakademik');
        $this->postJson('/api/v1/academic-events', ['title' => 'Libur kampus', 'kind' => 'libur', 'startDate' => '2026-12-28', 'endDate' => '2026-12-29'])
            ->assertStatus(201)->assertJsonPath('data.source', 'manual');

        $id = AcademicEvent::where('start_date', '2026-12-25')->value('id');
        $this->putJson("/api/v1/academic-events/{$id}", ['title' => 'Natal (sesuai kampus)', 'kind' => 'libur', 'startDate' => '2026-12-25', 'endDate' => '2026-12-26'])->assertOk();

        $this->masuk('dosen01');
        $this->deleteJson("/api/v1/academic-events/{$id}")->assertStatus(403);
        $this->getJson('/api/v1/academic-events?from=2026-12-20&to=2026-12-31')->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_cuti_akademik_diterima_dan_tidak_meniadakan_kuliah(): void
    {
        $this->masuk('stafakademik');
        $this->postJson('/api/v1/academic-events', ['title' => 'Cuti akademik', 'kind' => 'cuti_akademik', 'startDate' => '2027-02-01', 'endDate' => '2027-02-05'])
            ->assertStatus(201)->assertJsonPath('data.kind', 'cuti_akademik');
        $this->assertNotContains('cuti_akademik', AcademicEvent::NO_CLASS);
        $this->postJson('/api/v1/academic-events', ['title' => 'Jenis palsu', 'kind' => 'cuti', 'startDate' => '2027-02-01', 'endDate' => '2027-02-05'])->assertStatus(422);
    }

    public function test_database_menolak_jenis_dan_asal_tidak_dikenal(): void
    {
        $this->expectException(QueryException::class);
        DB::table('academic_events')->insert(['id' => (string) Str::ulid(), 'title' => 'x', 'kind' => 'lainnya', 'source' => 'bot', 'start_date' => '2027-01-01', 'end_date' => '2027-01-01', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_perintah_artisan_sinkron(): void
    {
        $this->artisan('calendar:sync-holidays 2027')->expectsOutputToContain('26 entri baru')->assertExitCode(0);
        $this->artisan('calendar:sync-holidays 2027')->expectsOutputToContain('Tidak ada tahun baru')->assertExitCode(0);
    }
}
