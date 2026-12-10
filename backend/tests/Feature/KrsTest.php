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
use App\Models\UserNotification;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * KRS dua tahap (Mahasiswa, Dosen PA, Staf Prodi): hak akses, relasi, status, kuota atomik, batas SKS,
 * jendela periode, cakupan baca, audit (T-01, E-01, E-02, I-01, I-02, R-01, R-02).
 */
#[Group('stride')]
class KrsTest extends TestCase
{
    use RefreshDatabase;

    private StudyProgram $ti;

    private StudyProgram $si;

    private AcademicPeriod $period;

    private User $mhs;      // mahasiswa01, TI

    private User $pa;       // dosen01, TI, Dosen PA mhs

    private User $kaprodi;  // Kaprodi TI (Dosen; tidak memutuskan KRS lagi, hanya membaca)

    private User $stafProdi; // Staf Prodi TI: tahap kedua

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $this->si = StudyProgram::where('code', 'SI')->firstOrFail();
        $this->period = $this->periode();
        $this->mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        $this->pa = User::where('username', 'dosen01')->firstOrFail();
        $this->kaprodi = $this->akun(Role::Dosen, $this->ti, 'kaprodi-ti');
        $this->ti->forceFill(['head_id' => $this->kaprodi->id])->save();
        $this->stafProdi = $this->akun(Role::StafProdi, $this->ti, 'staf-prodi-ti');
        AdvisorAssignment::create(['student_id' => $this->mhs->id, 'lecturer_id' => $this->pa->id]);
    }

    // ---- Pembantu ----

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function akun(Role $role, ?StudyProgram $prodi, string $username): User
    {
        return User::factory()->create(['role' => $role, 'username' => $username, 'study_program_id' => $prodi?->id]);
    }

    private function periode(array $o = []): AcademicPeriod
    {
        return AcademicPeriod::create($o + [
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
    }

    /** Mahasiswa TI dengan Dosen PA ($this->pa). */
    private function mhsBaru(string $username, ?StudyProgram $prodi = null): User
    {
        $m = $this->akun(Role::Mahasiswa, $prodi ?? $this->ti, $username);
        AdvisorAssignment::create(['student_id' => $m->id, 'lecturer_id' => $this->pa->id]);

        return $m;
    }

    private function kelas(string $kode, int $sks = 3, int $kuota = 40, ?StudyProgram $prodi = null, ?AcademicPeriod $periode = null): ClassOffering
    {
        $prodi ??= $this->ti;
        $mk = Course::create(['code' => $kode, 'name' => 'MK '.$kode, 'credits' => $sks, 'study_program_id' => $prodi->id]);

        return ClassOffering::create([
            'course_id' => $mk->id, 'period_id' => ($periode ?? $this->period)->id, 'lecturer_id' => $this->pa->id,
            'study_program_id' => $prodi->id, 'name' => 'A', 'quota' => $kuota,
        ]);
    }

    private function pilih(array $kelas): TestResponse
    {
        return $this->putJson('/api/v1/krs/mine/classes', ['classIds' => array_map(fn ($k) => $k->id, $kelas)]);
    }

    /** Mahasiswa memilih dan mengajukan; mengembalikan id KRS. */
    private function ajukan(User $mhs, array $kelas): string
    {
        $this->masuk($mhs);
        $this->pilih($kelas)->assertOk();
        $res = $this->postJson('/api/v1/krs/mine/submit')->assertOk();

        return $res->json('data.id');
    }

    private function filled(ClassOffering $k): int
    {
        return (int) ClassOffering::whereKey($k->id)->value('filled');
    }

    // ---- Hak akses (E-01) ----

    public function test_krs_butuh_login(): void
    {
        $this->getJson('/api/v1/krs/mine')->assertStatus(401);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => []])->assertStatus(401);
        $this->postJson('/api/v1/krs/mine/submit')->assertStatus(401);
        $this->getJson('/api/v1/krs')->assertStatus(401);
        $this->postJson('/api/v1/krs/01HZZZZZZZZZZZZZZZZZZZZZZZ/decision', ['decision' => 'setuju'])->assertStatus(401);
    }

    public static function peranProvider(): array
    {
        // [username, boleh /krs/mine, boleh GET /krs, boleh keputusan]
        return [
            'admin' => ['admin', false, true, false],
            'stafakademik' => ['stafakademik', false, true, false],
            'stafprodi' => ['stafprodi', false, true, true],
            'pimpinan' => ['pimpinan', false, false, false],
            'dosen01' => ['dosen01', false, true, true],
            'mahasiswa01' => ['mahasiswa01', true, false, false],
        ];
    }

    #[DataProvider('peranProvider')]
    public function test_e01_izin_krs_sesuai_matriks(string $username, bool $mine, bool $baca, bool $putus): void
    {
        $this->masuk($username);
        $id = '01HZZZZZZZZZZZZZZZZZZZZZZZ';

        $this->getJson('/api/v1/krs/mine')->assertStatus($mine ? 200 : 403);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => []])->assertStatus($mine ? 200 : 403);
        $this->postJson('/api/v1/krs/mine/withdraw')->assertStatus($mine ? 409 : 403); // KRS sudah ada (draf kosong): tidak bisa ditarik
        $this->getJson('/api/v1/krs')->assertStatus($baca ? 200 : 403);
        $this->getJson("/api/v1/krs/{$id}")->assertStatus($baca ? 404 : 403);
        // Dosen dan Staf Prodi lolos izin, lalu 404 karena KRS tidak ada; role lain 403.
        $this->postJson("/api/v1/krs/{$id}/decision", ['decision' => 'setuju'])->assertStatus($putus ? 404 : 403);
    }

    // ---- Mahasiswa: lihat dan simpan ----

    public function test_mine_tanpa_krs_memuat_periode_batas_dan_status_jendela(): void
    {
        $this->masuk($this->mhs);

        $this->getJson('/api/v1/krs/mine')->assertOk()
            ->assertJsonPath('data.period.id', $this->period->id)
            ->assertJsonPath('data.krsOpen', true)
            ->assertJsonPath('data.creditLimit', 19)
            ->assertJsonPath('data.hasAdvisor', true)
            ->assertJsonPath('data.krs', null);
    }

    public function test_simpan_pilihan_menghitung_sks_dan_mengganti_seluruhnya(): void
    {
        $a = $this->kelas('K1', 3);
        $b = $this->kelas('K2', 4);
        $c = $this->kelas('K3', 2);
        $this->masuk($this->mhs);

        $this->pilih([$a, $b])->assertOk()
            ->assertJsonPath('data.status', 'draf')
            ->assertJsonPath('data.totalCredits', 7)
            ->assertJsonPath('data.classCount', 2);

        // Diganti, bukan ditambah.
        $this->pilih([$c])->assertOk()->assertJsonPath('data.totalCredits', 2)->assertJsonPath('data.classes.0.courseCode', 'K3');
        $this->assertSame(1, Krs::where('student_id', $this->mhs->id)->firstOrFail()->classes()->count());

        // Dikosongkan.
        $this->pilih([])->assertOk()->assertJsonPath('data.classCount', 0);
        // Kursi tidak ditahan saat masih draf.
        $this->assertSame(0, $this->filled($a) + $this->filled($c));
    }

    public function test_validasi_pilihan_kelas(): void
    {
        $ok = $this->kelas('K1');
        $siKelas = $this->kelas('S1', 3, 40, $this->si);
        $lain = $this->periode(['academic_year' => '2025/2026', 'status' => 'selesai']);
        $periodeLain = $this->kelas('K9', 3, 40, $this->ti, $lain);
        $this->masuk($this->mhs);

        $this->putJson('/api/v1/krs/mine/classes', [])->assertStatus(422);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => 'x'])->assertStatus(422);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => ['bukan-ulid']])->assertStatus(422);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => [$ok->id, $ok->id]])->assertStatus(422);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => array_fill(0, 16, $ok->id)])->assertStatus(422);

        $this->pilih([$siKelas])->assertStatus(422)->assertJsonPath('error.details', ['classIds.0' => ['Kelas ini bukan untuk program studi Anda.']]);
        $this->pilih([$periodeLain])->assertStatus(422)->assertJsonPath('error.details', ['classIds.0' => ['Kelas tidak tersedia pada periode ini.']]);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => ['01HZZZZZZZZZZZZZZZZZZZZZZZ']])->assertStatus(422);
    }

    public function test_t01_duplikasi_mata_kuliah_dan_batas_sks_di_server(): void
    {
        $mk = Course::create(['code' => 'D1', 'name' => 'Dobel', 'credits' => 3, 'study_program_id' => $this->ti->id]);
        $a = ClassOffering::create(['course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => $this->pa->id, 'study_program_id' => $this->ti->id, 'name' => 'A', 'quota' => 10]);
        $b = ClassOffering::create(['course_id' => $mk->id, 'period_id' => $this->period->id, 'lecturer_id' => $this->pa->id, 'study_program_id' => $this->ti->id, 'name' => 'B', 'quota' => 10]);
        $this->masuk($this->mhs);

        $this->pilih([$a, $b])->assertStatus(422)->assertJsonPath('error.details', ['classIds.1' => ['Mata kuliah ini sudah dipilih pada kelas lain.']]);

        // 19 SKS boleh, 20 tidak; batas tidak bisa dinaikkan dari klien.
        $banyak = [];
        foreach (range(1, 5) as $i) {
            $banyak[] = $this->kelas("B$i", 4);
        }
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => array_map(fn ($k) => $k->id, $banyak), 'creditLimit' => 24, 'maxCredits' => 24])
            ->assertStatus(422)->assertJsonPath('error.details.classIds.0', 'Total SKS 20 melebihi batas 19 SKS.');
        $this->pilih(array_slice($banyak, 0, 4))->assertOk()->assertJsonPath('data.totalCredits', 16);
        $this->pilih([...array_slice($banyak, 0, 4), $this->kelas('B6', 3)])->assertOk()->assertJsonPath('data.totalCredits', 19);
    }

    public function test_e02_field_asing_diabaikan_status_tidak_bisa_diisi_dari_request(): void
    {
        $a = $this->kelas('K1');
        $this->masuk($this->mhs);

        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => [$a->id], 'status' => 'disetujui', 'studentId' => 'x', 'pa_note' => 'ok'])
            ->assertOk()->assertJsonPath('data.status', 'draf');
        $krs = Krs::where('student_id', $this->mhs->id)->firstOrFail();
        $this->assertSame('draf', $krs->status);
        $this->assertNull($krs->pa_note);
        // Tidak ada endpoint untuk mengubah status langsung.
        $this->patchJson("/api/v1/krs/{$krs->id}", ['status' => 'disetujui'])->assertStatus(405);
    }

    // ---- Jendela periode ----

    public function test_jendela_krs_tertutup_ditolak_di_server(): void
    {
        $a = $this->kelas('K1');
        $this->masuk($this->mhs);
        $this->pilih([$a])->assertOk();

        foreach ([
            ['krs_open_at' => now()->addHour(), 'krs_close_at' => now()->addDay()],   // belum buka
            ['krs_open_at' => now()->subDay(), 'krs_close_at' => now()->subHour()],   // sudah tutup
            ['krs_open_at' => null, 'krs_close_at' => null],                          // tidak diatur
        ] as $jendela) {
            $this->period->update($jendela);
            $this->masuk($this->mhs);
            $this->pilih([$a])->assertStatus(409)->assertJsonPath('error.type', 'krs_closed');
            $this->postJson('/api/v1/krs/mine/submit')->assertStatus(409)->assertJsonPath('error.type', 'krs_closed');
            $this->getJson('/api/v1/krs/mine')->assertOk()->assertJsonPath('data.krsOpen', false);
        }
    }

    public function test_tanpa_periode_aktif_ditolak(): void
    {
        $this->period->update(['status' => 'selesai']);
        $this->masuk($this->mhs);

        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => []])->assertStatus(409)->assertJsonPath('error.type', 'no_active_period');
        $this->postJson('/api/v1/krs/mine/submit')->assertStatus(409)->assertJsonPath('error.type', 'no_active_period');
        $this->getJson('/api/v1/krs/mine')->assertOk()->assertJsonPath('data.period', null)->assertJsonPath('data.krsOpen', false);
    }

    // ---- Mengajukan, kuota, menarik ----

    public function test_ajukan_menahan_kursi_dan_tidak_bisa_diubah_lagi(): void
    {
        $a = $this->kelas('K1', 3, 5);
        $b = $this->kelas('K2', 3, 5);
        $id = $this->ajukan($this->mhs, [$a, $b]);

        $this->assertSame(1, $this->filled($a));
        $this->assertSame(1, $this->filled($b));
        $krs = Krs::findOrFail($id);
        $this->assertSame('diajukan', $krs->status);
        $this->assertNotNull($krs->submitted_at);

        // Setelah diajukan: tidak bisa diubah atau diajukan ulang; kursi tidak bertambah.
        $this->pilih([$a])->assertStatus(409)->assertJsonPath('error.type', 'invalid_status');
        $this->postJson('/api/v1/krs/mine/submit')->assertStatus(409)->assertJsonPath('error.type', 'invalid_status');
        $this->assertSame(1, $this->filled($a));
    }

    public function test_ajukan_butuh_dosen_pa_dan_minimal_satu_kelas(): void
    {
        $tanpaPa = $this->akun(Role::Mahasiswa, $this->ti, 'tanpa-pa');
        $a = $this->kelas('K1');

        $this->masuk($tanpaPa);
        $this->pilih([$a])->assertOk();
        $this->postJson('/api/v1/krs/mine/submit')->assertStatus(409)->assertJsonPath('error.type', 'no_advisor');
        $this->assertSame(0, $this->filled($a));

        $this->masuk($this->mhs);
        $this->postJson('/api/v1/krs/mine/submit')->assertStatus(422); // belum ada KRS
        $this->pilih([])->assertOk();
        $this->postJson('/api/v1/krs/mine/submit')->assertStatus(422); // draf kosong
    }

    public function test_t01_kuota_penuh_menggagalkan_seluruh_pengajuan_tanpa_kursi_setengah(): void
    {
        $sepi = $this->kelas('K1', 3, 10);
        $penuh = $this->kelas('K2', 3, 1);
        $m2 = $this->mhsBaru('mhs2');

        $this->ajukan($this->mhs, [$penuh]);
        $this->assertSame(1, $this->filled($penuh));

        $this->masuk($m2);
        $this->pilih([$sepi, $penuh])->assertOk();
        $this->postJson('/api/v1/krs/mine/submit')->assertStatus(409)
            ->assertJsonPath('error.type', 'quota_full')
            ->assertJsonPath('error.details.classIds.0', $penuh->id);

        // Kelas yang masih ada kursinya tidak ikut tertahan; KRS tetap draf.
        $this->assertSame(0, $this->filled($sepi));
        $this->assertSame(1, $this->filled($penuh));
        $this->assertSame('draf', Krs::where('student_id', $m2->id)->firstOrFail()->status);
    }

    public function test_tarik_krs_melepas_kursi_dan_hanya_saat_diajukan(): void
    {
        $a = $this->kelas('K1', 3, 1);
        $m2 = $this->mhsBaru('mhs2');

        $this->ajukan($this->mhs, [$a]);
        $this->masuk($m2);
        $this->pilih([$a])->assertOk();
        $this->postJson('/api/v1/krs/mine/submit')->assertStatus(409)->assertJsonPath('error.type', 'quota_full');

        $this->masuk($this->mhs);
        $this->postJson('/api/v1/krs/mine/withdraw')->assertOk()->assertJsonPath('data.status', 'draf');
        $this->assertSame(0, $this->filled($a));
        $this->postJson('/api/v1/krs/mine/withdraw')->assertStatus(409)->assertJsonPath('error.type', 'invalid_status');

        // Kursi yang lepas bisa diambil mahasiswa lain.
        $this->masuk($m2);
        $this->postJson('/api/v1/krs/mine/submit')->assertOk();
        $this->assertSame(1, $this->filled($a));

        // Setelah disetujui PA tidak bisa ditarik (pembatalan menyusul).
        $this->masuk($this->pa);
        $this->postJson('/api/v1/krs/'.Krs::where('student_id', $m2->id)->value('id').'/decision', ['decision' => 'setuju'])->assertOk();
        $this->masuk($m2);
        $this->postJson('/api/v1/krs/mine/withdraw')->assertStatus(409);
        $this->assertSame(1, $this->filled($a));
    }

    // ---- Keputusan dua tahap ----

    public function test_alur_dua_tahap_pa_lalu_staf_prodi(): void
    {
        $a = $this->kelas('K1');
        $id = $this->ajukan($this->mhs, [$a]);
        // Notifikasi: Dosen PA diberi tahu ada KRS menunggu.
        $this->assertSame(1, UserNotification::where('user_id', $this->pa->id)->where('kind', 'krs')->count());

        // Staf Prodi belum bisa memutuskan sebelum PA.
        $this->masuk($this->stafProdi);
        $this->postJson("/api/v1/krs/{$id}/decision", ['decision' => 'setuju'])->assertStatus(409)->assertJsonPath('error.type', 'invalid_status');

        $this->masuk($this->pa);
        $this->postJson("/api/v1/krs/{$id}/decision", ['decision' => 'setuju', 'note' => 'Sesuai rencana studi'])->assertOk()
            ->assertJsonPath('data.status', 'disetujui_pa')
            ->assertJsonPath('data.pa.decidedByName', $this->pa->name)
            ->assertJsonPath('data.pa.note', 'Sesuai rencana studi')
            ->assertJsonPath('data.myStage', null);
        // PA tidak bisa memutuskan lagi setelah tahapnya lewat.
        $this->postJson("/api/v1/krs/{$id}/decision", ['decision' => 'tolak', 'note' => 'ubah pikiran'])->assertStatus(409);

        // Kaprodi (Dosen) bukan pemutus: 404 walau KRS prodinya sudah disetujui PA.
        $this->masuk($this->kaprodi);
        $this->getJson("/api/v1/krs/{$id}")->assertOk()->assertJsonPath('data.myStage', null);
        $this->postJson("/api/v1/krs/{$id}/decision", ['decision' => 'setuju'])->assertStatus(404);

        $this->masuk($this->stafProdi);
        $this->getJson("/api/v1/krs/{$id}")->assertOk()->assertJsonPath('data.myStage', 'prodi');
        // Setelah validasi PA: mahasiswa dan Staf Prodi prodinya diberi tahu.
        $this->assertSame(['KRS divalidasi Dosen PA'], UserNotification::where('user_id', $this->mhs->id)->pluck('title')->all());
        $this->assertSame(1, UserNotification::where('user_id', $this->stafProdi->id)->where('title', 'KRS menunggu validasi Staf Prodi')->count());
        $this->postJson("/api/v1/krs/{$id}/decision", ['decision' => 'setuju'])->assertOk()
            ->assertJsonPath('data.status', 'disetujui')
            ->assertJsonPath('data.head.decidedByName', $this->stafProdi->name);
        $this->assertTrue(UserNotification::where('user_id', $this->mhs->id)->where('title', 'KRS disetujui')->exists());

        // Kursi tetap tertahan setelah disetujui; keputusan final tidak bisa diubah.
        $this->assertSame(1, $this->filled($a));
        $this->postJson("/api/v1/krs/{$id}/decision", ['decision' => 'tolak', 'note' => 'x'])->assertStatus(409);
    }

    public function test_penolakan_butuh_alasan_dan_melepas_kursi(): void
    {
        $a = $this->kelas('K1');
        $id = $this->ajukan($this->mhs, [$a]);

        $this->masuk($this->pa);
        $this->postJson("/api/v1/krs/{$id}/decision", ['decision' => 'tolak'])->assertStatus(422);
        $this->postJson("/api/v1/krs/{$id}/decision", ['decision' => 'tolak', 'note' => '   '])->assertStatus(422);
        $this->postJson("/api/v1/krs/{$id}/decision", ['decision' => 'mungkin'])->assertStatus(422);
        $this->postJson("/api/v1/krs/{$id}/decision", ['decision' => 'setuju', 'note' => str_repeat('x', 501)])->assertStatus(422);
        $this->assertSame(1, $this->filled($a));

        $this->postJson("/api/v1/krs/{$id}/decision", ['decision' => 'tolak', 'note' => 'SKS terlalu sedikit'])->assertOk()
            ->assertJsonPath('data.status', 'ditolak')->assertJsonPath('data.pa.note', 'SKS terlalu sedikit');
        $this->assertSame(0, $this->filled($a));
    }

    public function test_penolakan_staf_prodi_melepas_kursi_dan_mahasiswa_bisa_memperbaiki_lalu_mengajukan_ulang(): void
    {
        $a = $this->kelas('K1');
        $b = $this->kelas('K2');
        $id = $this->ajukan($this->mhs, [$a]);

        $this->masuk($this->pa);
        $this->postJson("/api/v1/krs/{$id}/decision", ['decision' => 'setuju'])->assertOk();
        $this->masuk($this->stafProdi);
        $this->postJson("/api/v1/krs/{$id}/decision", ['decision' => 'tolak', 'note' => 'Prasyarat belum terpenuhi'])->assertOk()->assertJsonPath('data.status', 'ditolak');
        $this->assertSame(0, $this->filled($a));

        // Memperbaiki: kembali jadi draf; mengajukan ulang menghapus keputusan lama.
        $this->masuk($this->mhs);
        $this->getJson('/api/v1/krs/mine')->assertOk()->assertJsonPath('data.krs.head.note', 'Prasyarat belum terpenuhi');
        $this->pilih([$b])->assertOk()->assertJsonPath('data.status', 'draf');
        $this->postJson('/api/v1/krs/mine/submit')->assertOk()
            ->assertJsonPath('data.status', 'diajukan')->assertJsonPath('data.pa.note', null)->assertJsonPath('data.head.note', null);
        $this->assertSame(1, $this->filled($b));
        $this->assertSame(0, $this->filled($a));
    }

    public function test_i01_hanya_relasi_yang_benar_yang_bisa_memutuskan_selain_itu_404(): void
    {
        $a = $this->kelas('K1');
        $id = $this->ajukan($this->mhs, [$a]);

        $dosenLain = $this->akun(Role::Dosen, $this->ti, 'dosen-lain');
        $stafProdiSi = $this->akun(Role::StafProdi, $this->si, 'staf-prodi-si');
        $kaprodiSi = $this->akun(Role::Dosen, $this->si, 'kaprodi-si');
        $this->si->forceFill(['head_id' => $kaprodiSi->id])->save();

        foreach ([$dosenLain, $kaprodiSi, $this->kaprodi, $stafProdiSi, $this->stafProdi] as $penolak) {
            $this->masuk($penolak);
            $res = $this->postJson("/api/v1/krs/{$id}/decision", ['decision' => 'tolak', 'note' => 'iseng']);
            // Staf Prodi TI relasinya benar tetapi tahapnya belum sampai (409); sisanya tidak berhak (404).
            $res->assertStatus($penolak->is($this->stafProdi) ? 409 : 404);
        }
        $this->assertSame('diajukan', Krs::findOrFail($id)->status);

        // Role tanpa hak keputusan dan mahasiswa: ditolak izin.
        foreach (['stafakademik', 'admin', 'pimpinan', 'mahasiswa01'] as $u) {
            $this->masuk($u);
            $this->postJson("/api/v1/krs/{$id}/decision", ['decision' => 'setuju'])->assertStatus(403);
        }

        // KRS draf tidak bisa diputuskan siapa pun.
        $draf = $this->mhsBaru('mhs-draf');
        $this->masuk($draf);
        $this->pilih([$this->kelas('K7')])->assertOk();
        $drafId = Krs::where('student_id', $draf->id)->value('id');
        $this->masuk($this->pa);
        $this->postJson("/api/v1/krs/{$drafId}/decision", ['decision' => 'setuju'])->assertStatus(404);
    }

    public function test_pergantian_dosen_pa_memindahkan_hak_memutuskan(): void
    {
        $a = $this->kelas('K1');
        $id = $this->ajukan($this->mhs, [$a]);
        $baru = $this->akun(Role::Dosen, $this->ti, 'pa-baru');

        AdvisorAssignment::where('student_id', $this->mhs->id)->whereNull('ended_at')->update(['ended_at' => now()]);
        AdvisorAssignment::create(['student_id' => $this->mhs->id, 'lecturer_id' => $baru->id]);

        $this->masuk($this->pa);
        $this->postJson("/api/v1/krs/{$id}/decision", ['decision' => 'setuju'])->assertStatus(404);
        $this->getJson("/api/v1/krs/{$id}")->assertStatus(404);

        $this->masuk($baru);
        $this->postJson("/api/v1/krs/{$id}/decision", ['decision' => 'setuju'])->assertOk()->assertJsonPath('data.status', 'disetujui_pa');
    }

    // ---- Cakupan baca (I-01, I-02) ----

    public function test_i02_cakupan_baca_daftar_krs_per_role(): void
    {
        $ti1 = $this->ajukan($this->mhs, [$this->kelas('K1')]);
        $siMhs = $this->akun(Role::Mahasiswa, $this->si, 'mhs-si');
        $siPa = $this->akun(Role::Dosen, $this->si, 'pa-si');
        AdvisorAssignment::create(['student_id' => $siMhs->id, 'lecturer_id' => $siPa->id]);
        $si1 = $this->ajukan($siMhs, [$this->kelas('S1', 3, 40, $this->si)]);
        $drafMhs = $this->mhsBaru('mhs-draf');
        $this->masuk($drafMhs);
        $this->pilih([$this->kelas('K8')])->assertOk();

        $ids = fn () => collect($this->getJson('/api/v1/krs')->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
        $semua = collect([$ti1, $si1])->sort()->values()->all();

        foreach (['admin', 'stafakademik'] as $u) {
            $this->masuk($u);
            $this->assertSame($semua, $ids(), $u);
        }
        $this->masuk('stafprodi');          // prodi TI
        $this->assertSame([$ti1], $ids());
        $this->masuk($siPa);                // PA mahasiswa SI saja
        $this->assertSame([$si1], $ids());
        $this->masuk($this->pa);            // PA mhs TI (mhs-draf juga bimbingannya, tetapi draf tidak terlihat)
        $this->assertSame([$ti1], $ids());
        $this->masuk($this->kaprodi);       // semua non-draf prodi TI
        $this->assertSame([$ti1], $ids());

        // Di luar cakupan: 404, termasuk draf milik mahasiswa bimbingan sendiri.
        $this->masuk('stafprodi');
        $this->getJson("/api/v1/krs/{$si1}")->assertStatus(404);
        $this->masuk($this->pa);
        $this->getJson("/api/v1/krs/{$si1}")->assertStatus(404);
        $drafId = Krs::where('student_id', $drafMhs->id)->value('id');
        $this->getJson("/api/v1/krs/{$drafId}")->assertStatus(404);
        $this->masuk('admin');
        $this->getJson("/api/v1/krs/{$drafId}")->assertStatus(404);
    }

    public function test_staf_prodi_tanpa_prodi_tidak_melihat_krs(): void
    {
        $this->ajukan($this->mhs, [$this->kelas('K1')]);
        $this->masuk($this->akun(Role::StafProdi, null, 'stafprodi-kosong'));

        $this->getJson('/api/v1/krs')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_i01_mahasiswa_hanya_melihat_krs_sendiri_dan_tidak_punya_akses_daftar(): void
    {
        $a = $this->kelas('K1');
        $m2 = $this->mhsBaru('mhs2');
        $milik1 = $this->ajukan($this->mhs, [$a]);

        $this->masuk($m2);
        $this->getJson('/api/v1/krs/mine')->assertOk()->assertJsonPath('data.krs', null);
        $this->getJson("/api/v1/krs/{$milik1}")->assertStatus(403);
        $this->getJson('/api/v1/krs')->assertStatus(403);
        // Parameter siswa tidak dipakai: yang dibaca selalu akun yang login.
        $this->getJson("/api/v1/krs/mine?studentId={$this->mhs->id}")->assertOk()->assertJsonPath('data.krs', null);
    }

    public function test_filter_status_periode_nama_dan_perlu_keputusan(): void
    {
        $m2 = $this->mhsBaru('mhs2');
        $m2->forceFill(['name' => 'Budi Santoso', 'identity_number' => '2026001'])->save();
        $a = $this->kelas('K1');
        $b = $this->kelas('K2');
        $satu = $this->ajukan($this->mhs, [$a]);
        $dua = $this->ajukan($m2, [$b]);

        $this->masuk($this->pa);
        $this->postJson("/api/v1/krs/{$dua}/decision", ['decision' => 'setuju'])->assertOk();

        $this->getJson('/api/v1/krs?status=diajukan')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $satu);
        $this->getJson('/api/v1/krs?status=draf')->assertStatus(422);
        $this->getJson('/api/v1/krs?status=bukan')->assertStatus(422);
        $this->getJson('/api/v1/krs?q=budi')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $dua);
        $this->getJson('/api/v1/krs?q=2026001')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/krs?q=%25')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/krs?periodId={$this->period->id}")->assertOk()->assertJsonCount(2, 'data');

        // PA: hanya yang menunggu keputusannya (tahap 1).
        $this->getJson('/api/v1/krs?needsAction=1')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $satu)->assertJsonPath('data.0.myStage', 'pa');
        // Staf Prodi: hanya yang sudah disetujui PA (tahap 2) di prodinya.
        $this->masuk($this->stafProdi);
        $this->getJson('/api/v1/krs?needsAction=1')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $dua)->assertJsonPath('data.0.myStage', 'prodi');
        // Kaprodi (Dosen) tidak punya keputusan lagi.
        $this->masuk($this->kaprodi);
        $this->getJson('/api/v1/krs?needsAction=1')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_i03_respons_hanya_field_yang_disepakati(): void
    {
        $id = $this->ajukan($this->mhs, [$this->kelas('K1')]);
        $this->masuk($this->pa);

        $detail = $this->getJson("/api/v1/krs/{$id}")->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([
            'id', 'studentId', 'studentName', 'studentIdentity', 'studyProgramId', 'periodId', 'periodLabel', 'status',
            'classCount', 'totalCredits', 'submittedAt', 'pa', 'head', 'myStage', 'studentGpa', 'advisorName', 'classes',
        ], array_keys($detail));
        $this->assertEqualsCanonicalizing(
            ['id', 'courseCode', 'courseName', 'credits', 'name', 'lecturerName', 'quota', 'filled', 'schedule'],
            array_keys($detail['classes'][0]),
        );
        $this->assertStringNotContainsString('password', json_encode($detail));

        $this->assertEqualsCanonicalizing(
            ['id', 'studentId', 'studentName', 'studentIdentity', 'studyProgramId', 'periodId', 'periodLabel', 'status', 'classCount', 'totalCredits', 'submittedAt', 'pa', 'head', 'myStage'],
            array_keys($this->getJson('/api/v1/krs')->json('data.0')),
        );
    }

    // ---- Audit (R-01, R-02) ----

    public function test_r01_r02_setiap_langkah_krs_tercatat_dengan_pelaku_dan_alasan(): void
    {
        $a = $this->kelas('K1');
        $b = $this->kelas('K2');
        $this->masuk($this->mhs);
        $this->pilih([$a])->assertOk();
        $this->postJson('/api/v1/krs/mine/submit')->assertOk();
        $this->postJson('/api/v1/krs/mine/withdraw')->assertOk();
        $this->pilih([$a, $b])->assertOk();
        $id = $this->postJson('/api/v1/krs/mine/submit')->assertOk()->json('data.id');
        $this->masuk($this->pa);
        $this->postJson("/api/v1/krs/{$id}/decision", ['decision' => 'setuju', 'note' => 'Setuju PA'])->assertOk();
        $this->masuk($this->stafProdi);
        $this->postJson("/api/v1/krs/{$id}/decision", ['decision' => 'tolak', 'note' => 'Tolak Staf Prodi'])->assertOk();

        $log = fn (string $aksi) => AuditLog::where('action', $aksi)->where('object_id', $id)->orderBy('created_at')->get();

        $this->assertCount(2, $log('krs.save'));
        $this->assertCount(2, $log('krs.submit'));
        $this->assertCount(1, $log('krs.withdraw'));
        $this->assertSame([$this->mhs->id], $log('krs.submit')->pluck('user_id')->unique()->values()->all());
        $this->assertTrue($log('krs.submit')->contains(fn ($l) => count($l->new_values['classIds']) === 2 && $l->new_values['totalCredits'] === 6));

        $pa = $log('krs.pa_decision')->sole();
        $this->assertSame($this->pa->id, $pa->user_id);
        $this->assertSame('Setuju PA', $pa->reason);
        $this->assertSame('diajukan', $pa->old_values['status']);
        $this->assertSame('disetujui_pa', $pa->new_values['status']);

        $head = $log('krs.head_decision')->sole();
        $this->assertSame($this->stafProdi->id, $head->user_id);
        $this->assertSame('Tolak Staf Prodi', $head->reason);
        $this->assertSame('ditolak', $head->new_values['status']);
    }

    // ---- Integritas ----

    public function test_t01_kelas_yang_sudah_dipilih_di_krs_tidak_bisa_pindah_periode_atau_mata_kuliah(): void
    {
        $a = $this->kelas('K1', 3, 10);
        $lain = $this->periode(['academic_year' => '2027/2028', 'status' => 'draft']);
        $mkBaru = Course::create(['code' => 'K99', 'name' => 'Baru', 'credits' => 3, 'study_program_id' => $this->ti->id]);
        $this->ajukan($this->mhs, [$a]);

        $this->masuk('stafakademik');
        $this->patchJson("/api/v1/class-offerings/{$a->id}", ['periodId' => $lain->id])->assertStatus(409)->assertJsonPath('error.type', 'class_in_use');
        $this->patchJson("/api/v1/class-offerings/{$a->id}", ['courseId' => $mkBaru->id])->assertStatus(409)->assertJsonPath('error.type', 'class_in_use');
        // Perubahan lain tetap boleh, dan kuota tidak boleh di bawah kursi yang tertahan.
        $this->patchJson("/api/v1/class-offerings/{$a->id}", ['quota' => 20])->assertOk();
        $this->patchJson("/api/v1/class-offerings/{$a->id}", ['quota' => 0])->assertStatus(422);
    }

    public function test_database_menjaga_kursi_dan_satu_krs_per_mahasiswa_per_periode(): void
    {
        $a = $this->kelas('K1', 3, 2);

        try {
            DB::transaction(fn () => DB::table('class_offerings')->where('id', $a->id)->update(['filled' => 3])); // melebihi kuota
            $this->fail('Kursi melebihi kuota seharusnya ditolak database.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, $this->filled($a));
    }

    public function test_database_menolak_krs_ganda_dan_status_liar(): void
    {
        Krs::create(['student_id' => $this->mhs->id, 'period_id' => $this->period->id, 'status' => 'draf']);

        try {
            DB::transaction(fn () => Krs::create(['student_id' => $this->mhs->id, 'period_id' => $this->period->id, 'status' => 'draf']));
            $this->fail('KRS ganda seharusnya ditolak database.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        try {
            DB::transaction(fn () => DB::table('krs')->where('student_id', $this->mhs->id)->update(['status' => 'liar']));
            $this->fail('Status di luar daftar seharusnya ditolak database.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame('draf', Krs::where('student_id', $this->mhs->id)->value('status'));
    }

    public function test_kursi_konsisten_setelah_rangkaian_ajukan_tarik_tolak(): void
    {
        $a = $this->kelas('K1', 3, 3);
        $mahasiswa = [$this->mhs, $this->mhsBaru('m2'), $this->mhsBaru('m3')];
        $ids = [];
        foreach ($mahasiswa as $m) {
            $ids[] = $this->ajukan($m, [$a]);
        }
        $this->assertSame(3, $this->filled($a));

        $this->masuk($mahasiswa[0]);
        $this->postJson('/api/v1/krs/mine/withdraw')->assertOk();
        $this->masuk($this->pa);
        $this->postJson("/api/v1/krs/{$ids[1]}/decision", ['decision' => 'tolak', 'note' => 'x'])->assertOk();
        $this->assertSame(1, $this->filled($a));

        $this->postJson("/api/v1/krs/{$ids[2]}/decision", ['decision' => 'setuju'])->assertOk();
        $this->assertSame(1, $this->filled($a));
        $this->assertSame(
            Krs::whereIn('status', Krs::HOLDING)->join('krs_items', 'krs_items.krs_id', '=', 'krs.id')->where('krs_items.class_id', $a->id)->count(),
            $this->filled($a),
        );
    }

    // ---- Daftar kelas untuk Mahasiswa (I-02) ----

    public function test_i02_mahasiswa_hanya_melihat_kelas_prodinya(): void
    {
        $ti = $this->kelas('K1');
        $si = $this->kelas('S1', 3, 40, $this->si);

        $this->masuk($this->mhs);
        $ids = collect($this->getJson('/api/v1/class-offerings?perPage=100')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($ti->id, $ids);
        $this->assertNotContains($si->id, $ids);
        $this->getJson("/api/v1/class-offerings/{$ti->id}")->assertOk();
        $this->getJson("/api/v1/class-offerings/{$si->id}")->assertStatus(404);

        // Role lain tetap melihat semua prodi.
        $this->masuk('stafakademik');
        $this->getJson("/api/v1/class-offerings/{$si->id}")->assertOk();
        $this->masuk('dosen01');
        $this->getJson("/api/v1/class-offerings/{$si->id}")->assertOk();

        // Mahasiswa tanpa prodi tidak melihat kelas apa pun.
        $this->masuk($this->akun(Role::Mahasiswa, null, 'mhs-kosong'));
        $this->getJson('/api/v1/class-offerings')->assertOk()->assertJsonCount(0, 'data');
    }
}
