<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentProof;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\BillingRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Bukti transfer tagihan (v1.52.0): kepemilikan (I-01), hak akses (E-01), nominal dihitung server (T-01), berkas aman (T-02), audit (R-02). */
#[Group('stride')]
class PaymentProofTest extends TestCase
{
    use RefreshDatabase;

    private AcademicPeriod $period;

    private User $keu;

    private User $mhs;

    private Invoice $inv;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
        $this->period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
        $this->keu = User::where('username', 'stafkeuangan')->firstOrFail();
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        $this->inv = Invoice::create(['student_id' => $this->mhs->id, 'period_id' => $this->period->id, 'status' => 'terbit', 'total' => 5000000, 'issued_at' => now(), 'issued_by' => $this->keu->id]);
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    /** Tanggal kampus (WIB): validasi server memakai zona akademik, bukan UTC, jadi tes tidak boleh bergantung pada jam. */
    private function hari(): Carbon
    {
        return now(config('academic.timezone'));
    }

    private function kirim(array $over = [], ?UploadedFile $file = null, ?Invoice $inv = null)
    {
        return $this->post('/api/v1/billing/mine/'.($inv ?? $this->inv)->id.'/proofs', $over + [
            'amount' => 2000000, 'transferredAt' => $this->hari()->toDateString(), 'senderName' => 'Mahasiswa Contoh 1', 'senderBank' => 'BNI',
            'file' => $file ?? UploadedFile::fake()->create('bukti transfer.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json']);
    }

    private function bukti(array $over = []): PaymentProof
    {
        $this->masuk($this->mhs);
        $id = $this->kirim($over)->assertStatus(201)->json('data.id');

        return PaymentProof::findOrFail($id);
    }

    public function test_mahasiswa_melihat_rekening_dan_mengirim_bukti_tanpa_path_di_respons(): void
    {
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/billing/mine/bank')->assertOk()->assertJsonPath('data.bankName', 'BNI')->assertJsonPath('data.demo', true);

        $res = $this->kirim()->assertStatus(201)->assertJsonPath('data.status', 'menunggu')->assertJsonPath('data.amount', 2000000);
        $this->assertStringNotContainsString('payment-proofs', json_encode($res->json()));
        $p = PaymentProof::firstOrFail();
        $this->assertStringEndsWith('.pdf', $p->file_path);
        $this->assertStringNotContainsString('bukti transfer', $p->file_path);   // nama di disk dibuat server
        Storage::disk('local')->assertExists($p->file_path);
        $this->assertSame(0, Payment::count());   // belum ada pembayaran sebelum diverifikasi
        $this->assertTrue(AuditLog::where('action', 'billing.proof.submit')->exists());
        $this->assertSame(1, UserNotification::where('user_id', $this->keu->id)->where('title', 'Bukti transfer baru')->count());

        $this->getJson('/api/v1/billing/mine')->assertOk()->assertJsonPath('data.0.proofs.0.status', 'menunggu');
    }

    public function test_validasi_nominal_jenis_berkas_dan_batas_menunggu(): void
    {
        $this->masuk($this->mhs);
        $this->kirim(['amount' => 5000001])->assertStatus(422)->assertJsonValidationErrors(['amount'], 'error.details');
        $this->kirim(['amount' => 0])->assertStatus(422);
        $this->kirim(['transferredAt' => $this->hari()->addDay()->toDateString()])->assertStatus(422)->assertJsonValidationErrors(['transferredAt'], 'error.details');
        $this->kirim([], UploadedFile::fake()->create('shell.php', 10, 'application/x-php'))->assertStatus(422);
        $this->kirim([], UploadedFile::fake()->create('palsu.pdf', 10, 'text/x-php'))->assertStatus(422);
        $this->kirim([], UploadedFile::fake()->create('besar.pdf', 6000, 'application/pdf'))->assertStatus(422);
        $this->assertSame(0, PaymentProof::count());

        foreach (range(1, 3) as $_) {
            $this->kirim(['amount' => 1000])->assertStatus(201);
        }
        $this->kirim(['amount' => 1000])->assertStatus(409)->assertJsonPath('error.type', 'too_many_pending');
    }

    public function test_staf_menerima_bukti_membuat_pembayaran_transfer_dan_tidak_bisa_dua_kali(): void
    {
        $p = $this->bukti(['amount' => 5000000]);
        $this->masuk($this->keu);
        $this->postJson("/api/v1/billing/proofs/{$p->id}/approve")->assertOk()->assertJsonPath('data.status', 'diterima');

        $pay = Payment::firstOrFail();
        $this->assertSame([5000000, 'transfer', 'bayar'], [$pay->amount, $pay->method, $pay->kind]);
        $this->assertSame($pay->id, $p->refresh()->payment_id);
        $this->assertSame('lunas', BillingRules::state(5000000, BillingRules::paid($this->inv->id)));
        $this->assertTrue(AuditLog::where('action', 'billing.proof.approve')->exists());
        $this->assertSame(1, UserNotification::where('user_id', $this->mhs->id)->where('title', 'Bukti transfer diterima')->count());

        $this->postJson("/api/v1/billing/proofs/{$p->id}/approve")->assertStatus(409)->assertJsonPath('error.type', 'already_decided');
        $this->assertSame(1, Payment::count());
    }

    public function test_bukti_melebihi_sisa_tagihan_tidak_bisa_diterima(): void
    {
        $a = $this->bukti(['amount' => 4000000]);
        $b = $this->bukti(['amount' => 4000000]);   // keduanya sah saat dikirim, tetapi hanya satu yang muat
        $this->masuk($this->keu);
        $this->postJson("/api/v1/billing/proofs/{$a->id}/approve")->assertOk();
        $this->postJson("/api/v1/billing/proofs/{$b->id}/approve")->assertStatus(409)->assertJsonPath('error.type', 'exceeds_remaining');
        $this->assertSame(1, Payment::count());
        $this->assertSame('menunggu', $b->refresh()->status);
    }

    public function test_menolak_bukti_wajib_beralasan_dan_tidak_mencatat_pembayaran(): void
    {
        $p = $this->bukti();
        $this->masuk($this->keu);
        $this->postJson("/api/v1/billing/proofs/{$p->id}/reject", [])->assertStatus(422)->assertJsonValidationErrors(['note'], 'error.details');
        $this->postJson("/api/v1/billing/proofs/{$p->id}/reject", ['note' => 'Nominal tidak sesuai mutasi'])->assertOk()->assertJsonPath('data.status', 'ditolak');

        $this->assertSame(0, Payment::count());
        $this->assertTrue(AuditLog::where('action', 'billing.proof.reject')->exists());
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/billing/mine')->assertJsonPath('data.0.proofs.0.decisionNote', 'Nominal tidak sesuai mutasi');
        $this->deleteJson("/api/v1/billing/mine/proofs/{$p->id}")->assertStatus(409);   // sudah diputuskan, tidak bisa ditarik
    }

    public function test_mahasiswa_menarik_bukti_menunggu_dan_berkas_terhapus(): void
    {
        $p = $this->bukti();
        $path = $p->file_path;
        $this->deleteJson("/api/v1/billing/mine/proofs/{$p->id}")->assertOk();
        $this->assertNull(PaymentProof::find($p->id));
        Storage::disk('local')->assertMissing($path);
        $this->assertTrue(AuditLog::where('action', 'billing.proof.withdraw')->exists());
    }

    public function test_akses_berkas_dan_peran(): void
    {
        $p = $this->bukti();

        // Pemilik dan Staf Keuangan boleh mengunduh, selalu diunduh dengan nosniff.
        $this->getJson("/api/v1/billing/mine/proofs/{$p->id}/file")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->masuk($this->keu);
        $this->get("/api/v1/billing/proofs/{$p->id}/file")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->getJson('/api/v1/billing/proofs')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.studentName', $this->mhs->name);

        // Mahasiswa lain: 404 untuk berkas, tarik, dan kirim ke tagihan orang lain.
        $lain = User::factory()->create(['role' => Role::Mahasiswa, 'username' => 'mhslain', 'study_program_id' => $this->mhs->study_program_id]);
        $this->masuk($lain);
        $this->getJson("/api/v1/billing/mine/proofs/{$p->id}/file")->assertStatus(404);
        $this->deleteJson("/api/v1/billing/mine/proofs/{$p->id}")->assertStatus(404);
        $this->kirim()->assertStatus(404);

        // Mahasiswa tidak boleh memakai rute Staf Keuangan; peran lain tidak boleh memakai rute Mahasiswa.
        $this->getJson('/api/v1/billing/proofs')->assertStatus(403);
        $this->postJson("/api/v1/billing/proofs/{$p->id}/approve")->assertStatus(403);
        $this->masuk('dosen01');
        $this->getJson('/api/v1/billing/mine/bank')->assertStatus(403);
        $this->masuk('stafakademik');
        $this->getJson("/api/v1/billing/proofs/{$p->id}/file")->assertStatus(403);
    }

    public function test_bukti_hanya_untuk_tagihan_terbit_dan_belum_lunas(): void
    {
        $this->masuk($this->mhs);
        $this->inv->update(['status' => 'dibatalkan']);
        $this->kirim()->assertStatus(409)->assertJsonPath('error.type', 'invalid_status');

        $this->inv->update(['status' => 'terbit']);
        Payment::create(['invoice_id' => $this->inv->id, 'kind' => 'bayar', 'amount' => 5000000, 'paid_at' => $this->hari()->toDateString(), 'method' => 'tunai', 'reference' => 'LUNAS-1', 'recorded_by' => $this->keu->id]);
        $this->kirim(['amount' => 1000])->assertStatus(409)->assertJsonPath('error.type', 'already_paid');
    }
}
