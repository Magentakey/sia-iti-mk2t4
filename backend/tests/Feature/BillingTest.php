<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\AdvisorAssignment;
use App\Models\AuditLog;
use App\Models\BillingWaiver;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Tagihan dan pembayaran: hak akses per peran (E-01), kepemilikan data (I-01), tidak ada hapus atau ubah
 * pembayaran (R-01), pembalikan sekali saja, nominal dan sisa dihitung server (T-01), duplikat nomor bukti,
 * blokir dan dispensasi KRS, ringkasan Pimpinan disamarkan (I-02), audit (R-02).
 */
#[Group('stride')]
class BillingTest extends TestCase
{
    use RefreshDatabase;

    private StudyProgram $ti;

    private StudyProgram $si;

    private AcademicPeriod $period;

    private User $keu;

    private User $mhs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $this->si = StudyProgram::where('code', 'SI')->firstOrFail();
        $this->period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
        $this->keu = User::where('username', 'stafkeuangan')->firstOrFail();
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function akun(Role $role, ?StudyProgram $prodi, string $username): User
    {
        return User::factory()->create(['role' => $role, 'username' => $username, 'study_program_id' => $prodi?->id]);
    }

    /** Tarif TI: 2 komponen, total 5.000.000. */
    private function tarif(?StudyProgram $prodi = null, ?AcademicPeriod $period = null): void
    {
        $this->masuk($this->keu);
        $this->putJson('/api/v1/billing/rates', [
            'studyProgramId' => ($prodi ?? $this->ti)->id, 'periodId' => ($period ?? $this->period)->id,
            'items' => [['name' => 'SPP', 'amount' => 4000000], ['name' => 'Praktikum', 'amount' => 1000000]],
        ])->assertOk();
    }

    /** Tarif, buat, dan terbitkan tagihan TI; mengembalikan tagihan milik $this->mhs. */
    private function terbitkan(): Invoice
    {
        $this->tarif();
        $body = ['studyProgramId' => $this->ti->id, 'periodId' => $this->period->id];
        $this->postJson('/api/v1/billing/invoices/generate', $body)->assertStatus(201);
        $this->postJson('/api/v1/billing/invoices/issue', $body)->assertOk();

        return Invoice::where('student_id', $this->mhs->id)->firstOrFail();
    }

    private function bayar(Invoice $i, int $amount, string $ref = 'TRF-001')
    {
        return $this->postJson("/api/v1/billing/invoices/{$i->id}/payments", [
            'amount' => $amount, 'paidAt' => now(config('academic.timezone'))->toDateString(), 'method' => 'transfer', 'reference' => $ref,
        ]);
    }

    // ---- Hak akses (E-01) ----

    public function test_tagihan_butuh_login(): void
    {
        foreach (['rates', 'invoices', 'waivers', 'mine', 'status', 'summary'] as $p) {
            $this->getJson("/api/v1/billing/{$p}")->assertStatus(401);
        }
        $this->putJson('/api/v1/billing/rates', [])->assertStatus(401);
        $this->postJson('/api/v1/billing/invoices/generate', [])->assertStatus(401);
        $this->postJson('/api/v1/billing/payments/x/reverse', [])->assertStatus(401);
    }

    public static function aksesProvider(): array
    {
        // peran => [rates, invoices, mine, status, summary] (200 atau 403)
        return [
            'admin' => ['admin', 403, 403, 403, 403, 403],
            'staf_akademik' => ['stafakademik', 403, 403, 403, 200, 403],
            'staf_prodi' => ['stafprodi', 403, 403, 403, 200, 403],
            'dosen' => ['dosen01', 403, 403, 403, 403, 403],
            'mahasiswa' => ['mahasiswa01', 403, 403, 200, 403, 403],
            'pimpinan' => ['pimpinan', 403, 403, 403, 403, 200],
            'staf_keuangan' => ['stafkeuangan', 200, 200, 403, 403, 200],
        ];
    }

    #[DataProvider('aksesProvider')]
    public function test_matriks_akses_per_peran(string $username, int $rates, int $invoices, int $mine, int $status, int $summary): void
    {
        $this->masuk($username);
        $this->getJson('/api/v1/billing/rates')->assertStatus($rates);
        $this->getJson('/api/v1/billing/invoices')->assertStatus($invoices);
        $this->getJson('/api/v1/billing/mine')->assertStatus($mine);
        $this->getJson('/api/v1/billing/status')->assertStatus($status);
        $this->getJson('/api/v1/billing/summary')->assertStatus($summary);
    }

    public function test_hanya_staf_keuangan_boleh_menulis(): void
    {
        $body = ['studyProgramId' => $this->ti->id, 'periodId' => $this->period->id];
        foreach (['admin', 'stafakademik', 'stafprodi', 'dosen01', 'mahasiswa01', 'pimpinan'] as $u) {
            $this->masuk($u);
            $this->putJson('/api/v1/billing/rates', $body + ['items' => [['name' => 'SPP', 'amount' => 1000]]])->assertStatus(403);
            $this->postJson('/api/v1/billing/invoices/generate', $body)->assertStatus(403);
            $this->postJson('/api/v1/billing/invoices/issue', $body)->assertStatus(403);
            $this->postJson('/api/v1/billing/waivers', ['studentId' => $this->mhs->id, 'periodId' => $this->period->id, 'reason' => 'alasan sah'])->assertStatus(403);
        }
        $this->assertSame(0, Invoice::count());
        $this->assertSame(0, BillingWaiver::count());
    }

    // ---- Tarif dan tagihan ----

    public function test_tarif_divalidasi(): void
    {
        $this->masuk($this->keu);
        $base = ['studyProgramId' => $this->ti->id, 'periodId' => $this->period->id];
        $this->putJson('/api/v1/billing/rates', $base + ['items' => []])->assertStatus(422);
        $this->putJson('/api/v1/billing/rates', $base + ['items' => [['name' => 'SPP', 'amount' => 0]]])->assertStatus(422);
        $this->putJson('/api/v1/billing/rates', $base + ['items' => [['name' => 'SPP', 'amount' => -5]]])->assertStatus(422);
        $this->putJson('/api/v1/billing/rates', $base + ['items' => [['name' => 'SPP', 'amount' => 1.5]]])->assertStatus(422);
        $this->putJson('/api/v1/billing/rates', $base + ['items' => [['name' => 'SPP', 'amount' => 2000000000]]])->assertStatus(422);
        $this->putJson('/api/v1/billing/rates', $base + ['items' => [['name' => 'SPP', 'amount' => 10], ['name' => 'spp', 'amount' => 20]]])->assertStatus(422);
        $this->putJson('/api/v1/billing/rates', ['studyProgramId' => 'x', 'periodId' => 'y', 'items' => [['name' => 'SPP', 'amount' => 10]]])->assertStatus(422);
    }

    public function test_buat_dan_terbitkan_tagihan_menyalin_komponen_dan_total(): void
    {
        $inv = $this->terbitkan();
        $this->assertSame(Invoice::TERBIT, $inv->status);
        $this->assertSame(5000000, $inv->total);
        $this->assertSame(2, $inv->items()->count());
        // Hanya mahasiswa prodi TI yang mendapat tagihan.
        $this->assertSame(0, Invoice::whereIn('student_id', User::where('study_program_id', $this->si->id)->select('id'))->count());
    }

    public function test_buat_ulang_tidak_menggandakan_dan_tarif_baru_tidak_mengubah_tagihan_lama(): void
    {
        $inv = $this->terbitkan();
        $body = ['studyProgramId' => $this->ti->id, 'periodId' => $this->period->id];
        $this->postJson('/api/v1/billing/invoices/generate', $body)->assertStatus(201)->assertJsonPath('data.created', 0);
        $this->putJson('/api/v1/billing/rates', $body + ['items' => [['name' => 'SPP', 'amount' => 9000000]]])->assertOk();
        $this->assertSame(5000000, $inv->fresh()->total);
        $this->assertSame(1, Invoice::where('student_id', $this->mhs->id)->count());
    }

    public function test_buat_tanpa_tarif_ditolak(): void
    {
        $this->masuk($this->keu);
        $this->postJson('/api/v1/billing/invoices/generate', ['studyProgramId' => $this->ti->id, 'periodId' => $this->period->id])->assertStatus(422);
    }

    public function test_satu_tagihan_aktif_per_mahasiswa_per_periode_di_basis_data(): void
    {
        $inv = $this->terbitkan();
        $this->expectException(QueryException::class);
        Invoice::create(['student_id' => $inv->student_id, 'period_id' => $inv->period_id, 'status' => Invoice::DRAF, 'total' => 1000]);
    }

    public function test_periode_selesai_tidak_bisa_diubah(): void
    {
        $this->period->update(['status' => 'selesai']);
        $this->masuk($this->keu);
        $this->putJson('/api/v1/billing/rates', ['studyProgramId' => $this->ti->id, 'periodId' => $this->period->id, 'items' => [['name' => 'SPP', 'amount' => 1000]]])
            ->assertStatus(409)->assertJsonPath('error.type', 'period_closed');
    }

    // ---- Pembayaran ----

    public function test_pembayaran_sebagian_lalu_lunas_dihitung_server(): void
    {
        $inv = $this->terbitkan();
        $this->bayar($inv, 2000000, 'TRF-1')->assertStatus(201)->assertJsonPath('data.state', 'sebagian')->assertJsonPath('data.remaining', 3000000);
        $this->bayar($inv, 3000000, 'TRF-2')->assertStatus(201)->assertJsonPath('data.state', 'lunas')->assertJsonPath('data.remaining', 0);

        // Mahasiswa menerima notifikasi tagihan terbit dan tiap pembayaran, lengkap dengan sisa.
        $judul = UserNotification::where('user_id', $this->mhs->id)->where('kind', 'tagihan')->orderBy('id')->pluck('title')->all();
        $this->assertSame(['Tagihan baru terbit', 'Pembayaran tercatat', 'Pembayaran tercatat'], $judul);
        $this->assertStringContainsString('Sisa tagihan Rp3.000.000', UserNotification::where('user_id', $this->mhs->id)->where('title', 'Pembayaran tercatat')->orderBy('id')->value('body'));
        $this->assertStringContainsString('lunas', UserNotification::where('user_id', $this->mhs->id)->orderByDesc('id')->value('body'));
    }

    public function test_pembayaran_melebihi_sisa_atau_tidak_valid_ditolak(): void
    {
        $inv = $this->terbitkan();
        $this->bayar($inv, 5000001)->assertStatus(422)->assertJsonValidationErrors(['amount'], 'error.details');
        $this->bayar($inv, 0)->assertStatus(422);
        $this->bayar($inv, -1000)->assertStatus(422);
        $this->postJson("/api/v1/billing/invoices/{$inv->id}/payments", ['amount' => 1000, 'paidAt' => now(config('academic.timezone'))->addDays(2)->toDateString(), 'method' => 'transfer', 'reference' => 'TRF-X'])->assertStatus(422);
        $this->postJson("/api/v1/billing/invoices/{$inv->id}/payments", ['amount' => 1000, 'paidAt' => now(config('academic.timezone'))->toDateString(), 'method' => 'kripto', 'reference' => 'TRF-X'])->assertStatus(422);
        $this->postJson("/api/v1/billing/invoices/{$inv->id}/payments", ['amount' => 1000, 'paidAt' => now(config('academic.timezone'))->toDateString(), 'method' => 'tunai', 'reference' => '  '])->assertStatus(422);
        $this->assertSame(0, Payment::count());
    }

    public function test_pembayaran_hanya_untuk_tagihan_terbit(): void
    {
        $this->tarif();
        $this->postJson('/api/v1/billing/invoices/generate', ['studyProgramId' => $this->ti->id, 'periodId' => $this->period->id])->assertStatus(201);
        $draf = Invoice::where('student_id', $this->mhs->id)->firstOrFail();
        $this->bayar($draf, 1000)->assertStatus(409)->assertJsonPath('error.type', 'invalid_status');
    }

    public function test_nomor_bukti_ganda_ditolak(): void
    {
        $inv = $this->terbitkan();
        $this->bayar($inv, 1000, 'TRF-DUP')->assertStatus(201);
        $this->bayar($inv, 1000, 'TRF-DUP')->assertStatus(409)->assertJsonPath('error.type', 'duplicate_reference');
        $this->assertSame(1, Payment::count());
    }

    public function test_pembalikan_mengembalikan_sisa_dan_hanya_sekali(): void
    {
        $inv = $this->terbitkan();
        $this->bayar($inv, 5000000, 'TRF-1')->assertStatus(201)->assertJsonPath('data.state', 'lunas');
        $pay = Payment::where('kind', 'bayar')->firstOrFail();

        $this->postJson("/api/v1/billing/payments/{$pay->id}/reverse", ['reason' => 'x'])->assertStatus(422);
        $this->postJson("/api/v1/billing/payments/{$pay->id}/reverse", ['reason' => 'salah catat'])->assertOk()
            ->assertJsonPath('data.state', 'belum_bayar')->assertJsonPath('data.remaining', 5000000);
        $this->postJson("/api/v1/billing/payments/{$pay->id}/reverse", ['reason' => 'salah catat lagi'])->assertStatus(409)->assertJsonPath('error.type', 'already_reversed');

        // Pembayaran asal tetap ada; pembalikan tidak bisa dibalik.
        $this->assertSame(2, Payment::count());
        $rev = Payment::where('kind', 'pembalikan')->firstOrFail();
        $this->postJson("/api/v1/billing/payments/{$rev->id}/reverse", ['reason' => 'coba balik'])->assertStatus(409);
    }

    public function test_pembayaran_tidak_bisa_diubah_atau_dihapus_lewat_api(): void
    {
        $inv = $this->terbitkan();
        $this->bayar($inv, 1000, 'TRF-1')->assertStatus(201);
        $pay = Payment::firstOrFail();
        $this->putJson("/api/v1/billing/payments/{$pay->id}", ['amount' => 1])->assertStatus(404);
        $this->patchJson("/api/v1/billing/payments/{$pay->id}", ['amount' => 1])->assertStatus(404);
        $this->deleteJson("/api/v1/billing/payments/{$pay->id}")->assertStatus(404);
        $this->assertSame(1000, $pay->fresh()->amount);
    }

    public function test_basis_data_menolak_pembalikan_tanpa_penunjuk_dan_nominal_nol(): void
    {
        $inv = $this->terbitkan();
        try {
            DB::table('payments')->insert(['id' => (string) Str::ulid(), 'invoice_id' => $inv->id, 'kind' => 'pembalikan', 'amount' => 10,
                'paid_at' => now()->toDateString(), 'method' => 'tunai', 'reference' => 'R1']);
            $this->fail('Pembalikan tanpa penunjuk seharusnya ditolak.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
        $this->expectException(QueryException::class);
        DB::table('payments')->insert(['id' => (string) Str::ulid(), 'invoice_id' => $inv->id, 'kind' => 'bayar', 'amount' => 0,
            'paid_at' => now()->toDateString(), 'method' => 'tunai', 'reference' => 'R2']);
    }

    // ---- Pembatalan ----

    public function test_batal_tagihan_butuh_alasan_dan_tanpa_pembayaran(): void
    {
        $inv = $this->terbitkan();
        $this->postJson("/api/v1/billing/invoices/{$inv->id}/cancel", [])->assertStatus(422);
        $this->bayar($inv, 1000, 'TRF-1')->assertStatus(201);
        $this->postJson("/api/v1/billing/invoices/{$inv->id}/cancel", ['reason' => 'salah tarif'])->assertStatus(409)->assertJsonPath('error.type', 'has_payments');

        $pay = Payment::firstOrFail();
        $this->postJson("/api/v1/billing/payments/{$pay->id}/reverse", ['reason' => 'salah catat'])->assertOk();
        $this->postJson("/api/v1/billing/invoices/{$inv->id}/cancel", ['reason' => 'salah tarif'])->assertOk()->assertJsonPath('data.status', 'dibatalkan');
        $this->postJson("/api/v1/billing/invoices/{$inv->id}/cancel", ['reason' => 'salah tarif'])->assertStatus(409);
        $this->bayar($inv, 1000, 'TRF-9')->assertStatus(409);
    }

    public function test_tagihan_dibatalkan_boleh_dibuat_ulang(): void
    {
        $inv = $this->terbitkan();
        $this->postJson("/api/v1/billing/invoices/{$inv->id}/cancel", ['reason' => 'salah tarif'])->assertOk();
        $this->postJson('/api/v1/billing/invoices/generate', ['studyProgramId' => $this->ti->id, 'periodId' => $this->period->id])
            ->assertStatus(201)->assertJsonPath('data.created', 1);
        $this->assertSame(2, Invoice::where('student_id', $this->mhs->id)->count());
    }

    // ---- Kepemilikan dan cakupan (I-01) ----

    public function test_mahasiswa_hanya_melihat_tagihan_terbit_miliknya(): void
    {
        $inv = $this->terbitkan();
        $lain = $this->akun(Role::Mahasiswa, $this->ti, 'mhs-lain');
        $this->masuk($this->keu);
        $this->postJson('/api/v1/billing/invoices/generate', ['studyProgramId' => $this->ti->id, 'periodId' => $this->period->id])->assertStatus(201);
        $this->postJson('/api/v1/billing/invoices/issue', ['studyProgramId' => $this->ti->id, 'periodId' => $this->period->id])->assertOk();
        $this->bayar($inv, 1000, 'TRF-A')->assertStatus(201);

        $this->masuk($this->mhs);
        $res = $this->getJson('/api/v1/billing/mine')->assertOk();
        $this->assertCount(1, $res->json('data'));
        $this->assertSame($inv->id, $res->json('data.0.id'));
        $this->assertSame(4999000 + 0, $res->json('data.0.remaining') + 1000 - 1000);

        $json = $res->getContent();
        foreach (['recorded_by', 'recordedBy', 'student_id', $lain->id, 'password', 'cancelReason'] as $banned) {
            $this->assertStringNotContainsString($banned, $json);
        }

        // Mahasiswa tidak bisa membuka detail tagihan (rute staf keuangan).
        $this->getJson("/api/v1/billing/invoices/{$inv->id}")->assertStatus(403);
    }

    public function test_draf_tidak_tampil_untuk_mahasiswa(): void
    {
        $this->tarif();
        $this->postJson('/api/v1/billing/invoices/generate', ['studyProgramId' => $this->ti->id, 'periodId' => $this->period->id])->assertStatus(201);
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/billing/mine')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_status_staf_prodi_hanya_prodi_sendiri_dan_tanpa_nominal(): void
    {
        $inv = $this->terbitkan();
        $this->bayar($inv, 5000000, 'TRF-1')->assertStatus(201);
        $this->masuk('stafprodi');
        $prodiStaf = User::where('username', 'stafprodi')->firstOrFail()->study_program_id;

        $res = $this->getJson('/api/v1/billing/status')->assertOk();
        foreach ($res->json('data') as $row) {
            $this->assertSame($prodiStaf, $row['studyProgramId']);
            $this->assertArrayNotHasKey('total', $row);
            $this->assertArrayNotHasKey('paid', $row);
            $this->assertArrayNotHasKey('amount', $row);
        }
        $lain = StudyProgram::where('id', '!=', $prodiStaf)->firstOrFail();
        $this->getJson('/api/v1/billing/status?studyProgramId='.$lain->id)->assertStatus(404);
    }

    public function test_status_lunas_atau_belum_untuk_staf_akademik(): void
    {
        $inv = $this->terbitkan();
        $this->masuk('stafakademik');
        $this->getJson('/api/v1/billing/status?studyProgramId='.$this->ti->id)->assertOk()->assertJsonPath('data.0.settled', false);
        $this->masuk($this->keu);
        $this->bayar($inv, 5000000, 'TRF-1')->assertStatus(201);
        $this->masuk('stafakademik');
        $res = $this->getJson('/api/v1/billing/status?studyProgramId='.$this->ti->id)->assertOk();
        $this->assertTrue($res->json('data.0.settled'));
        $this->assertStringNotContainsString('5000000', $res->getContent());
    }

    // ---- Blokir dan dispensasi KRS ----

    private function siapKrs(): ClassOffering
    {
        AdvisorAssignment::firstOrCreate(['student_id' => $this->mhs->id], ['lecturer_id' => User::where('username', 'dosen01')->value('id')]);
        $mk = Course::create(['code' => 'TI900', 'name' => 'MK', 'credits' => 3, 'study_program_id' => $this->ti->id]);

        return ClassOffering::create([
            'course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => User::where('username', 'dosen01')->value('id'),
            'study_program_id' => $this->ti->id, 'name' => 'A', 'quota' => 40,
        ]);
    }

    public function test_krs_tanpa_tagihan_tidak_diblokir(): void
    {
        $kelas = $this->siapKrs();
        $this->masuk($this->mhs);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => [$kelas->id]])->assertOk();
        $this->postJson('/api/v1/krs/mine/submit')->assertOk();
    }

    public function test_krs_diblokir_selama_tagihan_belum_lunas_dan_lolos_saat_lunas(): void
    {
        $kelas = $this->siapKrs();
        $inv = $this->terbitkan();

        $this->masuk($this->mhs);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => [$kelas->id]])->assertOk();
        $this->getJson('/api/v1/krs/mine')->assertOk()->assertJsonPath('data.billingBlocked', true);
        $this->postJson('/api/v1/krs/mine/submit')->assertStatus(409)->assertJsonPath('error.type', 'billing_unpaid');

        $this->masuk($this->keu);
        $this->bayar($inv, 2000000, 'TRF-1')->assertStatus(201);
        $this->masuk($this->mhs);
        $this->postJson('/api/v1/krs/mine/submit')->assertStatus(409)->assertJsonPath('error.type', 'billing_unpaid');

        $this->masuk($this->keu);
        $this->bayar($inv, 3000000, 'TRF-2')->assertStatus(201);
        $this->masuk($this->mhs);
        $this->postJson('/api/v1/krs/mine/submit')->assertOk();
    }

    public function test_dispensasi_membuka_blokir_dan_pencabutan_menutupnya(): void
    {
        $kelas = $this->siapKrs();
        $this->terbitkan();

        $res = $this->postJson('/api/v1/billing/waivers', ['studentId' => $this->mhs->id, 'periodId' => $this->period->id, 'reason' => 'beasiswa menunggu'])->assertStatus(201);
        $this->postJson('/api/v1/billing/waivers', ['studentId' => $this->mhs->id, 'periodId' => $this->period->id, 'reason' => 'beasiswa menunggu'])->assertStatus(409)->assertJsonPath('error.type', 'waiver_exists');

        $this->masuk($this->mhs);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => [$kelas->id]])->assertOk();
        $this->getJson('/api/v1/krs/mine')->assertJsonPath('data.billingBlocked', false);

        $this->masuk($this->keu);
        $this->deleteJson('/api/v1/billing/waivers/'.$res->json('data.id'))->assertOk();
        $this->masuk($this->mhs);
        $this->postJson('/api/v1/krs/mine/submit')->assertStatus(409)->assertJsonPath('error.type', 'billing_unpaid');
    }

    public function test_dispensasi_divalidasi(): void
    {
        $this->masuk($this->keu);
        $dosen = User::where('username', 'dosen01')->firstOrFail();
        $ok = ['studentId' => $this->mhs->id, 'periodId' => $this->period->id, 'reason' => 'alasan sah'];
        $this->postJson('/api/v1/billing/waivers', ['reason' => 'abc'] + $ok)->assertStatus(422);
        $this->postJson('/api/v1/billing/waivers', ['studentId' => $dosen->id] + $ok)->assertStatus(422);
        $this->postJson('/api/v1/billing/waivers', ['studentId' => 'bukan-ulid'] + $ok)->assertStatus(422);
        $this->assertSame(0, BillingWaiver::count());
    }

    // ---- Ringkasan (I-02) ----

    public function test_ringkasan_pimpinan_menyamarkan_kelompok_kecil(): void
    {
        $inv = $this->terbitkan();
        $this->bayar($inv, 5000000, 'TRF-1')->assertStatus(201);

        $this->masuk($this->keu);
        $full = collect($this->getJson('/api/v1/billing/summary')->assertOk()->json('data.programs'))->firstWhere('studyProgramCode', 'TI');
        $this->assertFalse($full['suppressed']);
        $this->assertSame(5000000, $full['paid']);

        $this->masuk('pimpinan');
        $row = collect($this->getJson('/api/v1/billing/summary')->assertOk()->json('data.programs'))->firstWhere('studyProgramCode', 'TI');
        $this->assertTrue($row['suppressed']);
        $this->assertNull($row['paid']);
        $this->assertNull($row['billed']);
    }

    // ---- Audit (R-02) ----

    public function test_semua_aksi_tagihan_diaudit_tanpa_data_sensitif(): void
    {
        $inv = $this->terbitkan();
        $this->bayar($inv, 1000, 'TRF-1')->assertStatus(201);
        $pay = Payment::firstOrFail();
        $this->postJson("/api/v1/billing/payments/{$pay->id}/reverse", ['reason' => 'salah catat'])->assertOk();
        $this->postJson("/api/v1/billing/invoices/{$inv->id}/cancel", ['reason' => 'salah tarif'])->assertOk();
        $w = $this->postJson('/api/v1/billing/waivers', ['studentId' => $this->mhs->id, 'periodId' => $this->period->id, 'reason' => 'beasiswa'])->assertStatus(201);
        $this->deleteJson('/api/v1/billing/waivers/'.$w->json('data.id'))->assertOk();

        foreach (['billing.rates.save', 'billing.invoice.generate', 'billing.invoice.issue', 'billing.payment.record', 'billing.payment.reverse',
            'billing.invoice.cancel', 'billing.waiver.grant', 'billing.waiver.revoke'] as $action) {
            $this->assertTrue(AuditLog::where('action', $action)->where('user_id', $this->keu->id)->exists(), "Audit {$action} hilang.");
        }
        $this->assertStringNotContainsString('password', json_encode(AuditLog::where('action', 'like', 'billing.%')->get()->toArray()));
    }

    public function test_kegagalan_tidak_meninggalkan_audit_atau_pembayaran(): void
    {
        $inv = $this->terbitkan();
        $before = AuditLog::count();
        $this->bayar($inv, 9999999999, 'TRF-1')->assertStatus(422);
        $this->assertSame($before, AuditLog::count());
        $this->assertSame(0, Payment::count());
    }
}
