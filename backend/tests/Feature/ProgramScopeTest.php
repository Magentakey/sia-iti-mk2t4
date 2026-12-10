<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Pembatasan prodi pada mata kuliah dan kelas (STRIDE I-02 temuan 9, E-01, E-02). */
#[Group('stride')]
class ProgramScopeTest extends TestCase
{
    use RefreshDatabase;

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

    private function matkul(string $kode, ?StudyProgram $prodi = null): Course
    {
        return Course::create(['code' => $kode, 'name' => 'MK '.$kode, 'credits' => 3, 'study_program_id' => $prodi?->id]);
    }

    private function periode(): AcademicPeriod
    {
        return AcademicPeriod::firstOrCreate(['academic_year' => '2026/2027', 'semester' => 'ganjil'], ['status' => 'draft']);
    }

    private function dosen(): User
    {
        return User::where('username', 'dosen01')->firstOrFail();
    }

    private function kelas(Course $course, StudyProgram $prodi, string $nama = 'A'): ClassOffering
    {
        return ClassOffering::create([
            'course_id' => $course->id, 'period_id' => $this->periode()->id, 'lecturer_id' => $this->dosen()->id,
            'study_program_id' => $prodi->id, 'name' => $nama, 'quota' => 30,
        ]);
    }

    // ---- Mata kuliah ----

    public function test_staf_prodi_membuat_mata_kuliah_otomatis_milik_prodinya(): void
    {
        $this->masuk('stafprodi');

        $this->postJson('/api/v1/courses', ['code' => 'IF301', 'name' => 'Jaringan', 'credits' => 3])
            ->assertCreated()->assertJsonPath('data.studyProgramId', $this->ti->id);
        $this->postJson('/api/v1/courses', ['code' => 'IF302', 'name' => 'Basis Data', 'credits' => 3, 'studyProgramId' => $this->ti->id])
            ->assertCreated()->assertJsonPath('data.studyProgramId', $this->ti->id);
    }

    public function test_staf_prodi_tidak_bisa_membuat_mata_kuliah_prodi_lain_atau_umum(): void
    {
        $this->masuk('stafprodi');

        $this->postJson('/api/v1/courses', ['code' => 'SI301', 'name' => 'X', 'credits' => 3, 'studyProgramId' => $this->si->id])
            ->assertStatus(403)->assertJsonPath('error.type', 'forbidden');
        $this->postJson('/api/v1/courses', ['code' => 'UM301', 'name' => 'X', 'credits' => 3, 'studyProgramId' => null])
            ->assertStatus(403);
        $this->assertDatabaseCount('courses', 0);
    }

    public function test_staf_prodi_tanpa_prodi_tidak_bisa_menulis(): void
    {
        $tanpaProdi = User::factory()->create(['role' => Role::StafProdi, 'study_program_id' => null, 'username' => 'stafprodi-kosong']);
        $this->masuk($tanpaProdi);

        $this->postJson('/api/v1/courses', ['code' => 'IF301', 'name' => 'X', 'credits' => 3])->assertStatus(403);
        $umum = $this->matkul('UM101');
        $this->patchJson("/api/v1/courses/{$umum->id}", ['name' => 'Diubah'])->assertStatus(404);
    }

    public function test_staf_akademik_membuat_mata_kuliah_umum_atau_per_prodi(): void
    {
        $this->masuk('stafakademik');

        $this->postJson('/api/v1/courses', ['code' => 'UM101', 'name' => 'Pancasila', 'credits' => 2])
            ->assertCreated()->assertJsonPath('data.studyProgramId', null);
        $this->postJson('/api/v1/courses', ['code' => 'SI101', 'name' => 'Pengantar SI', 'credits' => 3, 'studyProgramId' => $this->si->id])
            ->assertCreated()->assertJsonPath('data.studyProgramId', $this->si->id);
        $this->postJson('/api/v1/courses', ['code' => 'XX101', 'name' => 'X', 'credits' => 3, 'studyProgramId' => '01HZZZZZZZZZZZZZZZZZZZZZZZ'])
            ->assertStatus(422);
    }

    public function test_staf_prodi_hanya_mengubah_mata_kuliah_prodinya_sisanya_404(): void
    {
        $milikTi = $this->matkul('IF101', $this->ti);
        $milikSi = $this->matkul('SI101', $this->si);
        $umum = $this->matkul('UM101');
        $this->masuk('stafprodi');

        $this->patchJson("/api/v1/courses/{$milikTi->id}", ['name' => 'Diubah'])->assertOk();
        foreach ([$milikSi, $umum] as $lain) {
            $this->patchJson("/api/v1/courses/{$lain->id}", ['name' => 'Diubah'])
                ->assertStatus(404)->assertJsonPath('error.type', 'not_found');
            $this->assertSame('MK '.$lain->code, $lain->fresh()->name);
        }
    }

    public function test_pindah_prodi_mata_kuliah_hanya_lintas_prodi_dan_tidak_bila_dipakai_prodi_lain(): void
    {
        $matkul = $this->matkul('IF101', $this->ti);

        $this->masuk('stafprodi');
        $this->patchJson("/api/v1/courses/{$matkul->id}", ['studyProgramId' => $this->si->id])->assertStatus(403);

        $this->masuk('stafakademik');
        $this->kelas($matkul, $this->ti);
        $this->patchJson("/api/v1/courses/{$matkul->id}", ['studyProgramId' => $this->si->id])
            ->assertStatus(422)->assertJsonValidationErrors(['studyProgramId'], 'error.details');
        $this->assertSame($this->ti->id, $matkul->fresh()->study_program_id);

        $bebas = $this->matkul('IF102', $this->ti);
        $this->patchJson("/api/v1/courses/{$bebas->id}", ['studyProgramId' => null])->assertOk()->assertJsonPath('data.studyProgramId', null);
    }

    public function test_daftar_mata_kuliah_per_prodi_memuat_prodi_itu_dan_yang_umum(): void
    {
        $this->matkul('IF101', $this->ti);
        $this->matkul('SI101', $this->si);
        $this->matkul('UM101');
        $this->masuk('mahasiswa01');

        $kode = fn (string $q) => collect($this->getJson("/api/v1/courses{$q}")->assertOk()->json('data'))->pluck('code')->sort()->values()->all();

        $this->assertSame(['IF101', 'SI101', 'UM101'], $kode(''));
        $this->assertSame(['IF101', 'UM101'], $kode("?studyProgramId={$this->ti->id}"));
        $this->getJson('/api/v1/courses?studyProgramId=bukan-ulid')->assertStatus(422);
    }

    // ---- Kelas ----

    public function test_kelas_staf_prodi_selalu_milik_prodinya_dan_prodi_lain_ditolak(): void
    {
        $umum = $this->matkul('UM101');
        $periode = $this->periode();
        $this->masuk('stafprodi');
        $base = ['courseId' => $umum->id, 'periodId' => $periode->id, 'lecturerId' => $this->dosen()->id, 'name' => 'A', 'quota' => 30];

        $this->postJson('/api/v1/class-offerings', $base)->assertCreated()->assertJsonPath('data.studyProgramId', $this->ti->id);
        $this->postJson('/api/v1/class-offerings', ['name' => 'B', 'studyProgramId' => $this->si->id] + $base)->assertStatus(403);
        $this->assertDatabaseCount('class_offerings', 1);
    }

    public function test_kelas_dari_mata_kuliah_prodi_lain_ditolak_tetapi_mata_kuliah_umum_boleh(): void
    {
        $milikSi = $this->matkul('SI101', $this->si);
        $periode = $this->periode();
        $this->masuk('stafprodi');
        $base = ['periodId' => $periode->id, 'lecturerId' => $this->dosen()->id, 'name' => 'A', 'quota' => 30];

        $this->postJson('/api/v1/class-offerings', ['courseId' => $milikSi->id] + $base)
            ->assertStatus(422)->assertJsonValidationErrors(['courseId'], 'error.details');

        $this->masuk('stafakademik');
        $this->postJson('/api/v1/class-offerings', ['courseId' => $milikSi->id, 'studyProgramId' => $this->ti->id] + $base)->assertStatus(422);
        $this->postJson('/api/v1/class-offerings', ['courseId' => $milikSi->id] + $base)
            ->assertCreated()->assertJsonPath('data.studyProgramId', $this->si->id);
    }

    public function test_prodi_kelas_staf_akademik_dari_input_lalu_mata_kuliah_lalu_dosen(): void
    {
        $umum = $this->matkul('UM101');
        $periode = $this->periode();
        $this->masuk('stafakademik');
        $base = ['courseId' => $umum->id, 'periodId' => $periode->id, 'lecturerId' => $this->dosen()->id, 'quota' => 30];

        $this->postJson('/api/v1/class-offerings', ['name' => 'A', 'studyProgramId' => $this->si->id] + $base)
            ->assertCreated()->assertJsonPath('data.studyProgramId', $this->si->id);
        $this->postJson('/api/v1/class-offerings', ['name' => 'B'] + $base)
            ->assertCreated()->assertJsonPath('data.studyProgramId', $this->ti->id);
    }

    public function test_kelas_tanpa_prodi_dari_mana_pun_ditolak(): void
    {
        $umum = $this->matkul('UM101');
        $tanpaProdi = User::factory()->create(['role' => Role::Dosen, 'study_program_id' => null, 'username' => 'dosen-bebas']);
        $this->masuk('stafakademik');

        $this->postJson('/api/v1/class-offerings', [
            'courseId' => $umum->id, 'periodId' => $this->periode()->id, 'lecturerId' => $tanpaProdi->id, 'name' => 'A', 'quota' => 30,
        ])->assertStatus(422)->assertJsonValidationErrors(['studyProgramId'], 'error.details');
    }

    public function test_staf_prodi_hanya_mengubah_kelas_prodinya_sisanya_404(): void
    {
        $milikTi = $this->kelas($this->matkul('IF101', $this->ti), $this->ti);
        $milikSi = $this->kelas($this->matkul('SI101', $this->si), $this->si);

        $this->masuk('stafprodi');
        $this->patchJson("/api/v1/class-offerings/{$milikTi->id}", ['quota' => 35])->assertOk()->assertJsonPath('data.quota', 35);
        $this->patchJson("/api/v1/class-offerings/{$milikSi->id}", ['quota' => 35])->assertStatus(404);
        $this->assertSame(30, $milikSi->fresh()->quota);

        $this->masuk($this->stafSi());
        $this->patchJson("/api/v1/class-offerings/{$milikTi->id}", ['quota' => 10])->assertStatus(404);
        $this->patchJson("/api/v1/class-offerings/{$milikSi->id}", ['quota' => 10])->assertOk();
    }

    public function test_prodi_kelas_tidak_bisa_diubah_setelah_dibuat(): void
    {
        $kelas = $this->kelas($this->matkul('IF101', $this->ti), $this->ti);
        $this->masuk('stafakademik');

        $this->patchJson("/api/v1/class-offerings/{$kelas->id}", ['studyProgramId' => $this->si->id])
            ->assertStatus(422)->assertJsonValidationErrors(['studyProgramId'], 'error.details');
        $this->assertSame($this->ti->id, $kelas->fresh()->study_program_id);
    }

    public function test_ganti_mata_kuliah_kelas_ke_prodi_lain_ditolak(): void
    {
        $kelas = $this->kelas($this->matkul('IF101', $this->ti), $this->ti);
        $milikSi = $this->matkul('SI101', $this->si);
        $this->masuk('stafakademik');

        $this->patchJson("/api/v1/class-offerings/{$kelas->id}", ['courseId' => $milikSi->id])
            ->assertStatus(422)->assertJsonValidationErrors(['courseId'], 'error.details');
    }

    public function test_daftar_kelas_bisa_disaring_per_prodi(): void
    {
        $this->kelas($this->matkul('IF101', $this->ti), $this->ti);
        $this->kelas($this->matkul('SI101', $this->si), $this->si, 'B');
        $this->masuk('stafakademik');

        $this->getJson('/api/v1/class-offerings')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("/api/v1/class-offerings?studyProgramId={$this->si->id}")->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.studyProgramId', $this->si->id);
        $this->getJson('/api/v1/class-offerings?studyProgramId=bukan-ulid')->assertStatus(422);

        // Mahasiswa (TI) hanya melihat kelas prodinya; menyaring prodi lain tidak membuka apa pun.
        $this->masuk('mahasiswa01');
        $this->getJson('/api/v1/class-offerings')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.studyProgramId', $this->ti->id);
        $this->getJson("/api/v1/class-offerings?studyProgramId={$this->si->id}")->assertOk()->assertJsonCount(0, 'data');
    }
}
