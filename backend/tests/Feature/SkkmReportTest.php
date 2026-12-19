<?php

namespace Tests\Feature;

use App\Models\AdvisorAssignment;
use App\Models\AuditLog;
use App\Models\SkkmKind;
use App\Models\SkkmRule;
use App\Models\StudentActivity;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Progres poin, rekap dan CSV Staf PKA, poin bimbingan Dosen PA, dan pengingat SKKM (v1.76.0). */
#[Group('stride')]
class SkkmReportTest extends TestCase
{
    use RefreshDatabase;

    private const YEAR = 2005;

    private User $m1;

    private User $m2;

    private User $m3;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        StudentActivity::query()->delete();
        $this->m1 = User::where('username', 'mahasiswa01')->firstOrFail();
        $this->m2 = $this->mahasiswa('mhs_b', '2005002');
        $this->m3 = $this->mahasiswa('mhs_c', '2005003');
        $this->m1->update(['entry_year' => self::YEAR]);
        $dosen = User::where('username', 'dosen01')->firstOrFail();
        foreach ([$this->m1, $this->m2, $this->m3] as $m) {
            AdvisorAssignment::create(['student_id' => $m->id, 'lecturer_id' => $dosen->id]);
        }
        SkkmRule::create(['entry_year' => self::YEAR, 'min_points' => 20]);
        // m1 memenuhi (25), m2 kurang 12 dengan satu pengajuan menunggu, m3 belum punya poin (kurang 20).
        $this->kegiatan($this->m1, 25, 'disetujui');
        $this->kegiatan($this->m2, 8, 'disetujui');
        $this->kegiatan($this->m2, 0, 'diajukan');
    }

    private function mahasiswa(string $username, string $nim, ?int $angkatan = self::YEAR): User
    {
        return User::factory()->create([
            'role' => 'mahasiswa', 'username' => $username, 'identity_number' => $nim, 'status' => 'aktif',
            'entry_year' => $angkatan, 'study_program_id' => $this->m1->study_program_id,
        ]);
    }

    private function masuk(string $username): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', $username)->firstOrFail());
    }

    private function kegiatan(User $mhs, int $poin, string $status, string $kategori = 'organisasi', array $extra = []): StudentActivity
    {
        return StudentActivity::create($extra + [
            'student_id' => $mhs->id, 'category' => $kategori, 'title' => 'Kegiatan '.uniqid(), 'level' => 'kampus', 'role_name' => 'Peserta',
            'activity_date' => now()->subMonth()->format('Y-m-d'), 'points' => $poin, 'status' => $status,
        ]);
    }

    private function rekap(string $query = ''): array
    {
        $res = $this->getJson('/api/v1/skkm/summary?entryYear='.self::YEAR.$query)->assertOk();

        return $res->json();
    }

    public function test_rekap_staf_pka_berurut_paling_kurang_dan_ringkasan(): void
    {
        $this->masuk('stafpka');
        $j = $this->rekap();
        $this->assertSame([$this->m3->id, $this->m2->id, $this->m1->id], array_column($j['data'], 'studentId'));
        $this->assertSame(['points' => 8, 'pending' => 1, 'minPoints' => 20, 'remaining' => 12, 'met' => false], collect($j['data'][1])->only(['points', 'pending', 'minPoints', 'remaining', 'met'])->all());
        $this->assertTrue($j['data'][2]['met']);
        $this->assertSame(['total' => 3, 'met' => 1, 'notMet' => 2, 'pending' => 1], $j['meta']['summary']);
    }

    public function test_filter_status_dan_cari_tidak_mengubah_ringkasan_status(): void
    {
        $this->masuk('stafpka');
        $j = $this->rekap('&status=memenuhi');
        $this->assertSame([$this->m1->id], array_column($j['data'], 'studentId'));
        $this->assertSame(3, $j['meta']['summary']['total']);
        $this->assertSame(1, $j['meta']['total']);

        $j = $this->rekap('&q='.$this->m2->identity_number);
        $this->assertSame([$this->m2->id], array_column($j['data'], 'studentId'));
        $this->getJson('/api/v1/skkm/summary?status=ngawur')->assertStatus(422);
    }

    public function test_ekspor_csv_berisi_angka_dan_tercatat_di_audit(): void
    {
        $this->masuk('stafpka');
        $res = $this->get('/api/v1/skkm/summary/export?entryYear='.self::YEAR)->assertOk();
        $csv = $res->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBFNIM;Nama;Prodi;Angkatan;Poin disetujui;Minimal poin;Kurang;Status;Pengajuan menunggu", $csv);
        $this->assertStringContainsString($this->m2->identity_number.';'.$this->m2->name, $csv);
        $this->assertStringContainsString(';8;20;12;Belum;1', $csv);
        $this->assertStringContainsString(';25;20;0;Memenuhi;0', $csv);
        $this->assertSame(1, AuditLog::where('action', 'skkm.export')->count());
    }

    public function test_hak_akses_rekap_staf_prodi_hanya_prodinya(): void
    {
        $this->masuk('stafprodi');
        $prodi = User::where('username', 'stafprodi')->value('study_program_id');
        $rows = $this->getJson('/api/v1/skkm/summary?perPage=100')->assertOk()->json('data');
        $this->assertNotEmpty($rows);
        foreach ($rows as $r) {
            $this->assertSame($prodi, User::whereKey($r['studentId'])->value('study_program_id'));
        }
        $this->masuk('stafakademik');
        $this->getJson('/api/v1/skkm/summary')->assertOk();

        foreach (['mahasiswa01', 'dosen01', 'admin', 'pimpinan', 'dekan', 'stafkeuangan'] as $u) {
            $this->masuk($u);
            $this->getJson('/api/v1/skkm/summary')->assertForbidden();
            $this->get('/api/v1/skkm/summary/export')->assertForbidden();
        }
    }

    public function test_progres_mahasiswa_sisa_persen_dan_perkiraan_menunggu_dibatasi_jenis(): void
    {
        SkkmKind::where('key', 'kepanitiaan')->update(['base_points' => 5, 'max_points' => 8]);
        $this->kegiatan($this->m2, 5, 'disetujui', 'kepanitiaan');
        $this->kegiatan($this->m2, 0, 'diajukan', 'kepanitiaan');
        $this->kegiatan($this->m2, 0, 'diajukan', 'kepanitiaan');
        $this->masuk('mhs_b');
        $d = $this->getJson('/api/v1/activities/mine')->assertOk()->json('data');
        $this->assertSame(13, $d['totalPoints']);
        $this->assertSame(7, $d['remainingPoints']);
        $this->assertSame(65, $d['percent']);
        $this->assertSame(3, $d['pendingCount']);
        // pengajuan organisasi (dasar 10, kampus x1) + dua kepanitiaan 10 dibatasi sisa 3.
        $this->assertSame(13, $d['pendingPoints']);

        $this->masuk('mhs_c');
        $d = $this->getJson('/api/v1/activities/mine')->json('data');
        $this->assertSame([0, 20, 0, 0], [$d['percent'], $d['remainingPoints'], $d['pendingCount'], $d['pendingPoints']]);
    }

    public function test_dosen_pa_melihat_poin_bimbingannya_saja(): void
    {
        $this->masuk('dosen01');
        $list = collect($this->getJson('/api/v1/advisory/students')->assertOk()->json('data'))->keyBy('studentId');
        $this->assertSame(['points' => 8, 'pending' => 1, 'minPoints' => 20, 'remaining' => 12, 'met' => false], $list[$this->m2->id]['skkm']);
        $this->assertSame(25, $this->getJson("/api/v1/advisory/students/{$this->m1->id}")->assertOk()->json('data.skkm.points'));

        // Dosen yang bukan PA mahasiswa itu tidak bisa membuka dan tidak mendapat poinnya.
        User::factory()->create(['role' => 'dosen', 'username' => 'dosen_x', 'status' => 'aktif']);
        $this->masuk('dosen_x');
        $this->assertNotContains($this->m1->id, array_column($this->getJson('/api/v1/advisory/students')->json('data'), 'studentId'));
        $this->getJson("/api/v1/advisory/students/{$this->m1->id}")->assertNotFound();
    }

    public function test_pengingat_mahasiswa_sekali_sebulan_dan_hanya_angkatan_lama_yang_kurang(): void
    {
        $baru = $this->mahasiswa('mhs_d', '2026004', now()->year);
        SkkmRule::create(['entry_year' => now()->year, 'min_points' => 20]);

        $this->artisan('skkm:remind')->assertSuccessful();
        $this->artisan('skkm:remind')->assertSuccessful();

        $key = 'skkm-low:'.now()->format('Y-m');
        $this->assertSame(1, UserNotification::where('user_id', $this->m2->id)->where('dedupe_key', $key)->count());
        $this->assertSame(1, UserNotification::where('user_id', $this->m3->id)->where('dedupe_key', $key)->count());
        $this->assertSame(0, UserNotification::where('user_id', $this->m1->id)->where('dedupe_key', $key)->count());
        $this->assertSame(0, UserNotification::where('user_id', $baru->id)->where('dedupe_key', $key)->count());
        $this->assertStringContainsString('kurang 12', UserNotification::where('user_id', $this->m2->id)->where('dedupe_key', $key)->value('body'));
    }

    public function test_pengingat_dosen_terkait_dan_staf_pka_hanya_yang_menunggu_lama(): void
    {
        $dosen = User::where('username', 'dosen01')->firstOrFail();
        $lama = $this->kegiatan($this->m3, 0, 'diajukan', 'lomba', ['lecturer_id' => $dosen->id, 'lecturer_status' => 'menunggu']);
        $baru = $this->kegiatan($this->m3, 0, 'diajukan', 'lomba', ['lecturer_id' => $dosen->id, 'lecturer_status' => 'menunggu']);
        DB::table('student_activities')->where('id', $lama->id)->update(['updated_at' => now()->subDays(8)]);

        $this->artisan('skkm:remind')->assertSuccessful();
        $this->artisan('skkm:remind')->assertSuccessful();

        $this->assertSame(1, UserNotification::where('user_id', $dosen->id)->where('dedupe_key', "skkm-lecturer:{$lama->id}")->count());
        $this->assertSame(0, UserNotification::where('user_id', $dosen->id)->where('dedupe_key', "skkm-lecturer:{$baru->id}")->count());
        $pka = User::where('username', 'stafpka')->firstOrFail();
        $n = UserNotification::where('user_id', $pka->id)->where('dedupe_key', 'skkm-pending:'.now()->format('o-\WW'))->get();
        $this->assertCount(1, $n);
        $this->assertStringStartsWith('1 pengajuan', $n->first()->body);
    }
}
