<?php

namespace Tests\Feature;

use App\Mail\NotificationMail;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Preferensi notifikasi per jenis (v1.55.0): hanya jenis tidak kritis yang bisa diatur, dan hanya milik sendiri (E-02). */
#[Group('stride')]
class NotificationPreferenceTest extends TestCase
{
    use RefreshDatabase;

    private User $a;

    private User $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->a = User::where('username', 'mahasiswa01')->firstOrFail();
        $this->b = User::where('username', 'dosen01')->firstOrFail();
        $this->a->forceFill(['email' => 'a@example.test'])->save();
        $this->b->forceFill(['email' => 'b@example.test'])->save();
        $this->masuk($this->a);
    }

    private function masuk(User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($user);
    }

    private function atur(array $prefs)
    {
        return $this->putJson('/api/v1/notifications/preferences', ['preferences' => $prefs]);
    }

    public function test_daftar_bawaan_semua_aktif_dan_bisa_disimpan(): void
    {
        $rows = $this->getJson('/api/v1/notifications/preferences')->assertOk()->json('data');
        $this->assertSame(['komentar', 'pengumuman', 'kalender'], array_column($rows, 'kind'));
        $this->assertSame(['semua', 'semua', 'semua'], array_column($rows, 'mode'));

        $res = $this->atur(['komentar' => 'mati', 'kalender' => 'lonceng'])->assertOk();
        $this->assertSame(['mati', 'semua', 'lonceng'], array_column($res->json('data'), 'mode'));

        $this->atur(['komentar' => 'semua'])->assertOk();
        $this->assertSame('semua', $this->getJson('/api/v1/notifications/preferences')->json('data.0.mode'));
    }

    public function test_jenis_penting_dan_nilai_tidak_dikenal_ditolak(): void
    {
        $this->atur(['krs' => 'mati'])->assertStatus(422)->assertJsonPath('error.type', 'invalid_kind');
        $this->atur(['tagihan' => 'lonceng'])->assertStatus(422);
        $this->atur(['komentar' => 'diam'])->assertStatus(422);
        $this->atur([])->assertStatus(422);
    }

    public function test_mati_tidak_membuat_notifikasi_dan_lonceng_tanpa_email(): void
    {
        Mail::fake();
        $this->atur(['komentar' => 'mati', 'pengumuman' => 'lonceng'])->assertOk();

        $this->assertSame(0, Notifier::send($this->a, 'komentar', 'Komentar baru', 'isi'));
        $this->assertSame(1, Notifier::send($this->a, 'pengumuman', 'Pengumuman baru', 'isi'));
        $this->assertSame(1, Notifier::send($this->a, 'krs', 'KRS disetujui', 'isi'));

        $this->assertSame(0, UserNotification::where('user_id', $this->a->id)->where('kind', 'komentar')->count());
        $this->assertSame(1, UserNotification::where('user_id', $this->a->id)->where('kind', 'pengumuman')->count());
        Mail::assertSent(NotificationMail::class, 1);   // hanya KRS; pengumuman tanpa email
    }

    public function test_preferensi_satu_akun_tidak_memengaruhi_akun_lain(): void
    {
        $this->atur(['komentar' => 'mati'])->assertOk();

        $this->assertSame(1, Notifier::send([$this->a, $this->b], 'komentar', 'Komentar baru', 'isi'));
        $this->assertSame(1, UserNotification::where('user_id', $this->b->id)->where('kind', 'komentar')->count());

        $this->masuk($this->b);
        $this->assertSame('semua', $this->getJson('/api/v1/notifications/preferences')->json('data.0.mode'));
    }
}
