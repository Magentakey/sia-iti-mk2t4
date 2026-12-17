<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\Announcement;
use App\Models\BillingWaiver;
use App\Models\ClassAssignment;
use App\Models\ClassMaterial;
use App\Models\ClassOffering;
use App\Models\Invoice;
use App\Models\Krs;
use App\Models\User;
use App\Models\UserNotification;
use Database\Seeders\DemoRamaiSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Menjaga data demo ramai (DemoRamaiSeeder) tetap konsisten dengan aturan kursi, tagihan, dan materi. */
class DemoRamaiSeederTest extends TestCase
{
    use RefreshDatabase;

    private function ramai()
    {
        return User::where(fn ($q) => $q->where('username', 'like', 'mhsti%')->orWhere('username', 'like', 'mhssi%'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->seed(MasterDataSeeder::class);
        $this->seed(DemoSeeder::class);
        $this->seed(DemoRamaiSeeder::class);
    }

    private function periode(): AcademicPeriod
    {
        return AcademicPeriod::where('status', 'aktif')->firstOrFail();
    }

    public function test_seeder_idempoten_dan_jumlah_akun_sesuai(): void
    {
        $hitung = fn () => [
            User::count(), Krs::count(), Invoice::count(), ClassMaterial::count(), ClassAssignment::count(), UserNotification::count(), Announcement::count(),
            DB::table('krs_items')->count(), DB::table('payments')->count(),
        ];
        $sebelum = $hitung();
        $this->seed(DemoRamaiSeeder::class);

        $this->assertSame($sebelum, $hitung());
        $this->assertSame(DemoRamaiSeeder::TI_COUNT + DemoRamaiSeeder::SI_COUNT, $this->ramai()->count());
        $this->assertSame(DemoRamaiSeeder::INACTIVE_TI, $this->ramai()->where('status', 'nonaktif')->count());
        $this->assertSame(0, Krs::whereIn('student_id', $this->ramai()->where('status', 'nonaktif')->pluck('id'))->count());
    }

    public function test_semua_status_krs_muncul_dan_kursi_konsisten_dengan_kuota(): void
    {
        $ids = $this->ramai()->pluck('id');
        $status = Krs::whereIn('student_id', $ids)->pluck('status')->unique()->sort()->values()->all();
        $this->assertSame(collect(Krs::STATUSES)->sort()->values()->all(), $status);

        foreach (ClassOffering::where('period_id', $this->periode()->id)->get() as $kelas) {
            $menahan = DB::table('krs_items as i')->join('krs as k', 'k.id', '=', 'i.krs_id')
                ->where('i.class_id', $kelas->id)->whereIn('k.status', Krs::HOLDING)->count();
            $this->assertSame($menahan, (int) $kelas->filled, "kursi kelas {$kelas->id}");
            $this->assertLessThanOrEqual($kelas->quota, $menahan, "kuota kelas {$kelas->id}");
        }
        // Banyak mahasiswa di tiap kelas yang dipilih: minimal satu kelas berisi sepuluh peserta atau lebih.
        $this->assertGreaterThanOrEqual(10, (int) ClassOffering::where('period_id', $this->periode()->id)->max('filled'));
    }

    public function test_krs_hanya_berisi_kelas_prodi_mahasiswa_dan_satu_kelas_per_mata_kuliah(): void
    {
        $rows = DB::table('krs as k')->join('krs_items as i', 'i.krs_id', '=', 'k.id')->join('class_offerings as c', 'c.id', '=', 'i.class_id')
            ->join('users as u', 'u.id', '=', 'k.student_id')->whereIn('k.student_id', $this->ramai()->pluck('id'))
            ->get(['k.student_id', 'c.course_id', 'c.study_program_id', 'u.study_program_id as prodi']);

        $this->assertNotEmpty($rows);
        foreach ($rows as $r) {
            $this->assertSame($r->prodi, $r->study_program_id);
        }
        $this->assertSame($rows->count(), $rows->unique(fn ($r) => $r->student_id.'|'.$r->course_id)->count());
    }

    public function test_tagihan_beragam_dan_satu_tagihan_aktif_per_mahasiswa(): void
    {
        $ids = $this->ramai()->pluck('id');
        $invoices = Invoice::whereIn('student_id', $ids)->get();
        $this->assertTrue($invoices->contains('status', 'draf'));
        $this->assertTrue($invoices->contains('status', Invoice::TERBIT));
        $this->assertSame($invoices->count(), $invoices->unique(fn ($i) => $i->student_id.'|'.$i->period_id)->count());

        $dibayar = DB::table('payments')->whereIn('invoice_id', $invoices->pluck('id'))->where('kind', 'bayar')->groupBy('invoice_id')->selectRaw('invoice_id, SUM(amount) as paid')->pluck('paid', 'invoice_id');
        $lunas = $invoices->filter(fn ($i) => (int) ($dibayar[$i->id] ?? 0) === (int) $i->total && $i->total > 0)->count();
        $sebagian = $invoices->filter(fn ($i) => ($dibayar[$i->id] ?? 0) > 0 && (int) $dibayar[$i->id] < (int) $i->total)->count();
        $belum = $invoices->filter(fn ($i) => $i->status === Invoice::TERBIT && ! isset($dibayar[$i->id]))->count();
        $this->assertGreaterThan(0, $lunas);
        $this->assertGreaterThan(0, $sebagian);
        $this->assertGreaterThan(0, $belum);
        $this->assertGreaterThan(0, BillingWaiver::whereIn('student_id', $ids)->count());
    }

    public function test_setiap_kelas_aktif_punya_materi_dan_tugas_dan_mahasiswa_melihatnya(): void
    {
        foreach (ClassOffering::where('period_id', $this->periode()->id)->whereNotNull('lecturer_id')->whereHas('schedules')->get() as $kelas) {
            $this->assertTrue(ClassMaterial::where('class_id', $kelas->id)->where('kind', 'materi')->exists(), "materi {$kelas->id}");
            $this->assertTrue(ClassAssignment::where('class_id', $kelas->id)->exists(), "tugas {$kelas->id}");
        }
        $this->assertGreaterThan(0, ClassMaterial::count());
        $this->assertSame(0, ClassMaterial::whereNull('meeting_id')->count() + ClassAssignment::whereNull('meeting_id')->count(), 'semua terikat pertemuan');
        $this->assertTrue(ClassAssignment::where('due_at', '<', now())->exists(), 'ada tugas lewat tenggat');
        $this->assertTrue(ClassAssignment::where('due_at', '>', now())->exists(), 'ada tugas yang belum lewat tenggat');

        $siswa = User::whereIn('id', Krs::where('status', Krs::DISETUJUI)->pluck('student_id'))->where('username', 'like', 'mhsti%')->firstOrFail();
        Sanctum::actingAs($siswa);
        $res = $this->getJson('/api/v1/materials/mine')->assertOk()->assertJsonPath('data.period.id', $this->periode()->id);
        $this->assertNotEmpty($res->json('data.items'));
    }

    public function test_pengumuman_notifikasi_dan_kegiatan_tersedia_untuk_banyak_peran(): void
    {
        $audiens = Announcement::pluck('audience')->unique()->all();
        foreach (['semua', 'mahasiswa', 'dosen', 'staf_prodi', 'staf_keuangan'] as $a) {
            $this->assertContains($a, $audiens);
        }
        $ids = $this->ramai()->where('status', 'aktif')->pluck('id');
        $this->assertGreaterThan(0, UserNotification::whereIn('user_id', $ids)->whereNull('read_at')->count());
        $this->assertGreaterThan(0, UserNotification::whereIn('user_id', $ids)->whereNotNull('read_at')->count());
        $this->assertTrue(DB::table('academic_events')->where('title', 'Wisuda')->exists());
    }

    public function test_tanpa_data_dasar_seeder_gagal_dengan_pesan_jelas(): void
    {
        DB::table('academic_periods')->update(['status' => 'selesai']);

        $this->expectException(\RuntimeException::class);
        $this->seed(DemoRamaiSeeder::class);
    }
}
