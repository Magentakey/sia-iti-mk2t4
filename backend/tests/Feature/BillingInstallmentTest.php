<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Cicilan dan denda tagihan (v1.53.0): nominal dan denda dihitung server (T-01), hak akses (E-01), audit (R-02). */
#[Group('stride')]
class BillingInstallmentTest extends TestCase
{
    use RefreshDatabase;

    private User $keu;

    private User $mhs;

    private Invoice $inv;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
        $this->keu = User::where('username', 'stafkeuangan')->firstOrFail();
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        $this->inv = Invoice::create(['student_id' => $this->mhs->id, 'period_id' => $period->id, 'status' => 'terbit', 'total' => 1000001, 'issued_at' => now(), 'issued_by' => $this->keu->id]);
    }

    private function masuk(User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($user);
    }

    /** Tanggal kampus (WIB): validasi server memakai zona akademik, bukan UTC, jadi tes tidak boleh bergantung pada jam. */
    private function hari(): Carbon
    {
        return now(config('academic.timezone'));
    }

    private function rencana(array $over = [])
    {
        return $this->postJson('/api/v1/billing/invoices/'.$this->inv->id.'/installments', $over + [
            'count' => 3, 'firstDueDate' => $this->hari()->toDateString(), 'intervalDays' => 30,
        ]);
    }

    public function test_staf_keuangan_membuat_rencana_cicilan_dibagi_rata_dan_mahasiswa_melihatnya(): void
    {
        $this->masuk($this->keu);
        $res = $this->rencana()->assertCreated();
        $rows = $res->json('data.installments');
        $this->assertSame([333335, 333333, 333333], array_column($rows, 'amount'));
        $this->assertSame(1000001, array_sum(array_column($rows, 'amount')));
        $this->assertSame(['menunggu', 'menunggu', 'menunggu'], array_column($rows, 'state'));
        $this->assertSame($this->hari()->addDays(30)->toDateString(), $rows[1]['dueDate']);
        $this->assertTrue(AuditLog::where('action', 'billing.installments.set')->exists());
        $this->assertTrue(UserNotification::where('user_id', $this->mhs->id)->where('title', 'Rencana cicilan tagihan')->exists());

        $this->masuk($this->mhs);
        $this->getJson('/api/v1/billing/mine')->assertOk()->assertJsonCount(3, 'data.0.installments');
    }

    public function test_pembayaran_menutup_cicilan_berurutan_dan_mahasiswa_tidak_boleh_membuat_rencana(): void
    {
        $this->masuk($this->keu);
        $this->rencana();
        Payment::create(['invoice_id' => $this->inv->id, 'kind' => 'bayar', 'amount' => 400000, 'paid_at' => $this->hari()->toDateString(), 'method' => 'tunai', 'reference' => 'TUNAI-1', 'recorded_by' => $this->keu->id]);
        $rows = $this->getJson('/api/v1/billing/invoices/'.$this->inv->id)->json('data.installments');
        $this->assertSame(['lunas', 'menunggu', 'menunggu'], array_column($rows, 'state'));
        $this->assertSame([0, 266668, 333333], array_column($rows, 'unpaid'));

        $this->masuk($this->mhs);
        $this->rencana()->assertForbidden();
        $this->postJson('/api/v1/billing/invoices/'.$this->inv->id.'/late-fees')->assertForbidden();
    }

    public function test_denda_hanya_sekali_per_cicilan_terlambat_dan_menambah_total(): void
    {
        $this->masuk($this->keu);
        $this->rencana();
        $this->postJson('/api/v1/billing/invoices/'.$this->inv->id.'/late-fees')->assertStatus(409)->assertJsonPath('error.type', 'no_late_installment');

        $this->travelTo(now()->addDays(5));
        $res = $this->postJson('/api/v1/billing/invoices/'.$this->inv->id.'/late-fees')->assertOk();
        // 2% dari 333.335 dibulatkan ke atas = 6.667
        $this->assertSame(1006668, $res->json('data.total'));
        $this->assertSame('terlambat', $res->json('data.installments.0.state'));
        $this->assertSame(6667, $res->json('data.installments.0.feeAmount'));
        $this->assertContains('Denda cicilan ke-1', array_column($res->json('data.items'), 'name'));
        $this->assertTrue(AuditLog::where('action', 'billing.late_fee.apply')->exists());

        $this->postJson('/api/v1/billing/invoices/'.$this->inv->id.'/late-fees')->assertStatus(409)->assertJsonPath('error.type', 'no_late_installment');
        $this->rencana()->assertStatus(409)->assertJsonPath('error.type', 'has_late_fee');
        $this->deleteJson('/api/v1/billing/invoices/'.$this->inv->id.'/installments')->assertStatus(409)->assertJsonPath('error.type', 'has_late_fee');
    }

    public function test_perintah_terjadwal_menerapkan_denda_dan_cicilan_lunas_tidak_didenda(): void
    {
        $this->masuk($this->keu);
        $this->rencana();
        Payment::create(['invoice_id' => $this->inv->id, 'kind' => 'bayar', 'amount' => 333335, 'paid_at' => $this->hari()->toDateString(), 'method' => 'tunai', 'reference' => 'TUNAI-2', 'recorded_by' => $this->keu->id]);

        $this->travelTo(now()->addDays(35));
        $this->artisan('billing:apply-late-fees')->assertSuccessful();
        $this->artisan('billing:apply-late-fees')->assertSuccessful();

        $inv = $this->inv->fresh('installments');
        $this->assertNull($inv->installments[0]->fee_amount);
        $this->assertSame(6667, $inv->installments[1]->fee_amount);
        $this->assertNull($inv->installments[2]->fee_amount);
        $this->assertSame(1006668, $inv->total);
        $this->assertSame(1, $inv->items()->where('name', 'like', 'Denda%')->count());
    }

    public function test_validasi_rencana_dan_hapus_rencana(): void
    {
        $this->masuk($this->keu);
        $this->rencana(['count' => 1])->assertStatus(422);
        $this->rencana(['count' => 7])->assertStatus(422);
        $this->rencana(['firstDueDate' => $this->hari()->subDay()->toDateString()])->assertStatus(422);
        $this->rencana(['intervalDays' => 3])->assertStatus(422);

        $this->rencana()->assertCreated();
        $this->rencana(['count' => 2])->assertCreated()->assertJsonCount(2, 'data.installments');
        $this->deleteJson('/api/v1/billing/invoices/'.$this->inv->id.'/installments')->assertOk()->assertJsonCount(0, 'data.installments');
        $this->assertTrue(AuditLog::where('action', 'billing.installments.clear')->exists());
    }
}
