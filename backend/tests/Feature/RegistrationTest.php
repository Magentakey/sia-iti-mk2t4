<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\BillingWaiver;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\StudentStatusRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Registrasi ulang ringan dan QRIS demo: status dihitung server, hanya milik sendiri, tidak mengubah tagihan. */
#[Group('stride')]
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private AcademicPeriod $period;

    private User $mhs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function tagihan(int $total = 5000000): Invoice
    {
        return Invoice::create(['student_id' => $this->mhs->id, 'period_id' => $this->period->id, 'status' => Invoice::TERBIT, 'total' => $total]);
    }

    private function bayar(Invoice $i, int $amount): void
    {
        Payment::create([
            'invoice_id' => $i->id, 'kind' => Payment::BAYAR, 'amount' => $amount, 'paid_at' => now()->toDateString(),
            'method' => 'transfer', 'reference' => 'REF-'.$amount, 'recorded_by' => User::where('username', 'stafkeuangan')->value('id'),
        ]);
    }

    /** Status mahasiswa01 menurut dirinya sendiri, dan cocok dengan daftar Staf Akademik pada filter yang sama. */
    private function assertStatusRegistrasi(string $status, string $reason): void
    {
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/registration/mine')->assertOk()->assertJsonPath('data.status', $status)->assertJsonPath('data.reason', $reason);

        $this->masuk('stafakademik');
        foreach (['belum', 'terdaftar', 'cuti'] as $filter) {
            $ids = collect($this->getJson("/api/v1/registration?status={$filter}&perPage=100")->assertOk()->json('data'))->pluck('studentId');
            $this->assertSame($filter === $status, $ids->contains($this->mhs->id), "Filter {$filter} tidak sesuai untuk status {$status}.");
        }
    }

    public function test_status_mengikuti_pembayaran_dan_pembalikan(): void
    {
        $this->assertStatusRegistrasi('belum', 'tagihan_belum_terbit');
        $invoice = $this->tagihan();
        $this->bayar($invoice, 2000000);
        $this->assertStatusRegistrasi('belum', 'tagihan_belum_lunas');
        $this->bayar($invoice, 3000000);
        $this->assertStatusRegistrasi('terdaftar', 'lunas');

        Payment::create([
            'invoice_id' => $invoice->id, 'kind' => Payment::PEMBALIKAN, 'amount' => 3000000, 'paid_at' => now()->toDateString(),
            'method' => 'transfer', 'reference' => 'BALIK-1', 'recorded_by' => User::where('username', 'stafkeuangan')->value('id'),
            'reverses_id' => Payment::where('reference', 'REF-3000000')->value('id'),
        ]);
        $this->assertStatusRegistrasi('belum', 'tagihan_belum_lunas');
    }

    public function test_dispensasi_terdaftar_dan_cuti_didahulukan(): void
    {
        $this->tagihan();
        BillingWaiver::create(['student_id' => $this->mhs->id, 'period_id' => $this->period->id, 'reason' => 'Menunggu beasiswa', 'granted_by' => User::where('username', 'stafkeuangan')->value('id')]);
        $this->assertStatusRegistrasi('terdaftar', 'dispensasi');

        StudentStatusRequest::create(['student_id' => $this->mhs->id, 'period_id' => $this->period->id, 'type' => 'cuti', 'reason' => 'Alasan cuti cukup panjang', 'status' => 'disetujui']);
        $this->assertStatusRegistrasi('cuti', 'cuti');
    }

    public function test_daftar_hanya_staf_akademik_dan_tanpa_nominal(): void
    {
        foreach (['mahasiswa01', 'stafprodi', 'stafkeuangan', 'admin'] as $username) {
            $this->masuk($username);
            $this->getJson('/api/v1/registration')->assertStatus(403);
        }
        $this->tagihan();
        $this->masuk('stafakademik');
        $row = collect($this->getJson('/api/v1/registration?perPage=100')->assertOk()->json('data'))->firstWhere('studentId', $this->mhs->id);
        $this->assertArrayNotHasKey('total', $row);
        $this->assertArrayNotHasKey('paid', $row);
    }

    public function test_tanpa_periode_aktif_daftar_kosong(): void
    {
        $this->period->update(['status' => 'selesai']);
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/registration/mine')->assertOk()->assertJsonPath('data', null);
        $this->masuk('stafakademik');
        $this->getJson('/api/v1/registration')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_qris_demo_memuat_sisa_tagihan_dan_bukan_format_qris(): void
    {
        $invoice = $this->tagihan();
        $this->bayar($invoice, 2000000);
        $this->masuk($this->mhs);
        $data = $this->getJson("/api/v1/billing/mine/{$invoice->id}/qris")->assertOk()
            ->assertJsonPath('data.demo', true)->assertJsonPath('data.amount', 3000000)->json('data');

        $this->assertStringContainsString('BUKAN QRIS ASLI', $data['payload']);
        $this->assertStringContainsString('Rp 3.000.000', $data['payload']);
        $this->assertStringStartsNotWith('000201', $data['payload']);   // awalan wajib QRIS asli (EMVCo)
        $this->assertSame(1, Payment::where('invoice_id', $invoice->id)->count());   // hanya membaca
    }

    public function test_i01_qris_hanya_untuk_tagihan_sendiri_yang_masih_bersisa(): void
    {
        $invoice = $this->tagihan();
        $this->masuk(User::factory()->create(['role' => 'mahasiswa', 'username' => 'mhs-lain']));
        $this->getJson("/api/v1/billing/mine/{$invoice->id}/qris")->assertStatus(404);
        $this->masuk('stafkeuangan');
        $this->getJson("/api/v1/billing/mine/{$invoice->id}/qris")->assertStatus(403);

        $this->masuk($this->mhs);
        $invoice->update(['status' => Invoice::DRAF]);
        $this->getJson("/api/v1/billing/mine/{$invoice->id}/qris")->assertStatus(404);
        $invoice->update(['status' => Invoice::TERBIT]);
        $this->bayar($invoice, 5000000);
        $this->getJson("/api/v1/billing/mine/{$invoice->id}/qris")->assertStatus(409)->assertJsonPath('error.type', 'already_paid');
    }
}
