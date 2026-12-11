<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\AdvisorAssignment;
use App\Models\AdvisoryMessage;
use App\Models\AuditLog;
use App\Models\Krs;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\Audit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Konsultasi Dosen PA dan riwayat perubahan KRS (E-02, I-01, R-02). */
#[Group('stride')]
class AdvisoryAndHistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $dosen;

    private User $mhs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function pa(?User $m = null, ?User $d = null): void
    {
        AdvisorAssignment::create(['student_id' => ($m ?? $this->mhs)->id, 'lecturer_id' => ($d ?? $this->dosen)->id]);
    }

    private function akun(string $role, string $username): User
    {
        return User::factory()->create(['role' => $role, 'username' => $username, 'study_program_id' => $this->dosen->study_program_id]);
    }

    public function test_konsultasi_butuh_login_dan_peran_yang_tepat(): void
    {
        $this->getJson('/api/v1/advisory/mine')->assertStatus(401);
        $this->getJson('/api/v1/advisory/students')->assertStatus(401);
        foreach (['dosen01', 'stafprodi', 'admin', 'dekan'] as $u) {
            $this->masuk($u);
            $this->getJson('/api/v1/advisory/mine')->assertStatus(403);
            $this->postJson('/api/v1/advisory/mine/messages', ['body' => 'x'])->assertStatus(403);
        }
        foreach (['mahasiswa01', 'stafprodi', 'admin', 'stafakademik'] as $u) {
            $this->masuk($u);
            $this->getJson('/api/v1/advisory/students')->assertStatus(403);
        }
    }

    public function test_tanpa_dosen_pa_tidak_bisa_mengirim(): void
    {
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/advisory/mine')->assertOk()->assertJsonPath('data.advisor', null)->assertJsonPath('data.messages', []);
        $this->postJson('/api/v1/advisory/mine/messages', ['body' => 'Halo'])->assertStatus(409);
        $this->assertSame(0, AdvisoryMessage::count());
    }

    public function test_percakapan_dua_arah_dengan_notifikasi_dan_status_baca(): void
    {
        $this->pa();
        $this->masuk($this->mhs);
        $this->postJson('/api/v1/advisory/mine/messages', ['body' => ''])->assertStatus(422);
        $this->postJson('/api/v1/advisory/mine/messages', ['body' => str_repeat('a', 1501)])->assertStatus(422);
        $this->postJson('/api/v1/advisory/mine/messages', ['body' => '<b>Bu, boleh ambil 22 SKS?</b>', 'author_id' => $this->dosen->id])->assertCreated()->assertJsonPath('data.mine', true);
        $this->assertSame(1, UserNotification::where('user_id', $this->dosen->id)->where('kind', 'konsultasi')->count());

        $this->masuk($this->dosen);
        $list = $this->getJson('/api/v1/advisory/students')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.unread', 1)->json('data.0');
        $this->assertSame($this->mhs->id, $list['studentId']);
        $this->getJson('/api/v1/advisory/students/'.$this->mhs->id)->assertOk()->assertJsonPath('data.messages.0.body', '<b>Bu, boleh ambil 22 SKS?</b>')->assertJsonPath('data.messages.0.mine', false);
        $this->getJson('/api/v1/advisory/students')->assertJsonPath('data.0.unread', 0);
        $this->postJson('/api/v1/advisory/students/'.$this->mhs->id.'/messages', ['body' => 'Boleh, IPK Anda cukup.'])->assertCreated();
        $this->assertSame(1, UserNotification::where('user_id', $this->mhs->id)->where('kind', 'konsultasi')->count());

        $this->masuk($this->mhs);
        $res = $this->getJson('/api/v1/advisory/mine')->assertOk()->assertJsonPath('data.advisor.name', $this->dosen->name)->assertJsonCount(2, 'data.messages');
        $this->assertSame([true, false], array_column($res->json('data.messages'), 'mine'));
        $this->assertSame(2, AuditLog::where('action', 'advisory.message')->count());
        $this->assertSame($this->mhs->id, AdvisoryMessage::first()->author_id);   // author_id kiriman klien diabaikan
    }

    public function test_i01_dosen_hanya_membaca_dan_menulis_thread_bimbingannya(): void
    {
        $this->pa();
        $lain = $this->akun('dosen', 'dosen-lain');
        $mhs2 = $this->akun('mahasiswa', 'mhs-dua');
        $this->pa($mhs2, $lain);
        AdvisoryMessage::create(['student_id' => $mhs2->id, 'author_id' => $mhs2->id, 'body' => 'Rahasia mhs dua']);

        $this->masuk($this->dosen);
        $this->getJson('/api/v1/advisory/students')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/advisory/students/'.$mhs2->id)->assertStatus(404);
        $this->postJson('/api/v1/advisory/students/'.$mhs2->id.'/messages', ['body' => 'Menyusup'])->assertStatus(404);
        $this->getJson('/api/v1/advisory/students/'.$lain->id)->assertStatus(404);   // bukan mahasiswa
        $this->assertSame(1, AdvisoryMessage::count());
        $this->assertNull(AdvisoryMessage::first()->read_at);
    }

    public function test_dosen_pa_baru_melanjutkan_thread_dan_yang_lama_kehilangan_akses(): void
    {
        $this->pa();
        AdvisoryMessage::create(['student_id' => $this->mhs->id, 'author_id' => $this->mhs->id, 'body' => 'Pesan lama']);
        AdvisorAssignment::where('student_id', $this->mhs->id)->update(['ended_at' => now()]);
        $baru = $this->akun('dosen', 'dosen-baru');
        $this->pa($this->mhs, $baru);

        $this->masuk($this->dosen);
        $this->getJson('/api/v1/advisory/students/'.$this->mhs->id)->assertStatus(404);
        $this->masuk($baru);
        $this->getJson('/api/v1/advisory/students/'.$this->mhs->id)->assertOk()->assertJsonCount(1, 'data.messages');
    }

    // ---- Riwayat KRS ----

    private function krsDenganRiwayat(User $m): Krs
    {
        $p = AcademicPeriod::create(['academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif']);
        $krs = Krs::create(['student_id' => $m->id, 'period_id' => $p->id, 'status' => 'disetujui']);
        Audit::record('krs.save', actor: $m, objectType: 'krs', objectId: $krs->id, old: ['status' => 'draf', 'classIds' => []], new: ['status' => 'draf', 'classIds' => ['a', 'b']]);
        Audit::record('krs.submit', actor: $m, objectType: 'krs', objectId: $krs->id, old: ['status' => 'draf'], new: ['status' => 'diajukan', 'classIds' => ['a', 'b'], 'totalCredits' => 6]);
        Audit::record('krs.pa_decision', actor: $this->dosen, objectType: 'krs', objectId: $krs->id, old: ['status' => 'diajukan'], new: ['status' => 'disetujui_pa'], reason: 'Silakan lanjut');
        Audit::record('grade.lock', actor: $this->dosen, objectType: 'krs', objectId: $krs->id);   // aksi lain tidak ikut

        return $krs;
    }

    public function test_riwayat_krs_saya_hanya_field_aman_dan_berurutan(): void
    {
        $this->krsDenganRiwayat($this->mhs);
        $this->masuk($this->mhs);
        $res = $this->getJson('/api/v1/krs/mine/history')->assertOk()->assertJsonCount(3, 'data');
        $this->assertSame(['krs.save', 'krs.submit', 'krs.pa_decision'], array_column($res->json('data'), 'action'));
        $this->assertSame('Keputusan Dosen PA', $res->json('data.2.label'));
        $this->assertSame($this->dosen->name, $res->json('data.2.actorName'));
        $this->assertSame('disetujui_pa', $res->json('data.2.toStatus'));
        $this->assertSame(2, $res->json('data.1.classCount'));
        $this->assertArrayNotHasKey('ip_address', $res->json('data.0'));
        $this->assertArrayNotHasKey('newValues', $res->json('data.0'));
    }

    public function test_riwayat_krs_tanpa_krs_kosong_dan_butuh_peran(): void
    {
        $this->getJson('/api/v1/krs/mine/history')->assertStatus(401);
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/krs/mine/history')->assertOk()->assertJsonPath('data', []);
        $this->masuk('dosen01');
        $this->getJson('/api/v1/krs/mine/history')->assertStatus(403);
    }

    public function test_i01_riwayat_krs_untuk_peninjau_sesuai_cakupan(): void
    {
        $krs = $this->krsDenganRiwayat($this->mhs);
        $this->masuk($this->mhs);
        $this->getJson("/api/v1/krs/{$krs->id}/history")->assertStatus(403);   // mahasiswa lewat riwayat sendiri

        $this->masuk($this->dosen);   // bukan Dosen PA mahasiswa ini
        $this->getJson("/api/v1/krs/{$krs->id}/history")->assertStatus(404);
        $this->pa();
        $this->getJson("/api/v1/krs/{$krs->id}/history")->assertOk()->assertJsonCount(3, 'data');
        $this->masuk('stafakademik');
        $this->getJson("/api/v1/krs/{$krs->id}/history")->assertOk()->assertJsonCount(3, 'data');
        $this->masuk('pimpinan');
        $this->getJson("/api/v1/krs/{$krs->id}/history")->assertStatus(403);
    }
}
