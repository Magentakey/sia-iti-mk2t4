<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ActivityEvidence;
use App\Models\AuditLog;
use App\Models\SkkmKind;
use App\Models\StudentActivity;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Pengajuan SKKM: katalog poin, dosen terkait, validasi Staf PKA, batas total, duplikat (v1.75.0). */
#[Group('stride')]
class SkkmActivityTest extends TestCase
{
    use RefreshDatabase;

    private User $mhs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        foreach (['dosen02', 'dosen03'] as $u) {
            User::create(['study_program_id' => $this->mhs->study_program_id, 'name' => $u, 'email' => "$u@contoh.ac.id", 'password' => 'password', 'role' => Role::Dosen, 'status' => 'aktif', 'username' => $u]);
        }
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function bukti(string $activityId): void
    {
        ActivityEvidence::create(['activity_id' => $activityId, 'file_path' => "evidence/activity/x/$activityId.pdf", 'file_name' => 'bukti.pdf', 'file_mime' => 'application/pdf', 'file_size' => 10]);
    }

    private function dosen(string $username = 'dosen01'): string
    {
        return User::where('username', $username)->value('id');
    }

    private function kegiatan(array $o = []): array
    {
        return $o + ['category' => 'organisasi', 'title' => 'Pengurus Himpunan', 'level' => 'kampus', 'role_name' => 'Sekretaris', 'activity_date' => '2026-01-10'];
    }

    private function lomba(array $o = []): array
    {
        return $this->kegiatan($o + ['category' => 'lomba_juara', 'title' => 'Juara 2 Hackathon', 'level' => 'regional', 'lecturer_id' => $this->dosen()]);
    }

    public function test_poin_dari_katalog_dibulatkan_dan_dosen_wajib_dikonfirmasi_dulu(): void
    {
        $this->masuk($this->mhs);
        $id = $this->postJson('/api/v1/activities', $this->lomba())->assertCreated()
            ->assertJsonPath('data.lecturerStatus', 'menunggu')->assertJsonPath('data.lecturerRequired', true)->json('data.id');
        $this->bukti($id);
        $this->assertSame(1, UserNotification::where('user_id', $this->dosen())->where('title', 'Konfirmasi kegiatan mahasiswa')->count());

        $this->masuk('stafpka');
        $this->postJson("/api/v1/activities/$id/decision", ['decision' => 'setuju'])->assertStatus(409)->assertJsonPath('error.type', 'lecturer_pending');

        $this->masuk('dosen02');
        $this->postJson("/api/v1/activities/$id/confirm", ['decision' => 'setuju'])->assertNotFound();   // bukan dosen yang ditunjuk
        $this->masuk('dosen01');
        $this->postJson("/api/v1/activities/$id/confirm", ['decision' => 'setuju'])->assertOk()->assertJsonPath('data.lecturerStatus', 'dikonfirmasi')->assertJsonPath('data.points', 0);
        $this->postJson("/api/v1/activities/$id/confirm", ['decision' => 'setuju'])->assertStatus(409);
        $this->assertSame(1, AuditLog::where('action', 'activity.confirm')->count());

        $this->masuk('stafpka');
        $this->postJson("/api/v1/activities/$id/decision", ['decision' => 'setuju'])->assertOk()->assertJsonPath('data.points', 23);   // 15 x 1,5 = 22,5 dibulatkan
    }

    public function test_dosen_terkait_wajib_untuk_jenis_tertentu_dan_harus_dosen(): void
    {
        $this->masuk($this->mhs);
        $this->postJson('/api/v1/activities', $this->lomba(['lecturer_id' => null]))->assertStatus(422)->assertJsonPath('error.details.lecturer_id.0', 'Jenis kegiatan ini wajib memilih dosen terkait.');
        $this->postJson('/api/v1/activities', $this->lomba(['lecturer_id' => User::where('username', 'admin')->value('id')]))->assertStatus(422);
        $this->postJson('/api/v1/activities', $this->kegiatan())->assertCreated()->assertJsonPath('data.lecturerStatus', null);   // organisasi: dosen tidak wajib
        $this->getJson('/api/v1/activities/lecturers')->assertOk()->assertJsonFragment(['id' => $this->dosen()]);
        $this->masuk('dosen01');
        $this->getJson('/api/v1/activities/lecturers')->assertStatus(403);
    }

    public function test_dosen_menolak_dengan_catatan_dan_pengajuan_ulang_menunggu_lagi(): void
    {
        $this->masuk($this->mhs);
        $id = $this->postJson('/api/v1/activities', $this->lomba())->assertCreated()->json('data.id');
        $this->bukti($id);

        $this->masuk('dosen01');
        $this->getJson('/api/v1/activities/assigned')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.studentName', $this->mhs->name);
        $this->postJson("/api/v1/activities/$id/confirm", ['decision' => 'tolak'])->assertStatus(422);
        $this->postJson("/api/v1/activities/$id/confirm", ['decision' => 'tolak', 'note' => 'Saya tidak mendampingi lomba ini'])->assertOk()->assertJsonPath('data.lecturerStatus', 'ditolak');

        $this->masuk('stafpka');
        $this->postJson("/api/v1/activities/$id/decision", ['decision' => 'setuju'])->assertStatus(409);

        $this->masuk($this->mhs);
        $this->putJson("/api/v1/activities/$id", $this->lomba(['lecturer_id' => $this->dosen('dosen03')]))->assertOk()->assertJsonPath('data.lecturerStatus', 'menunggu')->assertJsonPath('data.lecturerNote', null);
        $this->assertNull(StudentActivity::whereKey($id)->value('lecturer_note'));
        $this->masuk('dosen01');
        $this->getJson('/api/v1/activities/assigned')->assertOk()->assertJsonCount(0, 'data');   // sudah ditunjuk dosen lain
        $this->masuk('dosen03');
        $this->getJson('/api/v1/activities/assigned')->assertOk()->assertJsonPath('data.0.lecturerStatus', 'menunggu');
        $this->masuk('stafakademik');
        $this->getJson('/api/v1/activities/assigned')->assertStatus(403);
    }

    public function test_batas_total_jenis_membatasi_poin_dan_poin_tersimpan_tetap(): void
    {
        SkkmKind::where('key', 'seminar')->update(['max_points' => 5]);
        $this->masuk($this->mhs);
        $ids = [];
        foreach (['Seminar Kecerdasan Buatan' => '2026-01-10', 'Workshop Keamanan Siber' => '2026-01-11', 'Pelatihan Basis Data' => '2026-01-12'] as $judul => $tgl) {
            $ids[] = $this->postJson('/api/v1/activities', $this->kegiatan(['category' => 'seminar', 'title' => $judul, 'activity_date' => $tgl, 'role_name' => 'Peserta']))->assertCreated()->json('data.id');
            $this->bukti($ids[array_key_last($ids)]);
        }
        $this->masuk('stafpka');
        foreach ([3, 2, 0] as $i => $poin) {
            $this->postJson("/api/v1/activities/{$ids[$i]}/decision", ['decision' => 'setuju'])->assertOk()->assertJsonPath('data.points', $poin);
        }

        SkkmKind::where('key', 'seminar')->update(['base_points' => 50, 'max_points' => null]);   // perubahan katalog tidak menghitung ulang
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/activities/mine')->assertOk()->assertJsonPath('data.totalPoints', 5);
    }

    public function test_pengajuan_serupa_dan_tanggal_sebelum_angkatan_ditolak(): void
    {
        $this->mhs->forceFill(['entry_year' => 2024])->save();
        $this->masuk($this->mhs);
        $id = $this->postJson('/api/v1/activities', $this->kegiatan())->assertCreated()->json('data.id');
        $this->postJson('/api/v1/activities', $this->kegiatan(['title' => 'pengurus  himpunan!']))->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['title']]]);
        $this->postJson('/api/v1/activities', $this->kegiatan(['activity_date' => '2026-01-11']))->assertCreated();   // tanggal berbeda boleh
        $this->putJson("/api/v1/activities/$id", $this->kegiatan(['description' => 'Revisi']))->assertOk();   // tidak bentrok dengan dirinya sendiri

        $this->postJson('/api/v1/activities', $this->kegiatan(['title' => 'Kepanitiaan Lama', 'activity_date' => '2023-12-31']))->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['activity_date']]]);
        $this->postJson('/api/v1/activities', $this->kegiatan(['title' => 'Kepanitiaan Awal', 'activity_date' => '2024-01-01']))->assertCreated();

        $this->masuk('stafpka');
        $this->postJson("/api/v1/activities/$id/decision", ['decision' => 'tolak', 'note' => 'Bukti kurang'])->assertOk();
        $this->masuk($this->mhs);
        $this->postJson('/api/v1/activities', $this->kegiatan())->assertCreated();   // yang ditolak tidak dihitung duplikat
    }

    public function test_staf_pka_mengatur_katalog_dengan_alasan_dan_jenis_nonaktif_tak_bisa_dipilih(): void
    {
        $this->masuk('stafpka');
        $kind = SkkmKind::where('key', 'seminar')->firstOrFail();
        $body = ['label' => 'Seminar dan workshop', 'basePoints' => 4, 'lecturerRequired' => false, 'maxPoints' => 20, 'required' => false, 'active' => true];

        $this->patchJson("/api/v1/skkm/kinds/{$kind->id}", $body)->assertStatus(422);   // alasan wajib
        $this->patchJson("/api/v1/skkm/kinds/{$kind->id}", $body + ['reason' => 'Naik'])->assertOk()->assertJsonPath('data.basePoints', 4)->assertJsonPath('data.maxPoints', 20);
        $this->assertSame(4, $kind->refresh()->base_points);
        $log = AuditLog::where('action', 'skkm.kind_update')->firstOrFail();
        $this->assertSame(3, $log->old_values['base_points']);
        $this->assertSame('Naik', $log->reason);

        $baru = ['key' => 'kompetisi_tim', 'label' => 'Kompetisi tim', 'basePoints' => 12, 'lecturerRequired' => true, 'maxPoints' => null, 'required' => true, 'active' => true, 'reason' => 'Jenis baru'];
        $this->postJson('/api/v1/skkm/kinds', $baru)->assertCreated()->assertJsonPath('data.key', 'kompetisi_tim');
        $this->postJson('/api/v1/skkm/kinds', $baru)->assertStatus(422);   // key ganda
        $this->postJson('/api/v1/skkm/kinds', ['key' => 'Salah Format'] + $baru)->assertStatus(422);
        $this->assertSame(1, AuditLog::where('action', 'skkm.kind_create')->count());

        $this->patchJson("/api/v1/skkm/kinds/{$kind->id}", ['active' => false, 'reason' => 'Tidak dipakai'] + $body)->assertOk();
        $this->masuk($this->mhs);
        $res = $this->getJson('/api/v1/activities/mine')->assertOk();
        $this->assertArrayNotHasKey('seminar', $res->json('data.categories'));
        $this->assertContains('kompetisi_tim', array_column($res->json('data.requiredCategories'), 'category'));
        $this->postJson('/api/v1/activities', $this->kegiatan(['category' => 'seminar']))->assertStatus(422);
    }

    public function test_katalog_hanya_dibaca_role_lain_dan_ditutup_untuk_mahasiswa_dosen(): void
    {
        $kind = SkkmKind::where('key', 'seminar')->firstOrFail();
        $body = ['label' => 'Seminar', 'basePoints' => 1, 'lecturerRequired' => false, 'maxPoints' => null, 'required' => false, 'active' => true, 'reason' => 'Coba'];
        foreach (['stafakademik', 'stafprodi', 'admin'] as $u) {
            $this->masuk($u);
            $this->getJson('/api/v1/skkm/kinds')->assertOk()->assertJsonPath('data.levelMultipliers.regional', 1.5);
            $this->patchJson("/api/v1/skkm/kinds/{$kind->id}", $body)->assertStatus(403);
        }
        foreach (['mahasiswa01', 'dosen01', 'pimpinan', 'stafkeuangan'] as $u) {
            $this->masuk($u);
            $this->getJson('/api/v1/skkm/kinds')->assertStatus(403);
            $this->postJson('/api/v1/skkm/kinds', ['key' => 'coba'] + $body)->assertStatus(403);
        }
        $this->assertSame(3, $kind->refresh()->base_points);
    }

    public function test_bukti_dibaca_dosen_terkait_dan_staf_pka_saja(): void
    {
        $this->masuk($this->mhs);
        $id = $this->postJson('/api/v1/activities', $this->lomba())->assertCreated()->json('data.id');
        $path = "evidence/activity/{$this->mhs->id}/bukti.pdf";
        Storage::disk('local')->put($path, '%PDF-1.4 contoh');
        $eid = ActivityEvidence::create(['activity_id' => $id, 'file_path' => $path, 'file_name' => 'bukti.pdf', 'file_mime' => 'application/pdf', 'file_size' => 15])->id;

        foreach (['dosen01', 'stafpka', 'stafakademik', 'mahasiswa01'] as $u) {
            $this->masuk($u);
            $this->get("/api/v1/activities/$id/evidences/$eid/file")->assertOk();
        }
        $this->masuk('dosen02');
        $this->get("/api/v1/activities/$id/evidences/$eid/file")->assertNotFound();
        $this->masuk('stafkeuangan');
        $this->get("/api/v1/activities/$id/evidences/$eid/file")->assertStatus(403);
    }
}
