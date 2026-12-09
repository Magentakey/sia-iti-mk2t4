<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AdvisorAssignment;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Daftar mahasiswa untuk penugasan Dosen PA: hak akses, scope prodi, filter (E-01, I-02, I-03). */
#[Group('stride')]
class StudentListTest extends TestCase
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

    public function test_daftar_mahasiswa_butuh_login(): void
    {
        $this->getJson('/api/v1/students')->assertStatus(401);
    }

    public static function peranan(): array
    {
        return ['admin' => ['admin', true], 'stafakademik' => ['stafakademik', true], 'stafprodi' => ['stafprodi', true],
            'pimpinan' => ['pimpinan', false], 'dosen01' => ['dosen01', false], 'mahasiswa01' => ['mahasiswa01', false]];
    }

    #[DataProvider('peranan')]
    public function test_e01_daftar_mahasiswa_sesuai_matriks(string $username, bool $boleh): void
    {
        $this->masuk($username);

        $this->getJson('/api/v1/students')->assertStatus($boleh ? 200 : 403);
    }

    public function test_i02_staf_prodi_hanya_melihat_mahasiswa_prodinya(): void
    {
        $this->buat(Role::Mahasiswa, $this->si, 'mhs-si');

        $this->masuk('stafakademik');
        $semua = collect($this->getJson('/api/v1/students')->assertOk()->json('data'))->pluck('studyProgramId')->unique()->all();
        $this->assertContains($this->si->id, $semua);

        $this->masuk('stafprodi'); // prodi TI
        $res = $this->getJson('/api/v1/students')->assertOk();
        $this->assertSame([$this->ti->id], collect($res->json('data'))->pluck('studyProgramId')->unique()->values()->all());

        // Filter ke prodi lain tidak membuka datanya.
        $this->getJson("/api/v1/students?studyProgramId={$this->si->id}")->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_i02_staf_prodi_tanpa_prodi_tidak_melihat_siapa_pun(): void
    {
        $this->buat(Role::Mahasiswa, null, 'mhs-tanpa-prodi');
        $stafTanpaProdi = $this->buat(Role::StafProdi, null, 'staf-tanpa-prodi');

        $this->masuk($stafTanpaProdi);

        $this->getJson('/api/v1/students')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_hanya_mahasiswa_aktif_dan_menampilkan_dosen_pa_aktif(): void
    {
        $this->buat(Role::Mahasiswa, $this->ti, 'mhs-off', ['status' => 'nonaktif']);
        $mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        $lama = User::where('username', 'dosen01')->firstOrFail();
        $baru = $this->buat(Role::Dosen, $this->ti, 'dosen02');
        AdvisorAssignment::create(['student_id' => $mhs->id, 'lecturer_id' => $lama->id, 'started_at' => now()->subDay(), 'ended_at' => now()]);
        $aktif = AdvisorAssignment::create(['student_id' => $mhs->id, 'lecturer_id' => $baru->id, 'started_at' => now()]);

        $this->masuk('stafakademik');
        $data = collect($this->getJson('/api/v1/students?perPage=100')->assertOk()->json('data'));

        $this->assertNull($data->firstWhere('name', User::where('username', 'mhs-off')->value('name')));
        $baris = $data->firstWhere('id', $mhs->id);
        $this->assertSame($aktif->id, $baris['advisorAssignmentId']);
        $this->assertSame($baru->id, $baris['advisorId']);
        $this->assertSame($baru->name, $baris['advisorName']);
    }

    public function test_filter_advisor_ada_dan_tanpa_serta_pencarian(): void
    {
        $mhs = User::where('username', 'mahasiswa01')->firstOrFail();
        $lain = $this->buat(Role::Mahasiswa, $this->ti, 'mhs-lain', ['name' => 'Zulkarnain Unik']);
        AdvisorAssignment::create(['student_id' => $mhs->id, 'lecturer_id' => User::where('username', 'dosen01')->value('id'), 'started_at' => now()]);

        $this->masuk('stafakademik');

        $ada = collect($this->getJson('/api/v1/students?advisor=ada')->assertOk()->json('data'))->pluck('id')->all();
        $tanpa = collect($this->getJson('/api/v1/students?advisor=tanpa&perPage=100')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertSame([$mhs->id], $ada);
        $this->assertContains($lain->id, $tanpa);
        $this->assertNotContains($mhs->id, $tanpa);

        $this->getJson('/api/v1/students?q=zulkarnain')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $lain->id);
        $this->getJson('/api/v1/students?advisor=salah')->assertStatus(422);
    }

    public function test_i03_respons_mahasiswa_hanya_field_yang_disepakati(): void
    {
        $this->masuk('stafakademik');
        $res = $this->getJson('/api/v1/students')->assertOk();

        $this->assertEqualsCanonicalizing(
            ['id', 'name', 'identityNumber', 'studyProgramId', 'advisorAssignmentId', 'advisorId', 'advisorName'],
            array_keys($res->json('data.0')),
        );
        $teks = strtolower($res->getContent());
        $this->assertStringNotContainsString('password', $teks);
        $this->assertStringNotContainsString('email', $teks);
    }

    public function test_daftar_dosen_bisa_difilter_per_prodi(): void
    {
        $dosenSi = $this->buat(Role::Dosen, $this->si, 'dosen-si');

        $this->masuk('stafprodi');

        $res = $this->getJson("/api/v1/lecturers?studyProgramId={$this->si->id}")->assertOk();
        $this->assertSame([$dosenSi->id], collect($res->json('data'))->pluck('id')->all());
        $this->assertEqualsCanonicalizing(['id', 'name'], array_keys($res->json('data.0')));

        $ti = collect($this->getJson("/api/v1/lecturers?studyProgramId={$this->ti->id}")->assertOk()->json('data'))->pluck('id')->all();
        $this->assertNotContains($dosenSi->id, $ti);
    }
}
