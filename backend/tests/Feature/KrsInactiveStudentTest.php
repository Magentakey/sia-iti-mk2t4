<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\AdvisorAssignment;
use App\Models\AuditLog;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\Krs;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * v1.30.4: KRS menunggu keputusan milik mahasiswa yang tidak aktif (T-01, E-02, R-01). Menonaktifkan akun menarik KRS itu
 * menjadi draf dan melepas kursi; data lama yang terlanjur ada tidak bisa diputuskan dan tidak muncul di antrean.
 */
#[Group('stride')]
class KrsInactiveStudentTest extends TestCase
{
    use RefreshDatabase;

    private StudyProgram $ti;

    private AcademicPeriod $period;

    private User $mhs;

    private User $pa;

    private User $admin;

    private User $stafProdi;

    private User $stafAkademik;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $this->period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        $this->pa = User::where('username', 'dosen01')->firstOrFail();
        $this->admin = User::where('username', 'admin')->firstOrFail();
        $this->stafAkademik = User::where('username', 'stafakademik')->firstOrFail();
        $this->stafProdi = User::factory()->create(['role' => Role::StafProdi, 'username' => 'staf-prodi-ti', 'study_program_id' => $this->ti->id]);
        AdvisorAssignment::where('student_id', $this->mhs->id)->whereNull('ended_at')->update(['ended_at' => now()]);
        AdvisorAssignment::create(['student_id' => $this->mhs->id, 'lecturer_id' => $this->pa->id]);
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function kelas(string $kode, int $sks = 3): ClassOffering
    {
        $mk = Course::create(['code' => $kode, 'name' => 'MK '.$kode, 'credits' => $sks, 'study_program_id' => $this->ti->id]);

        return ClassOffering::create([
            'course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => $this->pa->id,
            'study_program_id' => $this->ti->id, 'name' => 'A', 'quota' => 40,
        ]);
    }

    private function filled(ClassOffering $k): int
    {
        return (int) ClassOffering::whereKey($k->id)->value('filled');
    }

    /** Mahasiswa memilih dan mengajukan; mengembalikan id KRS. */
    private function ajukan(User $m, array $kelas): string
    {
        $this->masuk($m);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => array_map(fn ($k) => $k->id, $kelas)])->assertOk();

        return $this->postJson('/api/v1/krs/mine/submit')->assertOk()->json('data.id');
    }

    private function putuskan(User $by, string $id, string $keputusan = 'setuju')
    {
        $this->masuk($by);

        return $this->postJson("/api/v1/krs/{$id}/decision", ['decision' => $keputusan, 'note' => 'Catatan uji']);
    }

    private function nonaktifkan(User $m, array $extra = [])
    {
        $this->masuk($this->admin);

        return $this->patchJson("/api/v1/users/{$m->id}", ['status' => 'nonaktif'] + $extra);
    }

    /** Meniru data lama: akun nonaktif tanpa lewat UserController, KRS tetap menunggu. */
    private function nonaktifLangsung(User $m): void
    {
        $m->forceFill(['status' => 'nonaktif'])->save();
    }

    public function test_menonaktifkan_mahasiswa_menarik_krs_diajukan_menjadi_draf_dan_melepas_kursi(): void
    {
        $a = $this->kelas('K1');
        $b = $this->kelas('K2');
        $id = $this->ajukan($this->mhs, [$a, $b]);
        $this->assertSame(1, $this->filled($a) + $this->filled($b) - 1);

        $this->nonaktifkan($this->mhs)->assertOk();

        $krs = Krs::findOrFail($id);
        $this->assertSame(Krs::DRAF, $krs->status);
        $this->assertNull($krs->submitted_at);
        $this->assertSame(0, $this->filled($a) + $this->filled($b));
        $this->assertCount(2, $krs->classes, 'pilihan kelas tetap tersimpan di draf');
    }

    public function test_krs_disetujui_pa_juga_ditarik_dan_keputusan_pa_dibersihkan(): void
    {
        $a = $this->kelas('K1');
        $id = $this->ajukan($this->mhs, [$a]);
        $this->putuskan($this->pa, $id)->assertOk();
        $this->assertSame(Krs::DISETUJUI_PA, Krs::findOrFail($id)->status);

        $this->nonaktifkan($this->mhs)->assertOk();

        $krs = Krs::findOrFail($id);
        $this->assertSame(Krs::DRAF, $krs->status);
        $this->assertNull($krs->pa_decided_by);
        $this->assertNull($krs->pa_note);
        $this->assertSame(0, $this->filled($a));
    }

    public function test_krs_yang_sudah_disetujui_tidak_diubah(): void
    {
        $a = $this->kelas('K1');
        $id = $this->ajukan($this->mhs, [$a]);
        $this->putuskan($this->pa, $id)->assertOk();
        $this->putuskan($this->stafProdi, $id)->assertOk();

        $this->nonaktifkan($this->mhs)->assertOk();

        $this->assertSame(Krs::DISETUJUI, Krs::findOrFail($id)->status);
        $this->assertSame(1, $this->filled($a));
        $this->assertSame(0, AuditLog::where('action', 'krs.auto_withdraw')->count());
    }

    public function test_krs_draf_dan_ditolak_tidak_disentuh_dan_tanpa_audit(): void
    {
        $a = $this->kelas('K1');
        $this->masuk($this->mhs);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => [$a->id]])->assertOk();
        $draf = Krs::where('student_id', $this->mhs->id)->firstOrFail();

        $this->nonaktifkan($this->mhs)->assertOk();

        $this->assertSame(Krs::DRAF, $draf->fresh()->status);
        $this->assertSame(0, AuditLog::where('action', 'krs.auto_withdraw')->count());
    }

    public function test_perubahan_lain_pada_mahasiswa_aktif_tidak_menarik_krs(): void
    {
        $a = $this->kelas('K1');
        $id = $this->ajukan($this->mhs, [$a]);

        $this->masuk($this->admin);
        $this->patchJson("/api/v1/users/{$this->mhs->id}", ['name' => 'Nama Baru'])->assertOk();

        $this->assertSame(Krs::DIAJUKAN, Krs::findOrFail($id)->status);
        $this->assertSame(1, $this->filled($a));
    }

    public function test_penarikan_tercatat_di_audit_dengan_pelaku_dan_alasan_dan_tampil_di_riwayat(): void
    {
        $a = $this->kelas('K1');
        $id = $this->ajukan($this->mhs, [$a]);
        $this->nonaktifkan($this->mhs)->assertOk();

        $log = AuditLog::where('action', 'krs.auto_withdraw')->where('object_id', $id)->firstOrFail();
        $this->assertSame($this->admin->id, $log->user_id);
        $this->assertSame('diajukan', $log->old_values['status']);
        $this->assertSame('draf', $log->new_values['status']);
        $this->assertSame('Akun mahasiswa tidak aktif', $log->reason);

        // Draf hanya terlihat pemiliknya (cakupan baca KRS), jadi riwayat dibaca lewat /krs/mine/history.
        $this->masuk($this->mhs);
        $riwayat = $this->getJson('/api/v1/krs/mine/history')->assertOk()->json('data');
        $last = end($riwayat);
        $this->assertSame('krs.auto_withdraw', $last['action']);
        $this->assertSame('Ditarik otomatis (akun tidak aktif)', $last['label']);
    }

    public function test_mengganti_role_mahasiswa_juga_menarik_krs(): void
    {
        $a = $this->kelas('K1');
        $id = $this->ajukan($this->mhs, [$a]);

        $this->masuk($this->admin);
        $this->patchJson("/api/v1/users/{$this->mhs->id}", ['role' => 'staf_akademik'])->assertOk();

        $this->assertSame(Krs::DRAF, Krs::findOrFail($id)->status);
        $this->assertSame(0, $this->filled($a));
    }

    public function test_berhenti_studi_disetujui_dekan_menarik_krs_yang_menunggu(): void
    {
        $a = $this->kelas('K1');
        $id = $this->ajukan($this->mhs, [$a]);
        $this->putuskan($this->pa, $id)->assertOk();

        $this->masuk($this->mhs);
        $sid = $this->postJson('/api/v1/status-requests/mine', ['type' => 'berhenti_studi', 'reason' => 'Alasan keluarga yang mendesak.'])
            ->assertCreated()->json('data.id');
        $this->masuk($this->pa);
        $this->postJson("/api/v1/status-requests/$sid/pa-decision", ['decision' => 'setuju'])->assertOk();
        $this->masuk('dekan');
        $this->postJson("/api/v1/status-requests/$sid/dean-decision", ['decision' => 'setuju'])->assertOk();

        $this->assertSame('nonaktif', $this->mhs->fresh()->status);
        $this->assertSame(Krs::DRAF, Krs::findOrFail($id)->status);
        $this->assertSame(0, $this->filled($a));
        $log = AuditLog::where('action', 'krs.auto_withdraw')->where('object_id', $id)->firstOrFail();
        $this->assertSame('dekan', $log->actor_username);
    }

    public function test_data_lama_krs_diajukan_mahasiswa_nonaktif_tidak_bisa_diputuskan_pa(): void
    {
        $a = $this->kelas('K1');
        $id = $this->ajukan($this->mhs, [$a]);
        $this->nonaktifLangsung($this->mhs);

        $this->putuskan($this->pa, $id)->assertStatus(409)->assertJsonPath('error.type', 'student_inactive');
        $this->putuskan($this->pa, $id, 'tolak')->assertStatus(409);

        $this->assertSame(Krs::DIAJUKAN, Krs::findOrFail($id)->status);
        $this->assertSame(1, $this->filled($a), 'kursi tidak berubah oleh penolakan yang gagal');
    }

    public function test_data_lama_krs_disetujui_pa_mahasiswa_nonaktif_tidak_bisa_disetujui_staf_prodi(): void
    {
        $a = $this->kelas('K1');
        $id = $this->ajukan($this->mhs, [$a]);
        $this->putuskan($this->pa, $id)->assertOk();
        $this->nonaktifLangsung($this->mhs);

        $this->putuskan($this->stafProdi, $id)->assertStatus(409)->assertJsonPath('error.type', 'student_inactive');

        $this->assertSame(Krs::DISETUJUI_PA, Krs::findOrFail($id)->status);
    }

    public function test_pengguna_di_luar_cakupan_tetap_404_bukan_409(): void
    {
        $a = $this->kelas('K1');
        $id = $this->ajukan($this->mhs, [$a]);
        $this->nonaktifLangsung($this->mhs);
        $asing = User::factory()->create(['role' => Role::Dosen, 'username' => 'dosen-asing', 'study_program_id' => $this->ti->id]);

        $this->putuskan($asing, $id)->assertStatus(404);
    }

    public function test_antrean_perlu_keputusan_tidak_memuat_mahasiswa_nonaktif(): void
    {
        $a = $this->kelas('K1');
        $b = $this->kelas('K2');
        $lain = User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'mhs-lain', 'study_program_id' => $this->ti->id]);
        AdvisorAssignment::create(['student_id' => $lain->id, 'lecturer_id' => $this->pa->id]);
        $idMhs = $this->ajukan($this->mhs, [$a]);
        $idLain = $this->ajukan($lain, [$b]);

        $this->masuk($this->pa);
        $this->assertCount(2, $this->getJson('/api/v1/krs?needsAction=true')->assertOk()->json('data'));

        $this->nonaktifLangsung($this->mhs);

        $this->masuk($this->pa);
        $ids = array_column($this->getJson('/api/v1/krs?needsAction=true')->assertOk()->json('data'), 'id');
        $this->assertSame([$idLain], $ids);

        // Tahap Staf Prodi.
        $this->putuskan($this->pa, $idLain)->assertOk();
        $this->masuk($this->stafProdi);
        $ids = array_column($this->getJson('/api/v1/krs?needsAction=true')->assertOk()->json('data'), 'id');
        $this->assertSame([$idLain], $ids);
        $this->assertNotContains($idMhs, $ids);
    }

    public function test_staf_akademik_tidak_bisa_menambah_kelas_ke_krs_mahasiswa_nonaktif_tapi_boleh_melepas(): void
    {
        $a = $this->kelas('K1');
        $b = $this->kelas('K2');
        $c = $this->kelas('K3');
        $id = $this->ajukan($this->mhs, [$a, $c]);
        $this->putuskan($this->pa, $id)->assertOk();
        $this->putuskan($this->stafProdi, $id)->assertOk();
        $this->nonaktifLangsung($this->mhs);

        $this->masuk($this->stafAkademik);
        $this->postJson("/api/v1/krs/{$id}/override", ['action' => 'add', 'classId' => $b->id, 'reason' => 'Uji tambah kelas'])
            ->assertStatus(409)->assertJsonPath('error.type', 'student_inactive');
        $this->assertSame(0, $this->filled($b));

        $this->postJson("/api/v1/krs/{$id}/override", ['action' => 'remove', 'classId' => $a->id, 'reason' => 'Bersihkan kursi'])->assertOk();
        $this->assertSame(0, $this->filled($a));
    }

    public function test_perintah_pembersih_dry_run_tidak_mengubah_apa_pun(): void
    {
        $a = $this->kelas('K1');
        $id = $this->ajukan($this->mhs, [$a]);
        $this->nonaktifLangsung($this->mhs);

        $this->artisan('krs:withdraw-inactive', ['--dry-run' => true])->expectsOutput('Akan ditarik: 1.')->assertSuccessful();

        $this->assertSame(Krs::DIAJUKAN, Krs::findOrFail($id)->status);
        $this->assertSame(1, $this->filled($a));
    }

    public function test_perintah_pembersih_menarik_data_lama_hanya_milik_nonaktif_dan_aman_diulang(): void
    {
        $a = $this->kelas('K1');
        $b = $this->kelas('K2');
        $aktif = User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'mhs-aktif', 'study_program_id' => $this->ti->id]);
        AdvisorAssignment::create(['student_id' => $aktif->id, 'lecturer_id' => $this->pa->id]);
        $idNonaktif = $this->ajukan($this->mhs, [$a]);
        $idAktif = $this->ajukan($aktif, [$b]);
        $this->nonaktifLangsung($this->mhs);

        $this->artisan('krs:withdraw-inactive')->expectsOutput('Ditarik: 1.')->assertSuccessful();

        $this->assertSame(Krs::DRAF, Krs::findOrFail($idNonaktif)->status);
        $this->assertSame(0, $this->filled($a));
        $this->assertSame(Krs::DIAJUKAN, Krs::findOrFail($idAktif)->status);
        $this->assertSame(1, $this->filled($b));
        $log = AuditLog::where('action', 'krs.auto_withdraw')->where('object_id', $idNonaktif)->firstOrFail();
        $this->assertNull($log->user_id);
        $this->assertSame('system', $log->actor_username);

        $this->artisan('krs:withdraw-inactive')->expectsOutput('Ditarik: 0.')->assertSuccessful();
        $this->assertSame(0, $this->filled($a), 'kursi tidak dikurangi dua kali');
    }

    public function test_mahasiswa_yang_diaktifkan_kembali_bisa_mengajukan_lagi_dengan_dosen_pa_baru(): void
    {
        $a = $this->kelas('K1');
        $id = $this->ajukan($this->mhs, [$a]);
        $this->nonaktifkan($this->mhs)->assertOk();

        $this->masuk($this->admin);
        $this->patchJson("/api/v1/users/{$this->mhs->id}", ['status' => 'aktif'])->assertOk();
        AdvisorAssignment::create(['student_id' => $this->mhs->id, 'lecturer_id' => $this->pa->id]);

        $this->masuk($this->mhs);
        $this->postJson('/api/v1/krs/mine/submit')->assertOk()->assertJsonPath('data.status', 'diajukan');
        $this->assertSame($id, Krs::where('student_id', $this->mhs->id)->value('id'));
        $this->assertSame(1, $this->filled($a));
    }
}
