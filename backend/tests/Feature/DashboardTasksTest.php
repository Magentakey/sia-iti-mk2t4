<?php

namespace Tests\Feature;

use App\Models\FinalProject;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Kotak "Perlu tindakan" di beranda memuat antrean yang benar, sesuai role dan cakupan. */
#[Group('stride')]
class DashboardTasksTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->seed(MasterDataSeeder::class);
        $this->seed(DemoSeeder::class);
    }

    private function masuk(string $username): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', $username)->firstOrFail());
    }

    /** @return array<string, int> label => jumlah */
    private function tugas(string $username): array
    {
        $this->masuk($username);

        return collect($this->getJson('/api/v1/dashboard')->assertOk()->json('data.tasks'))->pluck('count', 'label')->all();
    }

    public function test_yudisium_masuk_beranda_staf_akademik_dan_hilang_setelah_diputuskan(): void
    {
        $label = 'Pengajuan yudisium menunggu keputusan';
        $awal = $this->tugas('stafakademik')[$label];

        $this->masuk('mahasiswa09');
        $this->postJson('/api/v1/graduation')->assertSuccessful();
        $this->assertSame($awal + 1, $this->tugas('stafakademik')[$label]);

        $ids = collect($this->getJson('/api/v1/graduation?status=diajukan&perPage=100')->assertOk()->json('data'))->pluck('id');
        foreach ($ids as $id) {
            $this->postJson("/api/v1/graduation/{$id}/decision", ['decision' => 'tolak', 'note' => 'Uji antrean'])->assertOk();
        }
        $this->assertArrayNotHasKey($label, $this->tugas('stafakademik'));
    }

    public function test_antrean_krs_dosen_pa_dan_staf_prodi_sama_dengan_daftar_persetujuan(): void
    {
        foreach (['dosen01' => 'KRS menunggu validasi Anda', 'stafprodi' => 'KRS menunggu validasi Staf Prodi'] as $username => $label) {
            $count = $this->tugas($username)[$label] ?? 0;
            $this->assertGreaterThan(0, $count, $username);
            $this->getJson('/api/v1/krs?needsAction=1&perPage=100')->assertOk()->assertJsonCount($count, 'data');
        }
    }

    public function test_antrean_prodi_tidak_bocor_ke_prodi_lain(): void
    {
        $label = 'Proposal tugas akhir menunggu keputusan';

        $this->assertGreaterThan(0, $this->tugas('stafprodi')[$label] ?? 0);
        $this->assertArrayNotHasKey($label, $this->tugas('stafprodi.si'));
    }

    public function test_sidang_menunggu_hasil_hanya_setelah_jam_kampus_lewat(): void
    {
        $label = 'Sidang menunggu hasil';
        $p = FinalProject::firstOrFail();
        FinalProject::query()->update(['status' => 'ditolak']);
        $campus = now(config('academic.timezone'));

        $p->forceFill(['status' => 'sidang_terjadwal', 'defense_at' => $campus->copy()->addHour()->format('Y-m-d H:i:s')])->save();
        $this->assertArrayNotHasKey($label, $this->tugas('stafprodi'));

        $p->forceFill(['defense_at' => $campus->copy()->subHour()->format('Y-m-d H:i:s')])->save();
        $this->assertSame(1, $this->tugas('stafprodi')[$label]);
    }

    public function test_mahasiswa_tidak_melihat_antrean_staf(): void
    {
        $this->assertSame([], $this->tugas('mahasiswa01'));
    }
}
