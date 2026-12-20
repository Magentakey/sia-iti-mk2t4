<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\ActivityEvidence;
use App\Models\ClassForumPost;
use App\Models\ExamSession;
use App\Models\LetterRequest;
use App\Models\PaymentProof;
use App\Models\StudentActivity;
use App\Models\StudentProfile;
use App\Models\StudentStatusRequest;
use App\Models\SupportActivity;
use App\Models\User;
use App\Models\UserNotification;
use Database\Seeders\DemoAntreanSeeder;
use Database\Seeders\DemoKelasSeeder;
use Database\Seeders\DemoRamaiSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Menjaga data demo antrean (DemoAntreanSeeder, v1.79.0) lengkap, konsisten, dan aman dijalankan ulang. */
class DemoAntreanSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();
        $this->seed(MasterDataSeeder::class);
        $this->seed(DemoSeeder::class);
        $this->seed(DemoRamaiSeeder::class);
        $this->seed(DemoKelasSeeder::class);
        $this->seed(DemoAntreanSeeder::class);
    }

    private function id(string $username): string
    {
        return User::where('username', $username)->value('id');
    }

    private function counts(): array
    {
        return [
            StudentActivity::count(), ActivityEvidence::count(), LetterRequest::count(), StudentStatusRequest::count(),
            ClassForumPost::count(), ExamSession::count(), StudentProfile::count(), SupportActivity::count(),
            PaymentProof::count(), UserNotification::count(),
        ];
    }

    public function test_dijalankan_ulang_tidak_menggandakan_data(): void
    {
        $sebelum = $this->counts();

        $this->seed(DemoAntreanSeeder::class);

        $this->assertSame($sebelum, $this->counts());
        $this->assertNotContains(0, $sebelum);
    }

    public function test_antrean_skkm_staf_pka_dan_dosen_terisi(): void
    {
        $this->assertGreaterThanOrEqual(3, StudentActivity::where('status', 'diajukan')->whereNull('lecturer_id')->count());
        $this->assertGreaterThanOrEqual(1, StudentActivity::where('status', 'diajukan')->where('lecturer_status', 'dikonfirmasi')->count());
        $this->assertGreaterThanOrEqual(2, StudentActivity::where('lecturer_id', $this->id('dosen01'))->where('lecturer_status', 'menunggu')->count());
        $this->assertGreaterThanOrEqual(1, StudentActivity::where('lecturer_id', $this->id('dosen03'))->where('lecturer_status', 'menunggu')->count());
        $this->assertGreaterThanOrEqual(1, StudentActivity::where('status', 'ditolak')->whereNotNull('note')->count());
        $this->assertSame(1, StudentActivity::where('title', 'Panitia Dies Natalis ITI')->firstOrFail()->evidences()->count());
    }

    public function test_aktivitas_disetujui_bernilai_poin_dan_yang_menunggu_nol(): void
    {
        $this->assertSame(0, StudentActivity::where('status', '!=', 'disetujui')->where('points', '>', 0)->count());
        $this->assertSame(0, StudentActivity::where('status', 'disetujui')->where('points', 0)->count());
    }

    public function test_surat_cuti_dan_kegiatan_pendukung_ada_di_tiap_status(): void
    {
        $this->assertGreaterThanOrEqual(3, LetterRequest::where('status', 'diproses')->count());
        $this->assertSame(1, StudentStatusRequest::where('status', 'diajukan')->count());
        $this->assertSame(2, StudentStatusRequest::where('status', 'disetujui_dosen')->count());
        $this->assertGreaterThanOrEqual(1, SupportActivity::where('status', 'diajukan')->count());
        $this->assertSame(1, SupportActivity::where('supervisor_id', $this->id('dosen01'))->where('status', 'disetujui')->count());
    }

    public function test_jadwal_ujian_mengikuti_pertemuan_uts_dan_uas(): void
    {
        $kelas = fn (string $operator) => DB::table('class_meetings as m')->join('class_offerings as c', 'c.id', '=', 'm.class_id')
            ->where('c.period_id', AcademicPeriod::where('status', 'aktif')->value('id'))->whereNotNull('c.lecturer_id')->where('m.number', $operator, 8)->distinct()->count('m.class_id');

        $this->assertGreaterThanOrEqual(10, ExamSession::where('kind', 'uts')->count());
        $this->assertSame($kelas('>'), ExamSession::where('kind', 'uas')->count());
        $this->assertSame(0, ExamSession::whereColumn('start_minute', '>=', 'end_minute')->count());
    }

    public function test_setiap_akun_demo_punya_notifikasi_dan_bukti_transfer_menunggu_ada(): void
    {
        foreach (['stafpka', 'dosen01', 'dosen03', 'stafakademik', 'stafprodi', 'stafkeuangan', 'dekan', 'pimpinan', 'admin'] as $akun) {
            $this->assertGreaterThan(0, UserNotification::where('user_id', $this->id($akun))->count(), $akun);
        }
        $this->assertGreaterThanOrEqual(1, PaymentProof::where('status', PaymentProof::MENUNGGU)->count());
    }

    public function test_biodata_sebagian_menunggu_validasi(): void
    {
        $this->assertSame(3, StudentProfile::whereNotNull('validated_at')->count());
        $this->assertGreaterThanOrEqual(5, StudentProfile::whereNull('validated_at')->count());
    }
}
