<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AdvisorAssignment;
use App\Models\AuditLog;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Kaprodi dan Dosen PA: relasi dihitung server, BR-16, scope Staf Prodi (E-01, E-02, I-02, R-01). */
#[Group('stride')]
class AcademicRelationTest extends TestCase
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

    private function buat(Role $role, ?StudyProgram $prodi, string $username, array $o = []): User
    {
        return User::factory()->create($o + [
            'role' => $role, 'username' => $username, 'study_program_id' => $prodi?->id,
        ]);
    }

    private function dosenTi(string $username = 'dosen02'): User
    {
        return $this->buat(Role::Dosen, $this->ti, $username);
    }

    private function mhs(StudyProgram $prodi, string $username): User
    {
        return $this->buat(Role::Mahasiswa, $prodi, $username);
    }

    private function tetapkan(User $mhs, User $dosen)
    {
        return $this->postJson('/api/v1/advisor-assignments', ['studentId' => $mhs->id, 'lecturerId' => $dosen->id]);
    }

    private function jadikanKaprodi(StudyProgram $prodi, ?User $dosen)
    {
        return $this->putJson("/api/v1/study-programs/{$prodi->id}/head", ['lecturerId' => $dosen?->id]);
    }

    // ---- E-01: hak akses ----

    public static function perananKaprodi(): array
    {
        return ['admin' => ['admin', true], 'stafakademik' => ['stafakademik', true], 'stafprodi' => ['stafprodi', false],
            'pimpinan' => ['pimpinan', false], 'dosen01' => ['dosen01', false], 'mahasiswa01' => ['mahasiswa01', false]];
    }

    #[DataProvider('perananKaprodi')]
    public function test_e01_penetapan_kaprodi_sesuai_matriks(string $username, bool $boleh): void
    {
        $this->masuk($username);

        $res = $this->jadikanKaprodi($this->ti, User::where('username', 'dosen01')->first());

        $boleh ? $res->assertOk() : $res->assertStatus(403);
        $this->assertSame($boleh, $this->ti->fresh()->head_id !== null);
    }

    public static function perananPa(): array
    {
        return ['admin' => ['admin', true, false], 'stafakademik' => ['stafakademik', true, true], 'stafprodi' => ['stafprodi', true, true],
            'pimpinan' => ['pimpinan', false, false], 'dosen01' => ['dosen01', false, false], 'mahasiswa01' => ['mahasiswa01', false, false]];
    }

    #[DataProvider('perananPa')]
    public function test_e01_penugasan_dosen_pa_sesuai_matriks(string $username, bool $bacaBoleh, bool $kelolaBoleh): void
    {
        $this->masuk($username);

        $this->getJson('/api/v1/advisor-assignments')->assertStatus($bacaBoleh ? 200 : 403);

        $res = $this->tetapkan(User::where('username', 'mahasiswa01')->first(), User::where('username', 'dosen01')->first());
        $kelolaBoleh ? $res->assertStatus(201) : $res->assertStatus(403);
        $this->assertSame($kelolaBoleh ? 1 : 0, AdvisorAssignment::count());
    }

    public function test_penugasan_butuh_login(): void
    {
        $this->getJson('/api/v1/advisor-assignments')->assertStatus(401);
        $this->postJson('/api/v1/advisor-assignments', [])->assertStatus(401);
        $this->putJson("/api/v1/study-programs/{$this->ti->id}/head", [])->assertStatus(401);
    }

    // ---- Kaprodi ----

    public function test_kaprodi_ditetapkan_dan_dilepas_serta_terhitung_di_me(): void
    {
        $dosen = User::where('username', 'dosen01')->first();
        $this->masuk('stafakademik');

        $this->jadikanKaprodi($this->ti, $dosen)->assertOk()
            ->assertJsonPath('data.headId', $dosen->id)->assertJsonPath('data.headName', $dosen->name);
        $this->getJson("/api/v1/study-programs/{$this->ti->id}")->assertJsonPath('data.headId', $dosen->id);

        $this->masuk($dosen);
        $this->getJson('/api/v1/me')->assertJsonPath('data.relations.isKaprodi', true)->assertJsonPath('data.relations.isDosenPa', false);

        $this->masuk('stafakademik');
        $this->jadikanKaprodi($this->ti, null)->assertOk()->assertJsonPath('data.headId', null);
        $this->masuk($dosen);
        $this->getJson('/api/v1/me')->assertJsonPath('data.relations.isKaprodi', false);
    }

    public function test_kaprodi_harus_dosen_aktif_dari_prodi_itu(): void
    {
        $this->masuk('stafakademik');

        $nonaktif = $this->buat(Role::Dosen, $this->ti, 'dosen-off', ['status' => 'nonaktif']);
        $prodiLain = $this->buat(Role::Dosen, $this->si, 'dosen-si');
        $mahasiswa = User::where('username', 'mahasiswa01')->first();

        foreach ([$nonaktif->id, $prodiLain->id, $mahasiswa->id, '01TIDAKADA'] as $id) {
            $this->putJson("/api/v1/study-programs/{$this->ti->id}/head", ['lecturerId' => $id])
                ->assertStatus(422)->assertJsonValidationErrors(['lecturerId'], 'error.details');
        }
        $this->putJson("/api/v1/study-programs/{$this->ti->id}/head", [])->assertStatus(422);
        $this->assertNull($this->ti->fresh()->head_id);
    }

    public function test_e02_head_id_tidak_bisa_diisi_lewat_endpoint_program_studi(): void
    {
        $dosen = User::where('username', 'dosen01')->first();
        $this->masuk('stafakademik');

        $this->patchJson("/api/v1/study-programs/{$this->ti->id}", ['name' => 'Baru', 'headId' => $dosen->id, 'head_id' => $dosen->id])->assertOk();
        $this->postJson('/api/v1/study-programs', ['code' => 'MI', 'name' => 'Manajemen', 'head_id' => $dosen->id])->assertStatus(201);

        $this->assertNull($this->ti->fresh()->head_id);
        $this->assertNull(StudyProgram::where('code', 'MI')->first()->head_id);
    }

    // ---- BR-16 ----

    public function test_e02_br16_dosen_pa_tidak_bisa_menjadi_kaprodi(): void
    {
        $dosen = User::where('username', 'dosen01')->first();
        $this->masuk('stafakademik');
        $this->tetapkan(User::where('username', 'mahasiswa01')->first(), $dosen)->assertStatus(201);

        $this->jadikanKaprodi($this->ti, $dosen)->assertStatus(422)->assertJsonValidationErrors(['lecturerId'], 'error.details');

        $this->assertNull($this->ti->fresh()->head_id);
    }

    public function test_e02_br16_kaprodi_tidak_bisa_menjadi_dosen_pa(): void
    {
        $dosen = User::where('username', 'dosen01')->first();
        $this->masuk('stafakademik');
        $this->jadikanKaprodi($this->ti, $dosen)->assertOk();

        $this->tetapkan(User::where('username', 'mahasiswa01')->first(), $dosen)
            ->assertStatus(422)->assertJsonValidationErrors(['lecturerId'], 'error.details');

        $this->assertSame(0, AdvisorAssignment::count());
    }

    public function test_br16_berlaku_lagi_setelah_penugasan_diakhiri_atau_jabatan_dilepas(): void
    {
        $dosen = User::where('username', 'dosen01')->first();
        $mhs = User::where('username', 'mahasiswa01')->first();
        $this->masuk('stafakademik');

        $id = $this->tetapkan($mhs, $dosen)->json('data.id');
        $this->postJson("/api/v1/advisor-assignments/{$id}/end")->assertOk();
        $this->jadikanKaprodi($this->ti, $dosen)->assertOk();

        $this->jadikanKaprodi($this->ti, null)->assertOk();
        $this->tetapkan($mhs, $dosen)->assertStatus(201);
    }

    // ---- Dosen PA ----

    public function test_tetapkan_dosen_pa_tercatat_dan_terhitung_di_me_dan_login(): void
    {
        $dosen = User::where('username', 'dosen01')->first();
        $mhs = User::where('username', 'mahasiswa01')->first();
        $this->masuk('stafprodi');

        $this->tetapkan($mhs, $dosen)->assertStatus(201)
            ->assertJsonPath('data.studentName', $mhs->name)->assertJsonPath('data.lecturerName', $dosen->name)
            ->assertJsonPath('data.endedAt', null);

        $this->masuk($dosen);
        $this->getJson('/api/v1/me')->assertJsonPath('data.relations.isDosenPa', true)->assertJsonPath('data.relations.isKaprodi', false);

        $this->flushHeaders();
        $this->postJson('/api/v1/auth/login', ['username' => 'dosen01', 'password' => 'password'])
            ->assertOk()->assertJsonPath('data.user.relations.isDosenPa', true);

        $this->masuk($mhs);
        $this->getJson('/api/v1/me')->assertJsonPath('data.relations.isDosenPa', false);
    }

    public function test_validasi_penugasan(): void
    {
        $this->masuk('stafakademik');
        $dosen = User::where('username', 'dosen01')->first();
        $mhs = User::where('username', 'mahasiswa01')->first();

        $this->postJson('/api/v1/advisor-assignments', [])->assertStatus(422)->assertJsonValidationErrors(['studentId', 'lecturerId'], 'error.details');

        // mahasiswa bukan mahasiswa / nonaktif / tidak ada
        $this->tetapkan($dosen, $dosen)->assertStatus(422)->assertJsonValidationErrors(['studentId'], 'error.details');
        $off = $this->buat(Role::Mahasiswa, $this->ti, 'mhs-off', ['status' => 'nonaktif']);
        $this->tetapkan($off, $dosen)->assertStatus(422)->assertJsonValidationErrors(['studentId'], 'error.details');
        $this->postJson('/api/v1/advisor-assignments', ['studentId' => '01TIDAKADA', 'lecturerId' => $dosen->id])->assertStatus(422);

        // dosen bukan dosen / nonaktif / beda prodi
        $this->tetapkan($mhs, $mhs)->assertStatus(422)->assertJsonValidationErrors(['lecturerId'], 'error.details');
        $dosenOff = $this->buat(Role::Dosen, $this->ti, 'dosen-off', ['status' => 'nonaktif']);
        $this->tetapkan($mhs, $dosenOff)->assertStatus(422)->assertJsonValidationErrors(['lecturerId'], 'error.details');
        $dosenSi = $this->buat(Role::Dosen, $this->si, 'dosen-si');
        $this->tetapkan($mhs, $dosenSi)->assertStatus(422)->assertJsonValidationErrors(['lecturerId'], 'error.details');

        $this->assertSame(0, AdvisorAssignment::count());
    }

    public function test_ganti_dosen_pa_mengakhiri_yang_lama_dan_riwayat_tersimpan(): void
    {
        $lama = User::where('username', 'dosen01')->first();
        $baru = $this->dosenTi();
        $mhs = User::where('username', 'mahasiswa01')->first();
        $this->masuk('stafakademik');

        $this->tetapkan($mhs, $lama)->assertStatus(201);
        $this->tetapkan($mhs, $lama)->assertStatus(422)->assertJsonValidationErrors(['lecturerId'], 'error.details');
        $this->tetapkan($mhs, $baru)->assertStatus(201);

        $this->assertSame(1, AdvisorAssignment::whereNull('ended_at')->count());
        $this->assertSame($baru->id, AdvisorAssignment::whereNull('ended_at')->first()->lecturer_id);
        $this->getJson('/api/v1/advisor-assignments')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/advisor-assignments?status=semua')->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/advisor-assignments?status=selesai')->assertJsonCount(1, 'data')->assertJsonPath('data.0.lecturerId', $lama->id);
        $this->getJson("/api/v1/advisor-assignments?lecturerId={$baru->id}")->assertJsonCount(1, 'data');

        $log = AuditLog::where('action', 'advisor.assign')->latest('id')->first();
        $this->assertSame($lama->id, $log->old_values['lecturerId']);
        $this->assertSame($baru->id, $log->new_values['lecturerId']);
    }

    public function test_akhiri_penugasan(): void
    {
        $dosen = User::where('username', 'dosen01')->first();
        $this->masuk('stafakademik');
        $id = $this->tetapkan(User::where('username', 'mahasiswa01')->first(), $dosen)->json('data.id');

        $this->postJson("/api/v1/advisor-assignments/{$id}/end")->assertOk()->assertJsonPath('data.endedAt', fn ($v) => $v !== null);
        $this->postJson("/api/v1/advisor-assignments/{$id}/end")->assertStatus(409)->assertJsonPath('error.type', 'conflict');
        $this->postJson('/api/v1/advisor-assignments/01TIDAKADA/end')->assertStatus(404);

        $this->masuk($dosen);
        $this->getJson('/api/v1/me')->assertJsonPath('data.relations.isDosenPa', false);
        $this->assertTrue(AuditLog::where('action', 'advisor.end')->exists());
    }

    public function test_e02_field_asing_pada_penugasan_diabaikan(): void
    {
        $this->masuk('stafakademik');
        $dosen = User::where('username', 'dosen01')->first();
        $admin = User::where('username', 'admin')->first();

        $id = $this->postJson('/api/v1/advisor-assignments', [
            'studentId' => User::where('username', 'mahasiswa01')->value('id'), 'lecturerId' => $dosen->id,
            'id' => 'palsu', 'endedAt' => '2020-01-01T00:00:00Z', 'ended_at' => '2020-01-01 00:00:00',
            'startedAt' => '2000-01-01T00:00:00Z', 'assigned_by' => $admin->id,
        ])->assertStatus(201)->json('data.id');

        $row = AdvisorAssignment::findOrFail($id);
        $this->assertNull($row->ended_at);
        $this->assertSame(now()->year, $row->started_at->year);
        $this->assertSame(User::where('username', 'stafakademik')->value('id'), $row->assigned_by);
    }

    public function test_database_menolak_dua_dosen_pa_aktif_untuk_satu_mahasiswa(): void
    {
        $mhs = User::where('username', 'mahasiswa01')->first();
        $a = User::where('username', 'dosen01')->first();
        $b = $this->dosenTi();
        AdvisorAssignment::create(['student_id' => $mhs->id, 'lecturer_id' => $a->id]);

        $this->expectException(QueryException::class);
        AdvisorAssignment::create(['student_id' => $mhs->id, 'lecturer_id' => $b->id]);
    }

    // ---- I-02: scope prodi ----

    public function test_i02_staf_prodi_hanya_melihat_penugasan_prodinya(): void
    {
        $dosenTi = User::where('username', 'dosen01')->first();
        $dosenSi = $this->buat(Role::Dosen, $this->si, 'dosen-si');
        $this->masuk('stafakademik');
        $this->tetapkan(User::where('username', 'mahasiswa01')->first(), $dosenTi)->assertStatus(201);
        $this->tetapkan($this->mhs($this->si, 'mhs-si'), $dosenSi)->assertStatus(201);
        $this->getJson('/api/v1/advisor-assignments')->assertJsonCount(2, 'data');

        $this->masuk('stafprodi'); // prodi TI
        $res = $this->getJson('/api/v1/advisor-assignments?status=semua')->assertOk();
        $res->assertJsonCount(1, 'data')->assertJsonPath('data.0.lecturerId', $dosenTi->id);

        // Filter ke mahasiswa prodi lain tidak membuka datanya.
        $siId = User::where('username', 'mhs-si')->value('id');
        $this->getJson("/api/v1/advisor-assignments?studentId={$siId}")->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_i02_staf_prodi_tidak_bisa_menugaskan_atau_mengakhiri_di_prodi_lain(): void
    {
        $dosenSi = $this->buat(Role::Dosen, $this->si, 'dosen-si');
        $mhsSi = $this->mhs($this->si, 'mhs-si');
        $this->masuk('stafakademik');
        $idSi = $this->tetapkan($mhsSi, $dosenSi)->json('data.id');
        $mhsSi2 = $this->mhs($this->si, 'mhs-si2');

        $this->masuk('stafprodi'); // prodi TI
        $tidakAda = $this->postJson('/api/v1/advisor-assignments', ['studentId' => '01TIDAKADA', 'lecturerId' => $dosenSi->id]);
        $lain = $this->tetapkan($mhsSi2, $dosenSi);

        $lain->assertStatus(422)->assertJsonValidationErrors(['studentId'], 'error.details');
        // Jawabannya sama dengan mahasiswa yang memang tidak ada: keberadaan akun prodi lain tidak bocor.
        $this->assertSame($tidakAda->json('error.details.studentId'), $lain->json('error.details.studentId'));
        $this->assertNull(AdvisorAssignment::where('student_id', $mhsSi2->id)->first());

        $this->postJson("/api/v1/advisor-assignments/{$idSi}/end")->assertStatus(404);
        $this->assertNull(AdvisorAssignment::find($idSi)->ended_at);
    }

    public function test_i02_staf_akademik_dan_admin_lintas_prodi(): void
    {
        $dosenSi = $this->buat(Role::Dosen, $this->si, 'dosen-si');
        $this->masuk('stafakademik');
        $this->tetapkan($this->mhs($this->si, 'mhs-si'), $dosenSi)->assertStatus(201);

        $this->masuk('admin');
        $this->getJson('/api/v1/advisor-assignments')->assertOk()->assertJsonCount(1, 'data');
    }

    // ---- Konsistensi dengan pengelolaan akun ----

    public function test_akun_kaprodi_atau_dosen_pa_tidak_bisa_dinonaktifkan_diganti_role_atau_dipindah_prodi(): void
    {
        $kaprodi = User::where('username', 'dosen01')->first();
        $pa = $this->dosenTi();
        $this->masuk('stafakademik');
        $this->jadikanKaprodi($this->ti, $kaprodi)->assertOk();
        $this->tetapkan(User::where('username', 'mahasiswa01')->first(), $pa)->assertStatus(201);

        $this->masuk('admin');
        foreach ([$kaprodi, $pa] as $dosen) {
            $this->patchJson("/api/v1/users/{$dosen->id}", ['status' => 'nonaktif'])->assertStatus(422)->assertJsonValidationErrors(['status'], 'error.details');
            $this->patchJson("/api/v1/users/{$dosen->id}", ['role' => 'staf_prodi'])->assertStatus(422)->assertJsonValidationErrors(['role'], 'error.details');
            $this->patchJson("/api/v1/users/{$dosen->id}", ['studyProgramId' => $this->si->id])->assertStatus(422)->assertJsonValidationErrors(['studyProgramId'], 'error.details');
            $this->assertSame('aktif', $dosen->fresh()->status);
            $this->assertSame($this->ti->id, $dosen->fresh()->study_program_id);
        }
        // Nama tetap bisa diubah.
        $this->patchJson("/api/v1/users/{$pa->id}", ['name' => 'Nama Baru'])->assertOk();
    }

    public function test_mahasiswa_dinonaktifkan_mengakhiri_dosen_pa_aktifnya(): void
    {
        $mhs = User::where('username', 'mahasiswa01')->first();
        $this->masuk('stafakademik');
        $id = $this->tetapkan($mhs, User::where('username', 'dosen01')->first())->json('data.id');

        $this->masuk('admin');
        $this->patchJson("/api/v1/users/{$mhs->id}", ['status' => 'nonaktif'])->assertOk();

        $this->assertNotNull(AdvisorAssignment::find($id)->ended_at);
    }

    // ---- R-01 dan I-03 ----

    public function test_r01_penetapan_kaprodi_tercatat_dengan_nilai_lama_dan_baru(): void
    {
        $dosen = User::where('username', 'dosen01')->first();
        $this->masuk('stafakademik');
        $this->jadikanKaprodi($this->ti, $dosen)->assertOk();
        $this->jadikanKaprodi($this->ti, null)->assertOk();

        $logs = AuditLog::where('action', 'study_program.head_set')->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertNull($logs[0]->old_values['headId']);
        $this->assertSame($dosen->id, $logs[0]->new_values['headId']);
        $this->assertSame($dosen->id, $logs[1]->old_values['headId']);
        $this->assertNull($logs[1]->new_values['headId']);
    }

    public function test_i03_respons_penugasan_hanya_field_yang_disepakati(): void
    {
        $this->masuk('stafakademik');
        $res = $this->tetapkan(User::where('username', 'mahasiswa01')->first(), User::where('username', 'dosen01')->first())->assertStatus(201);

        $this->assertEqualsCanonicalizing(
            ['id', 'studentId', 'studentName', 'studentIdentityNumber', 'lecturerId', 'lecturerName', 'startedAt', 'endedAt'],
            array_keys($res->json('data')),
        );
        $this->assertStringNotContainsString('password', strtolower($res->getContent()));
    }

    public function test_relasi_false_untuk_role_selain_dosen(): void
    {
        $this->masuk('mahasiswa01');

        $this->getJson('/api/v1/me')->assertJsonPath('data.relations.isKaprodi', false)->assertJsonPath('data.relations.isDosenPa', false);
    }
}
