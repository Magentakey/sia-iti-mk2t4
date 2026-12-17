<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\User;
use App\Support\KrsRules;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Jendela waktu periode mengikuti jam kampus (WIB) walau disimpan dalam UTC. */
#[Group('stride')]
class PeriodTimezoneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_jendela_krs_demo_tutup_tepat_pukul_23_59_wib(): void
    {
        $this->seed(MasterDataSeeder::class);
        $period = AcademicPeriod::where('status', 'aktif')->firstOrFail();

        $this->travelTo('2027-01-03 23:58:00 +07:00');
        $this->assertTrue(KrsRules::isOpen($period));

        $this->travelTo('2027-01-04 00:00:00 +07:00');
        $this->assertFalse(KrsRules::isOpen($period));
        $this->assertTrue(KrsRules::isChangeOpen($period));

        $this->assertSame('2027-01-04', $period->class_start_at->toDateString());
    }

    public function test_offset_klien_disimpan_sebagai_utc_dan_tanggal_kuliah_tidak_bergeser(): void
    {
        Sanctum::actingAs(User::where('username', 'stafakademik')->firstOrFail());

        $this->postJson('/api/v1/academic-periods', [
            'academicYear' => '2030/2031', 'semester' => 'ganjil',
            'krsOpenAt' => '2030-09-01T08:00:00+07:00', 'krsCloseAt' => '2030-09-10T23:59:00+07:00',
            'classStartAt' => '2030-09-16', 'classEndAt' => '2030-12-20T00:00:00+07:00',
        ])->assertCreated()
            ->assertJsonPath('data.krsOpenAt', '2030-09-01T01:00:00+00:00')
            ->assertJsonPath('data.krsCloseAt', '2030-09-10T16:59:00+00:00')
            ->assertJsonPath('data.classStartAt', '2030-09-16T00:00:00+00:00')
            ->assertJsonPath('data.classEndAt', '2030-12-20T00:00:00+00:00');
    }
}
