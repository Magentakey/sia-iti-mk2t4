<?php

namespace Tests\Feature;

use App\Models\ClassOffering;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GradeFixtures;
use Tests\TestCase;

/** Notifikasi saat kunci nilai dibuka (v1.77.0). */
class GradeUnlockNotifyTest extends TestCase
{
    use GradeFixtures;
    use RefreshDatabase;

    private ClassOffering $kelas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanNilai();
        [$this->kelas, $komp] = $this->kelasKomponen([['UTS', 40], ['UAS', 60]]);
        $this->isiNilai($this->m1, $komp, ['UTS' => 40, 'UAS' => 80]);
        $this->isiNilai($this->m2, $komp, ['UTS' => 90, 'UAS' => 90]);
        $this->masuk($this->dosen);
        $this->kunciKelas($this->kelas)->assertOk();
    }

    private function buka(string $alasan = 'Salah input komponen UAS')
    {
        $this->masuk('stafakademik');

        return $this->postJson("/api/v1/class-offerings/{$this->kelas->id}/grades/unlock", ['reason' => $alasan]);
    }

    private function jumlah($user): int
    {
        return UserNotification::where('user_id', $user->id)->where('title', 'like', '%ditinjau ulang')->count();
    }

    public function test_buka_kunci_memberi_tahu_setiap_mahasiswa_yang_nilainya_dihapus(): void
    {
        $this->buka()->assertOk();

        $this->assertSame(1, $this->jumlah($this->m1));
        $this->assertSame(1, $this->jumlah($this->m2));
        $n = UserNotification::where('user_id', $this->m1->id)->where('title', 'like', '%ditinjau ulang')->sole();
        $this->assertSame('nilai', $n->kind);
    }

    public function test_buka_kunci_ditolak_tidak_mengirim_notifikasi(): void
    {
        $this->buka('x')->assertStatus(422);

        $this->assertSame(0, $this->jumlah($this->m1));
        $this->assertSame(0, $this->jumlah($this->m2));
    }
}
