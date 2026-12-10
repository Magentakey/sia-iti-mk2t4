<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Curriculum;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Kurikulum per prodi: hak akses, pembatasan prodi, aturan isi, status, audit (E-01, I-02, T-02, R-01). */
#[Group('stride')]
class CurriculumTest extends TestCase
{
    use RefreshDatabase;

    private const ROLES = ['admin', 'stafakademik', 'stafprodi', 'pimpinan', 'dosen01', 'mahasiswa01'];

    private StudyProgram $ti;

    private StudyProgram $si;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $this->si = StudyProgram::where('code', 'SI')->firstOrFail();
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function stafSi(): User
    {
        return User::factory()->create(['role' => Role::StafProdi, 'study_program_id' => $this->si->id, 'username' => 'stafprodi-si']);
    }

    private function matkul(string $kode, ?StudyProgram $prodi = null, int $sks = 3): Course
    {
        return Course::create(['code' => $kode, 'name' => 'MK '.$kode, 'credits' => $sks, 'study_program_id' => $prodi?->id]);
    }

    private function kurikulum(StudyProgram $prodi, int $tahun = 2026, string $status = 'draf'): Curriculum
    {
        return Curriculum::create(['study_program_id' => $prodi->id, 'name' => "Kurikulum {$prodi->code} {$tahun}", 'year' => $tahun, 'status' => $status]);
    }

    private function baris(Course $course, int $semester = 1, string $tipe = 'wajib'): array
    {
        return ['courseId' => $course->id, 'semester' => $semester, 'type' => $tipe];
    }

    // ---- Hak akses ----

    public function test_daftar_dan_detail_butuh_login(): void
    {
        $this->getJson('/api/v1/curricula')->assertStatus(401);
        $this->getJson('/api/v1/curricula/01HZZZZZZZZZZZZZZZZZZZZZZZ')->assertStatus(401);
    }

    public static function matriksTulis(): array
    {
        $rows = [];
        foreach (self::ROLES as $role) {
            $rows["tulis oleh {$role}"] = [$role, in_array($role, ['stafakademik', 'stafprodi'], true) ? 201 : 403];
        }

        return $rows;
    }

    #[DataProvider('matriksTulis')]
    public function test_e01_hak_tulis_kurikulum_sesuai_matriks(string $username, int $diharapkan): void
    {
        $this->masuk($username);

        $res = $this->postJson('/api/v1/curricula', ['studyProgramId' => $this->ti->id, 'name' => 'Kurikulum TI 2027', 'year' => 2027])->assertStatus($diharapkan);

        if ($diharapkan === 403) {
            $res->assertJsonPath('error.type', 'forbidden');
        }
    }

    public function test_e01_semua_role_login_boleh_membaca_tetapi_tidak_mengubah_lewat_put_dan_patch(): void
    {
        $kurikulum = $this->kurikulum($this->ti);
        $matkul = $this->matkul('IF101', $this->ti);

        foreach (['admin', 'pimpinan', 'dosen01', 'mahasiswa01'] as $role) {
            $this->masuk($role);
            $this->getJson('/api/v1/curricula')->assertOk();
            $this->getJson("/api/v1/curricula/{$kurikulum->id}")->assertOk();
            $this->patchJson("/api/v1/curricula/{$kurikulum->id}", ['name' => 'Diubah'])->assertStatus(403);
            $this->putJson("/api/v1/curricula/{$kurikulum->id}/courses", ['courses' => [$this->baris($matkul)]])->assertStatus(403);
        }

        $this->assertSame('Kurikulum TI 2026', $kurikulum->fresh()->name);
        $this->assertSame(0, $kurikulum->courses()->count());
    }

    // ---- Membuat ----

    public function test_staf_akademik_wajib_menyebut_prodi(): void
    {
        $this->masuk('stafakademik');

        $this->postJson('/api/v1/curricula', ['name' => 'Tanpa Prodi', 'year' => 2026])
            ->assertStatus(422)->assertJsonValidationErrors(['studyProgramId'], 'error.details');
        $this->postJson('/api/v1/curricula', ['studyProgramId' => $this->si->id, 'name' => 'Kurikulum SI 2026', 'year' => 2026])
            ->assertCreated()->assertJsonPath('data.status', 'draf')->assertJsonPath('data.studyProgramId', $this->si->id)
            ->assertJsonPath('data.courseCount', 0);
    }

    public function test_staf_prodi_otomatis_prodinya_dan_prodi_lain_ditolak(): void
    {
        $this->masuk('stafprodi');

        $this->postJson('/api/v1/curricula', ['name' => 'Kurikulum TI 2026', 'year' => 2026])
            ->assertCreated()->assertJsonPath('data.studyProgramId', $this->ti->id);
        $this->postJson('/api/v1/curricula', ['studyProgramId' => $this->si->id, 'name' => 'Kurikulum SI 2026', 'year' => 2026])
            ->assertStatus(403);
        $this->assertDatabaseCount('curricula', 1);
    }

    public function test_validasi_input_dan_tahun_unik_per_prodi(): void
    {
        $this->masuk('stafprodi');
        $this->kurikulum($this->ti, 2026);

        foreach ([['name' => '', 'year' => 2026], ['name' => 'X', 'year' => 1999], ['name' => 'X', 'year' => 'abc'], ['name' => str_repeat('a', 101), 'year' => 2027]] as $buruk) {
            $this->postJson('/api/v1/curricula', $buruk)->assertStatus(422);
        }
        $this->postJson('/api/v1/curricula', ['name' => 'Ganda', 'year' => 2026])
            ->assertStatus(422)->assertJsonValidationErrors(['year'], 'error.details');

        // Tahun yang sama di prodi lain tidak bentrok.
        $this->masuk('stafakademik');
        $this->postJson('/api/v1/curricula', ['studyProgramId' => $this->si->id, 'name' => 'SI', 'year' => 2026])->assertCreated();
    }

    public function test_e02_field_asing_diabaikan_status_awal_selalu_draf(): void
    {
        $this->masuk('stafprodi');

        $id = $this->postJson('/api/v1/curricula', ['id' => 'SENGAJA', 'name' => 'Kurikulum TI 2026', 'year' => 2026, 'status' => 'aktif'])
            ->assertCreated()->assertJsonPath('data.status', 'draf')->json('data.id');

        $this->assertNotSame('SENGAJA', $id);
    }

    // ---- Pembatasan prodi ----

    public function test_i02_staf_prodi_hanya_mengubah_kurikulum_prodinya_sisanya_404(): void
    {
        $milikTi = $this->kurikulum($this->ti);
        $milikSi = $this->kurikulum($this->si);
        $matkul = $this->matkul('IF101', $this->ti);

        $this->masuk('stafprodi');
        $this->patchJson("/api/v1/curricula/{$milikTi->id}", ['name' => 'Revisi'])->assertOk()->assertJsonPath('data.name', 'Revisi');
        $this->patchJson("/api/v1/curricula/{$milikSi->id}", ['name' => 'Revisi'])->assertStatus(404)->assertJsonPath('error.type', 'not_found');
        $this->putJson("/api/v1/curricula/{$milikSi->id}/courses", ['courses' => [$this->baris($matkul)]])->assertStatus(404);

        $this->assertSame('Kurikulum SI 2026', $milikSi->fresh()->name);
        $this->assertSame(0, $milikSi->courses()->count());

        $this->masuk($this->stafSi());
        $this->patchJson("/api/v1/curricula/{$milikTi->id}", ['name' => 'Revisi SI'])->assertStatus(404);
    }

    public function test_i02_staf_prodi_hanya_membaca_kurikulum_prodinya_sisanya_tersembunyi(): void
    {
        $milikTi = $this->kurikulum($this->ti);
        $milikSi = $this->kurikulum($this->si);

        $this->masuk('stafprodi');
        $this->getJson("/api/v1/curricula/{$milikTi->id}")->assertOk();
        $this->getJson("/api/v1/curricula/{$milikSi->id}")->assertStatus(404)->assertJsonPath('error.type', 'not_found');
        $this->getJson('/api/v1/curricula')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $milikTi->id);
        // Meminta prodi lain lewat filter tidak membuka apa pun.
        $this->getJson("/api/v1/curricula?studyProgramId={$this->si->id}")->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);

        $this->masuk($this->stafSi());
        $this->getJson('/api/v1/curricula')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $milikSi->id);
        $this->getJson("/api/v1/curricula/{$milikTi->id}")->assertStatus(404);

        // Admin, Staf Akademik, dan Pimpinan tetap melihat semua prodi.
        foreach (['admin', 'stafakademik', 'pimpinan'] as $role) {
            $this->masuk($role);
            $this->getJson('/api/v1/curricula')->assertOk()->assertJsonCount(2, 'data');
            $this->getJson("/api/v1/curricula/{$milikSi->id}")->assertOk();
        }
    }

    public function test_i02_dosen_dan_mahasiswa_hanya_membaca_kurikulum_prodinya(): void
    {
        $milikTi = $this->kurikulum($this->ti);
        $milikSi = $this->kurikulum($this->si);

        // dosen01 dan mahasiswa01 berprodi TI (seeder).
        foreach (['dosen01', 'mahasiswa01'] as $username) {
            $this->masuk($username);
            $this->getJson('/api/v1/curricula')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $milikTi->id);
            $this->getJson("/api/v1/curricula/{$milikTi->id}")->assertOk();
            $this->getJson("/api/v1/curricula/{$milikSi->id}")->assertStatus(404)->assertJsonPath('error.type', 'not_found');
            $this->getJson("/api/v1/curricula?studyProgramId={$this->si->id}")->assertOk()->assertJsonCount(0, 'data');
        }

        // Prodi mengikuti akunnya, bukan role: mahasiswa dan dosen SI hanya melihat SI.
        foreach ([Role::Mahasiswa, Role::Dosen] as $role) {
            $this->masuk(User::factory()->create(['role' => $role, 'study_program_id' => $this->si->id, 'username' => 'si-'.$role->value]));
            $this->getJson('/api/v1/curricula')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $milikSi->id);
            $this->getJson("/api/v1/curricula/{$milikTi->id}")->assertStatus(404);
        }

        // Tanpa prodi, tidak melihat apa pun.
        foreach ([Role::Mahasiswa, Role::Dosen] as $role) {
            $this->masuk(User::factory()->create(['role' => $role, 'study_program_id' => null, 'username' => 'kosong-'.$role->value]));
            $this->getJson('/api/v1/curricula')->assertOk()->assertJsonCount(0, 'data');
            $this->getJson("/api/v1/curricula/{$milikTi->id}")->assertStatus(404);
        }
    }

    public function test_i02_staf_prodi_tanpa_prodi_tidak_melihat_kurikulum_apa_pun(): void
    {
        $milikTi = $this->kurikulum($this->ti);
        $this->masuk(User::factory()->create(['role' => Role::StafProdi, 'study_program_id' => null, 'username' => 'stafprodi-kosong']));

        $this->getJson('/api/v1/curricula')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/curricula/{$milikTi->id}")->assertStatus(404);
    }

    public function test_staf_prodi_tanpa_prodi_tidak_bisa_menulis(): void
    {
        $milikTi = $this->kurikulum($this->ti);
        $this->masuk(User::factory()->create(['role' => Role::StafProdi, 'study_program_id' => null, 'username' => 'stafprodi-kosong']));

        $this->postJson('/api/v1/curricula', ['name' => 'X', 'year' => 2026])->assertStatus(403);
        $this->patchJson("/api/v1/curricula/{$milikTi->id}", ['name' => 'X'])->assertStatus(404);
    }

    public function test_staf_akademik_lintas_prodi(): void
    {
        $milikSi = $this->kurikulum($this->si);
        $this->masuk('stafakademik');

        $this->patchJson("/api/v1/curricula/{$milikSi->id}", ['name' => 'Revisi'])->assertOk();
        $this->putJson("/api/v1/curricula/{$milikSi->id}/courses", ['courses' => [$this->baris($this->matkul('SI101', $this->si))]])->assertOk();
    }

    // ---- Susunan mata kuliah ----

    public function test_susun_kurikulum_menghitung_sks_dan_mengurutkan_per_semester(): void
    {
        $kurikulum = $this->kurikulum($this->ti);
        $algo = $this->matkul('IF101', $this->ti, 3);
        $pancasila = $this->matkul('UM101', null, 2);
        $struktur = $this->matkul('IF102', $this->ti, 4);
        $this->masuk('stafprodi');

        $this->putJson("/api/v1/curricula/{$kurikulum->id}/courses", ['courses' => [
            $this->baris($struktur, 2), $this->baris($pancasila, 1, 'pilihan'), $this->baris($algo, 1),
        ]])->assertOk()
            ->assertJsonPath('data.courseCount', 3)->assertJsonPath('data.totalCredits', 9)
            ->assertJsonPath('data.courses.0.code', 'IF101')->assertJsonPath('data.courses.1.code', 'UM101')
            ->assertJsonPath('data.courses.1.type', 'pilihan')->assertJsonPath('data.courses.2.semester', 2);

        $this->getJson('/api/v1/curricula')->assertOk()
            ->assertJsonPath('data.0.courseCount', 3)->assertJsonPath('data.0.totalCredits', 9);
    }

    public function test_susunan_diganti_seluruhnya_bukan_ditambah(): void
    {
        $kurikulum = $this->kurikulum($this->ti);
        $a = $this->matkul('IF101', $this->ti);
        $b = $this->matkul('IF102', $this->ti);
        $this->masuk('stafprodi');

        $this->putJson("/api/v1/curricula/{$kurikulum->id}/courses", ['courses' => [$this->baris($a), $this->baris($b, 2)]])->assertOk();
        $this->putJson("/api/v1/curricula/{$kurikulum->id}/courses", ['courses' => [$this->baris($b, 3, 'pilihan')]])
            ->assertOk()->assertJsonPath('data.courseCount', 1)->assertJsonPath('data.courses.0.semester', 3);

        $this->assertSame(1, $kurikulum->courses()->count());
    }

    public function test_mata_kuliah_prodi_lain_ditolak_tetapi_umum_boleh(): void
    {
        $kurikulum = $this->kurikulum($this->ti);
        $this->masuk('stafprodi');

        $this->putJson("/api/v1/curricula/{$kurikulum->id}/courses", ['courses' => [
            $this->baris($this->matkul('IF101', $this->ti)), $this->baris($this->matkul('SI101', $this->si)),
        ]])->assertStatus(422)->assertJsonValidationErrors(['courses.1.courseId'], 'error.details');

        $this->assertSame(0, $kurikulum->courses()->count());
        $this->putJson("/api/v1/curricula/{$kurikulum->id}/courses", ['courses' => [$this->baris($this->matkul('UM101'))]])->assertOk();
    }

    public function test_prasyarat_dalam_kurikulum_harus_di_semester_lebih_awal(): void
    {
        $kurikulum = $this->kurikulum($this->ti);
        $algo = $this->matkul('IF101', $this->ti);
        $struktur = $this->matkul('IF102', $this->ti);
        $struktur->prerequisites()->sync([$algo->id]);
        $this->masuk('stafprodi');

        foreach ([[1, 1], [2, 1]] as [$semAlgo, $semStruktur]) {
            $this->putJson("/api/v1/curricula/{$kurikulum->id}/courses", ['courses' => [$this->baris($algo, $semAlgo), $this->baris($struktur, $semStruktur)]])
                ->assertStatus(422)->assertJsonValidationErrors(['courses.1.semester'], 'error.details');
        }

        $this->putJson("/api/v1/curricula/{$kurikulum->id}/courses", ['courses' => [$this->baris($algo, 1), $this->baris($struktur, 2)]])->assertOk();
        // Prasyarat yang tidak ikut dalam kurikulum ini tidak diperiksa.
        $this->putJson("/api/v1/curricula/{$kurikulum->id}/courses", ['courses' => [$this->baris($struktur, 1)]])->assertOk();
    }

    public function test_validasi_baris_susunan(): void
    {
        $kurikulum = $this->kurikulum($this->ti);
        $a = $this->matkul('IF101', $this->ti);
        $this->masuk('stafprodi');
        $url = "/api/v1/curricula/{$kurikulum->id}/courses";

        $this->putJson($url, [])->assertStatus(422);
        $this->putJson($url, ['courses' => 'bukan-array'])->assertStatus(422);
        $this->putJson($url, ['courses' => [$this->baris($a, 0)]])->assertStatus(422);
        $this->putJson($url, ['courses' => [$this->baris($a, 15)]])->assertStatus(422);
        $this->putJson($url, ['courses' => [$this->baris($a, 1, 'bebas')]])->assertStatus(422);
        $this->putJson($url, ['courses' => [['courseId' => '01HZZZZZZZZZZZZZZZZZZZZZZZ', 'semester' => 1, 'type' => 'wajib']]])->assertStatus(422);
        $this->putJson($url, ['courses' => [$this->baris($a), $this->baris($a, 2)]])->assertStatus(422);
        $this->assertSame(0, $kurikulum->courses()->count());
    }

    // ---- Status ----

    public function test_aktifkan_butuh_mata_kuliah_dan_aktif_tidak_kembali_ke_draf(): void
    {
        $kurikulum = $this->kurikulum($this->ti);
        $this->masuk('stafprodi');

        $this->patchJson("/api/v1/curricula/{$kurikulum->id}", ['status' => 'aktif'])
            ->assertStatus(422)->assertJsonValidationErrors(['status'], 'error.details');

        $this->putJson("/api/v1/curricula/{$kurikulum->id}/courses", ['courses' => [$this->baris($this->matkul('IF101', $this->ti))]])->assertOk();
        $this->patchJson("/api/v1/curricula/{$kurikulum->id}", ['status' => 'aktif'])->assertOk()->assertJsonPath('data.status', 'aktif');
        $this->patchJson("/api/v1/curricula/{$kurikulum->id}", ['status' => 'draf'])->assertStatus(422);
        $this->patchJson("/api/v1/curricula/{$kurikulum->id}", ['status' => 'bukan'])->assertStatus(422);

        // Kurikulum aktif tidak boleh dikosongkan.
        $this->putJson("/api/v1/curricula/{$kurikulum->id}/courses", ['courses' => []])->assertStatus(422);
        $this->assertSame(1, $kurikulum->courses()->count());
    }

    public function test_t02_kurikulum_arsip_terkunci(): void
    {
        $arsip = $this->kurikulum($this->ti, 2020, 'arsip');
        $matkul = $this->matkul('IF101', $this->ti);
        $this->masuk('stafakademik');

        $this->patchJson("/api/v1/curricula/{$arsip->id}", ['name' => 'Diubah'])
            ->assertStatus(409)->assertJsonPath('error.type', 'curriculum_archived');
        $this->putJson("/api/v1/curricula/{$arsip->id}/courses", ['courses' => [$this->baris($matkul)]])
            ->assertStatus(409)->assertJsonPath('error.type', 'curriculum_archived');

        $this->assertSame('Kurikulum TI 2020', $arsip->fresh()->name);
        $this->assertSame(0, $arsip->courses()->count());
    }

    public function test_ubah_tahun_tidak_boleh_bentrok(): void
    {
        $this->kurikulum($this->ti, 2025);
        $kurikulum = $this->kurikulum($this->ti, 2026);
        $this->masuk('stafprodi');

        $this->patchJson("/api/v1/curricula/{$kurikulum->id}", ['year' => 2025])->assertStatus(422);
        $this->patchJson("/api/v1/curricula/{$kurikulum->id}", ['year' => 2026, 'name' => 'Sama tahun'])->assertOk();
        $this->patchJson("/api/v1/curricula/{$kurikulum->id}", ['year' => 2027])->assertOk()->assertJsonPath('data.year', 2027);
    }

    // ---- Daftar dan 404 ----

    public function test_daftar_disaring_per_prodi_status_dan_kata_kunci(): void
    {
        $this->kurikulum($this->ti, 2026, 'aktif');
        $this->kurikulum($this->ti, 2022, 'arsip');
        $this->kurikulum($this->si, 2026);
        $this->masuk('stafakademik');

        $this->getJson('/api/v1/curricula')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson("/api/v1/curricula?studyProgramId={$this->ti->id}")->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.year', 2026);
        $this->getJson('/api/v1/curricula?status=arsip')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/curricula?q=SI')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/curricula?status=bukan')->assertStatus(422);
        $this->getJson('/api/v1/curricula?studyProgramId=bukan-ulid')->assertStatus(422);
    }

    public function test_id_tidak_ada_menghasilkan_404_sesuai_kontrak(): void
    {
        $this->masuk('stafakademik');
        $id = '01HZZZZZZZZZZZZZZZZZZZZZZZ';

        $this->getJson("/api/v1/curricula/{$id}")->assertStatus(404)->assertJsonPath('error.type', 'not_found');
        $this->patchJson("/api/v1/curricula/{$id}", ['name' => 'X'])->assertStatus(404);
        $this->putJson("/api/v1/curricula/{$id}/courses", ['courses' => []])->assertStatus(404);
    }

    // ---- Jejak audit ----

    public function test_r01_perubahan_kurikulum_tercatat_di_audit_log(): void
    {
        $this->masuk('stafprodi');
        $a = $this->matkul('IF101', $this->ti);

        $id = $this->postJson('/api/v1/curricula', ['name' => 'Kurikulum TI 2026', 'year' => 2026])->assertCreated()->json('data.id');
        $this->patchJson("/api/v1/curricula/{$id}", ['name' => 'Revisi'])->assertOk();
        $this->putJson("/api/v1/curricula/{$id}/courses", ['courses' => [$this->baris($a)]])->assertOk();

        foreach (['curriculum.create', 'curriculum.update', 'curriculum.courses.update'] as $aksi) {
            $this->assertTrue(AuditLog::where('action', $aksi)->where('object_id', $id)->exists(), "Audit {$aksi} tidak tercatat.");
        }
        $log = AuditLog::where('action', 'curriculum.courses.update')->firstOrFail();
        $this->assertSame('stafprodi', $log->actor_username);
        $this->assertSame([], $log->old_values['courses']);
        $this->assertSame('IF101', $log->new_values['courses'][0]['code']);
    }
}
