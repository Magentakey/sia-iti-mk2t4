<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\AdvisorAssignment;
use App\Models\AuditLog;
use App\Models\BillingRate;
use App\Models\Krs;
use App\Models\StudentStatusRequest;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Cuti dan berhenti studi: Dosen PA lalu Dekan (E-01, E-02, I-01, T-01, R-02). */
#[Group('stride')]
class StatusSemesterTest extends TestCase
{
    use RefreshDatabase;

    private AcademicPeriod $period;

    private User $dosen;

    private User $mhs;

    private const ALASAN = 'Alasan keluarga yang mendesak.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        AdvisorAssignment::create(['student_id' => $this->mhs->id, 'lecturer_id' => $this->dosen->id]);
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function ajukan(string $type = 'cuti'): string
    {
        $this->masuk($this->mhs);

        return $this->postJson('/api/v1/status-requests/mine', ['type' => $type, 'reason' => self::ALASAN])->assertCreated()->json('data.id');
    }

    private function setujui(string $id): void
    {
        $this->masuk($this->dosen);
        $this->postJson("/api/v1/status-requests/$id/pa-decision", ['decision' => 'setuju'])->assertOk();
        $this->masuk('dekan');
        $this->postJson("/api/v1/status-requests/$id/dean-decision", ['decision' => 'setuju'])->assertOk();
    }

    public function test_butuh_login_dan_peran_yang_tepat(): void
    {
        $this->getJson('/api/v1/status-requests/mine')->assertStatus(401);
        $this->getJson('/api/v1/status-requests')->assertStatus(401);
        foreach (['dosen01', 'dekan', 'stafakademik', 'admin'] as $u) {
            $this->masuk($u);
            $this->getJson('/api/v1/status-requests/mine')->assertStatus(403);
            $this->postJson('/api/v1/status-requests/mine', ['type' => 'cuti', 'reason' => self::ALASAN])->assertStatus(403);
        }
        foreach (['mahasiswa01', 'pimpinan', 'stafkeuangan'] as $u) {
            $this->masuk($u);
            $this->getJson('/api/v1/status-requests')->assertStatus(403);
        }
        foreach (['dosen01', 'dekan', 'stafakademik', 'stafprodi', 'admin'] as $u) {
            $this->masuk($u);
            $this->getJson('/api/v1/status-requests')->assertOk();
        }
    }

    public function test_pengajuan_divalidasi_dan_butuh_syarat(): void
    {
        $this->masuk($this->mhs);
        $this->postJson('/api/v1/status-requests/mine', ['type' => 'libur', 'reason' => self::ALASAN])->assertStatus(422);
        $this->postJson('/api/v1/status-requests/mine', ['type' => 'cuti', 'reason' => 'pendek'])->assertStatus(422);

        AdvisorAssignment::where('student_id', $this->mhs->id)->update(['ended_at' => now()]);
        $this->postJson('/api/v1/status-requests/mine', ['type' => 'cuti', 'reason' => self::ALASAN])->assertStatus(409)->assertJsonPath('error.type', 'no_advisor');
        AdvisorAssignment::create(['student_id' => $this->mhs->id, 'lecturer_id' => $this->dosen->id]);

        $this->period->update(['status' => 'selesai']);
        $this->postJson('/api/v1/status-requests/mine', ['type' => 'cuti', 'reason' => self::ALASAN])->assertStatus(409)->assertJsonPath('error.type', 'no_active_period');
        $this->period->update(['status' => 'aktif']);

        // KRS yang sudah diajukan tidak menghalangi pengajuan cuti: mahasiswa tidak bisa membatalkannya sendiri.
        Krs::create(['student_id' => $this->mhs->id, 'period_id' => $this->period->id, 'status' => 'diajukan']);
        $this->postJson('/api/v1/status-requests/mine', ['type' => 'cuti', 'reason' => self::ALASAN, 'status' => 'disetujui', 'student_id' => 'x'])->assertCreated()->assertJsonPath('data.status', 'diajukan');
        $this->postJson('/api/v1/status-requests/mine', ['type' => 'berhenti_studi', 'reason' => self::ALASAN])->assertStatus(409)->assertJsonPath('error.type', 'open_request');
        $this->assertSame(1, UserNotification::where('user_id', $this->dosen->id)->where('kind', 'status')->count());
    }

    public function test_database_hanya_mengizinkan_satu_pengajuan_terbuka(): void
    {
        $this->ajukan();
        $this->expectException(QueryException::class);
        DB::table('student_status_requests')->insert(['id' => (string) Str::ulid(), 'student_id' => $this->mhs->id, 'period_id' => $this->period->id, 'type' => 'cuti', 'reason' => 'ganda', 'status' => 'diajukan']);
    }

    public function test_batal_pengajuan_milik_sendiri(): void
    {
        $this->masuk($this->mhs);
        $this->postJson('/api/v1/status-requests/mine/cancel')->assertStatus(404);   // tidak ada yang terbuka
        $id = $this->ajukan();
        $this->postJson('/api/v1/status-requests/mine/cancel')->assertOk()->assertJsonPath('data.status', 'dibatalkan');
        $this->assertSame('dibatalkan', StudentStatusRequest::find($id)->status);
        $this->postJson('/api/v1/status-requests/mine', ['type' => 'cuti', 'reason' => self::ALASAN])->assertCreated();   // boleh mengajukan lagi
    }

    public function test_alur_dua_tahap_dan_penjaga_tahap(): void
    {
        $id = $this->ajukan();

        $this->masuk('dekan');   // belum disetujui dosen
        $this->postJson("/api/v1/status-requests/$id/dean-decision", ['decision' => 'setuju'])->assertStatus(409);
        $this->postJson("/api/v1/status-requests/$id/pa-decision", ['decision' => 'setuju'])->assertStatus(403);   // dekan bukan tahap 1
        $this->masuk($this->mhs);
        $this->postJson("/api/v1/status-requests/$id/pa-decision", ['decision' => 'setuju'])->assertStatus(403);
        $this->postJson("/api/v1/status-requests/$id/dean-decision", ['decision' => 'setuju'])->assertStatus(403);

        $lain = User::factory()->create(['role' => 'dosen', 'username' => 'dosen-lain']);
        $this->masuk($lain);   // dosen yang bukan PA mahasiswa ini
        $this->postJson("/api/v1/status-requests/$id/pa-decision", ['decision' => 'setuju'])->assertStatus(404);
        $this->postJson("/api/v1/status-requests/$id/dean-decision", ['decision' => 'setuju'])->assertStatus(403);

        $this->masuk($this->dosen);
        $this->postJson("/api/v1/status-requests/$id/pa-decision", ['decision' => 'tolak'])->assertStatus(422);
        $this->postJson("/api/v1/status-requests/$id/pa-decision", ['decision' => 'mungkin'])->assertStatus(422);
        $this->postJson("/api/v1/status-requests/$id/pa-decision", ['decision' => 'setuju', 'note' => 'Disetujui.'])->assertOk()->assertJsonPath('data.status', 'disetujui_dosen');
        $this->postJson("/api/v1/status-requests/$id/pa-decision", ['decision' => 'setuju'])->assertStatus(409);   // tidak bisa dua kali

        $this->masuk('dekan');
        $this->postJson("/api/v1/status-requests/$id/dean-decision", ['decision' => 'setuju'])->assertOk()->assertJsonPath('data.status', 'disetujui');
        $this->postJson("/api/v1/status-requests/$id/dean-decision", ['decision' => 'tolak', 'note' => 'x'])->assertStatus(409);

        $r = StudentStatusRequest::find($id);
        $this->assertSame($this->dosen->id, $r->pa_decided_by);
        $this->assertSame(User::where('username', 'dekan')->value('id'), $r->dean_decided_by);
        $this->assertSame(1, AuditLog::where('action', 'status_request.pa_decision')->count());
        $this->assertSame(1, AuditLog::where('action', 'status_request.dean_decision')->count());
        $this->assertSame(1, UserNotification::where('user_id', User::where('username', 'dekan')->value('id'))->where('kind', 'status')->count());
        $this->assertGreaterThanOrEqual(2, UserNotification::where('user_id', $this->mhs->id)->where('kind', 'status')->count());
    }

    public function test_penolakan_dekan_tidak_menutup_apa_pun(): void
    {
        $id = $this->ajukan();
        $this->masuk($this->dosen);
        $this->postJson("/api/v1/status-requests/$id/pa-decision", ['decision' => 'setuju'])->assertOk();
        $this->masuk('dekan');
        $this->postJson("/api/v1/status-requests/$id/dean-decision", ['decision' => 'tolak'])->assertStatus(422);
        $this->postJson("/api/v1/status-requests/$id/dean-decision", ['decision' => 'tolak', 'note' => 'Belum memenuhi syarat.'])->assertOk()->assertJsonPath('data.status', 'ditolak');
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/status-requests/mine')->assertOk()->assertJsonPath('data.onLeave', false)->assertJsonPath('data.open', false)->assertJsonPath('data.items.0.deanNote', 'Belum memenuhi syarat.');
    }

    public function test_cuti_disetujui_menutup_krs_dan_tagihan_periode_itu(): void
    {
        $ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $this->setujui($this->ajukan('cuti'));

        $this->masuk($this->mhs);
        $this->getJson('/api/v1/status-requests/mine')->assertOk()->assertJsonPath('data.onLeave', true)->assertJsonPath('data.leaveUsed', 1);
        $this->getJson('/api/v1/krs/mine')->assertOk()->assertJsonPath('data.onLeave', true);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => []])->assertStatus(409)->assertJsonPath('error.type', 'on_leave');
        $this->postJson('/api/v1/krs/mine/submit')->assertStatus(409)->assertJsonPath('error.type', 'on_leave');
        $this->assertSame(0, Krs::where('student_id', $this->mhs->id)->count());

        BillingRate::create(['study_program_id' => $ti->id, 'period_id' => $this->period->id, 'name' => 'SPP', 'amount' => 1000000]);
        $lain = User::factory()->create(['role' => 'mahasiswa', 'username' => 'mhs-aktif', 'study_program_id' => $ti->id]);
        $this->masuk('stafkeuangan');
        $this->postJson('/api/v1/billing/invoices/generate', ['studyProgramId' => $ti->id, 'periodId' => $this->period->id])->assertCreated();
        $this->assertSame(0, DB::table('invoices')->where('student_id', $this->mhs->id)->count());
        $this->assertSame(1, DB::table('invoices')->where('student_id', $lain->id)->count());
    }

    public function test_batas_dua_semester_cuti(): void
    {
        foreach (['2025/2026', '2025/2027'] as $i => $tahun) {
            $p = AcademicPeriod::create(['academic_year' => $tahun, 'semester' => 'ganjil', 'status' => 'selesai']);
            StudentStatusRequest::create(['student_id' => $this->mhs->id, 'period_id' => $p->id, 'type' => 'cuti', 'reason' => self::ALASAN, 'status' => 'disetujui']);
        }
        $this->masuk($this->mhs);
        $this->postJson('/api/v1/status-requests/mine', ['type' => 'cuti', 'reason' => self::ALASAN])->assertStatus(422)->assertJsonValidationErrors(['type'], 'error.details');
        $this->postJson('/api/v1/status-requests/mine', ['type' => 'berhenti_studi', 'reason' => self::ALASAN])->assertCreated();
    }

    public function test_berhenti_studi_disetujui_menonaktifkan_akun_dan_mengakhiri_pa(): void
    {
        $token = $this->mhs->createToken('uji');
        $this->setujui($this->ajukan('berhenti_studi'));

        $this->mhs->refresh();
        $this->assertSame('nonaktif', $this->mhs->status);
        $this->assertNull(AdvisorAssignment::where('student_id', $this->mhs->id)->whereNull('ended_at')->first());
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $this->mhs->id)->count());
        $this->postJson('/api/v1/auth/login', ['username' => 'mahasiswa01', 'password' => 'password'])->assertStatus(401);
    }

    public function test_berhenti_studi_yang_ditolak_tidak_mengubah_akun(): void
    {
        $id = $this->ajukan('berhenti_studi');
        $this->masuk($this->dosen);
        $this->postJson("/api/v1/status-requests/$id/pa-decision", ['decision' => 'tolak', 'note' => 'Mohon dipikirkan kembali.'])->assertOk();
        $this->assertSame('aktif', $this->mhs->fresh()->status);
    }

    public function test_i01_daftar_sesuai_cakupan_peninjau(): void
    {
        $id = $this->ajukan();
        $lain = User::factory()->create(['role' => 'mahasiswa', 'username' => 'mhs-lain', 'study_program_id' => StudyProgram::where('code', 'SI')->value('id')]);
        $dosen2 = User::factory()->create(['role' => 'dosen', 'username' => 'dosen-dua']);
        AdvisorAssignment::create(['student_id' => $lain->id, 'lecturer_id' => $dosen2->id]);
        $p = StudentStatusRequest::create(['student_id' => $lain->id, 'period_id' => $this->period->id, 'type' => 'cuti', 'reason' => self::ALASAN, 'status' => 'diajukan']);

        $this->masuk($this->dosen);
        $this->getJson('/api/v1/status-requests')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
        $this->masuk('stafprodi');   // TI
        $this->getJson('/api/v1/status-requests')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.studentName', $this->mhs->name);
        $this->masuk('dekan');
        $this->getJson('/api/v1/status-requests')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/status-requests?needsAction=1')->assertOk()->assertJsonCount(0, 'data');   // dekan menunggu tahap dosen
        $this->masuk('stafakademik');
        $this->getJson('/api/v1/status-requests?status=ditolak')->assertOk()->assertJsonCount(0, 'data');
        $this->assertNotNull($p);
    }

    public function test_cuti_disetujui_membatalkan_krs_periode_itu(): void
    {
        $krs = Krs::create(['student_id' => $this->mhs->id, 'period_id' => $this->period->id, 'status' => 'disetujui']);
        $id = $this->ajukan();
        $this->assertSame('disetujui', $krs->fresh()->status);   // belum berubah selama cuti masih menunggu
        $this->setujui($id);
        $this->assertSame('draf', $krs->fresh()->status);
        $this->assertSame(1, AuditLog::where('action', 'krs.cancel')->where('object_id', $krs->id)->count());
        $this->assertTrue(UserNotification::where('user_id', $this->mhs->id)->where('body', 'like', '%KRS Anda pada semester ini ikut dibatalkan%')->exists());
    }

    public function test_notifikasi_cuti_tanpa_krs_tidak_menyebut_pembatalan(): void
    {
        $this->setujui($this->ajukan());
        $this->assertTrue(UserNotification::where('user_id', $this->mhs->id)->where('body', 'like', '%disetujui.%')->exists());
        $this->assertFalse(UserNotification::where('user_id', $this->mhs->id)->where('body', 'like', '%ikut dibatalkan%')->exists());
    }
}
