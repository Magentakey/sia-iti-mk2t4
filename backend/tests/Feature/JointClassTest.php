<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\Room;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Kelas gabungan lintas prodi: pembuatan, pemilihan di KRS, cakupan Staf Prodi, ruang, dan daftar peserta (v1.70.0). */
class JointClassTest extends TestCase
{
    use RefreshDatabase;

    private StudyProgram $ti;

    private StudyProgram $si;

    private StudyProgram $km;

    private AcademicPeriod $period;

    private User $dosen;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->ti = StudyProgram::where('code', 'TI')->firstOrFail();
        $this->si = StudyProgram::where('code', 'SI')->firstOrFail();
        $this->km = StudyProgram::create(['code' => 'KM', 'name' => 'Kimia']);
        $this->period = AcademicPeriod::create([
            'academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif',
            'krs_open_at' => now()->subDay(), 'krs_close_at' => now()->addDay(),
        ]);
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->masuk('stafakademik');
    }

    private function masuk(string|User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(is_string($user) ? User::where('username', $user)->firstOrFail() : $user);
    }

    private function mahasiswa(StudyProgram $prodi, string $username): User
    {
        return User::factory()->create(['role' => Role::Mahasiswa, 'username' => $username, 'study_program_id' => $prodi->id]);
    }

    private function mataKuliah(?StudyProgram $prodi = null): Course
    {
        return Course::create(['code' => 'JC'.(++$this->seq), 'name' => 'MK JC'.$this->seq, 'credits' => 3, 'study_program_id' => $prodi?->id]);
    }

    /** Kelas gabungan TI + SI lewat API. */
    private function gabungan(?Course $mk = null, array $prodi = []): ClassOffering
    {
        $mk ??= $this->mataKuliah();
        $res = $this->postJson('/api/v1/class-offerings', [
            'courseId' => $mk->id, 'periodId' => $this->period->id, 'lecturerId' => $this->dosen->id,
            'name' => 'G', 'quota' => 40, 'isJoint' => true, 'programIds' => $prodi ?: [$this->ti->id, $this->si->id],
        ])->assertStatus(201);

        return ClassOffering::findOrFail($res->json('data.id'));
    }

    public function test_staf_akademik_membuat_kelas_gabungan_dan_validasinya(): void
    {
        $mk = $this->mataKuliah();
        $dasar = ['courseId' => $mk->id, 'periodId' => $this->period->id, 'lecturerId' => $this->dosen->id, 'name' => 'G', 'quota' => 40];

        $this->postJson('/api/v1/class-offerings', $dasar + ['isJoint' => true, 'programIds' => [$this->ti->id, $this->si->id]])
            ->assertStatus(201)
            ->assertJsonPath('data.isJoint', true)->assertJsonPath('data.studyProgramId', null)
            ->assertJsonPath('data.programCodes', ['SI', 'TI']);
        $this->assertDatabaseHas('class_offerings', ['course_id' => $mk->id, 'is_joint' => true, 'study_program_id' => null]);
        $this->assertSame(2, DB::table('class_offering_programs')->count());

        $dasar['name'] = 'H';
        $this->postJson('/api/v1/class-offerings', $dasar + ['isJoint' => true])->assertStatus(422)->assertJsonPath('error.details.programIds.0', 'Pilih minimal dua prodi peserta kelas gabungan.');
        $this->postJson('/api/v1/class-offerings', $dasar + ['isJoint' => true, 'programIds' => [$this->ti->id]])->assertStatus(422);
        $this->postJson('/api/v1/class-offerings', $dasar + ['isJoint' => true, 'programIds' => [$this->ti->id, $this->si->id], 'studyProgramId' => $this->ti->id])->assertStatus(422);
        $this->postJson('/api/v1/class-offerings', $dasar + ['programIds' => [$this->ti->id, $this->si->id]])->assertStatus(422);
        $milikKm = $this->mataKuliah($this->km);
        $this->postJson('/api/v1/class-offerings', ['courseId' => $milikKm->id] + $dasar + ['isJoint' => true, 'programIds' => [$this->ti->id, $this->si->id]])
            ->assertStatus(422)->assertJsonPath('error.details.courseId.0', 'Mata kuliah ini milik prodi yang bukan peserta kelas gabungan.');

        $this->masuk('stafprodi');
        $this->postJson('/api/v1/class-offerings', $dasar + ['isJoint' => true, 'programIds' => [$this->ti->id, $this->si->id]])->assertStatus(403);
    }

    public function test_mahasiswa_prodi_peserta_memilih_kelas_gabungan_prodi_lain_ditolak(): void
    {
        $kelas = $this->gabungan();
        $ti = User::where('username', 'mahasiswa01')->firstOrFail();
        $si = $this->mahasiswa($this->si, 'mhs-si');
        $km = $this->mahasiswa($this->km, 'mhs-km');

        foreach ([$ti, $si] as $mhs) {
            $this->masuk($mhs);
            $this->getJson('/api/v1/krs/mine/options')->assertOk()->assertJsonFragment(['id' => $kelas->id, 'isJoint' => true, 'jointPrograms' => ['SI', 'TI']]);
            $this->getJson("/api/v1/class-offerings/{$kelas->id}")->assertOk();
            $this->putJson('/api/v1/krs/mine/classes', ['classIds' => [$kelas->id]])->assertOk();
        }

        $this->masuk($km);
        $this->getJson('/api/v1/krs/mine/options')->assertOk()->assertJsonMissing(['id' => $kelas->id]);
        $this->getJson("/api/v1/class-offerings/{$kelas->id}")->assertStatus(404);
        $this->getJson("/api/v1/class-offerings/{$kelas->id}/schedules")->assertStatus(404);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => [$kelas->id]])
            ->assertStatus(422)->assertJsonPath('error.details', ['classIds.0' => ['Kelas ini bukan untuk program studi Anda.']]);
        $this->assertSame(2, DB::table('krs_items')->where('class_id', $kelas->id)->count());
    }

    public function test_staf_prodi_tidak_mengatur_kelas_gabungan_staf_akademik_boleh(): void
    {
        $kelas = $this->gabungan();
        $umum = Room::create(['code' => 'JC-U2', 'name' => 'Umum 2', 'capacity' => 60]);
        $slot = ['slots' => [['day' => 3, 'startTime' => '08:00', 'endTime' => '10:30', 'roomId' => $umum->id]]];

        $this->masuk('stafprodi');
        $this->patchJson("/api/v1/class-offerings/{$kelas->id}", ['quota' => 50])->assertStatus(404);
        $this->putJson("/api/v1/class-offerings/{$kelas->id}/schedules", $slot)->assertStatus(404);

        $this->masuk('stafakademik');
        $this->patchJson("/api/v1/class-offerings/{$kelas->id}", ['quota' => 50])->assertOk()->assertJsonPath('data.quota', 50);
        $this->putJson("/api/v1/class-offerings/{$kelas->id}/schedules", $slot)->assertOk();
        $this->patchJson("/api/v1/class-offerings/{$kelas->id}", ['isJoint' => false])->assertStatus(422);
    }

    public function test_kelas_gabungan_hanya_boleh_di_ruang_umum(): void
    {
        // Mata kuliah milik TI pun, bila kelasnya gabungan, tidak boleh memakai ruang milik TI.
        $kelas = $this->gabungan($this->mataKuliah($this->ti));
        $umum = Room::create(['code' => 'JC-U1', 'name' => 'Umum', 'capacity' => 60]);
        $labTi = Room::create(['code' => 'JC-T1', 'name' => 'Lab TI', 'capacity' => 60, 'study_program_id' => $this->ti->id]);
        $slot = fn (Room $r) => ['slots' => [['day' => 2, 'startTime' => '08:00', 'endTime' => '10:30', 'roomId' => $r->id]]];

        $this->putJson("/api/v1/class-offerings/{$kelas->id}/schedules", $slot($labTi))
            ->assertStatus(422)->assertJsonPath('error.details', ['slots.0.roomId' => ['Ruang JC-T1 milik prodi TI. Hubungi Staf Prodi TI untuk meminjam.']]);
        $this->putJson("/api/v1/class-offerings/{$kelas->id}/schedules", $slot($umum))->assertOk();
    }

    public function test_daftar_prodi_peserta_diubah_selama_tidak_ada_peserta_aktif(): void
    {
        $kelas = $this->gabungan();
        $si = $this->mahasiswa($this->si, 'mhs-si');
        $this->masuk($si);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => [$kelas->id]])->assertOk();

        $this->masuk('stafakademik');
        $url = "/api/v1/class-offerings/{$kelas->id}";
        // Draf tidak menahan kursi: SI boleh dikeluarkan; KM ditambahkan.
        $this->patchJson($url, ['programIds' => [$this->ti->id, $this->km->id]])->assertOk()->assertJsonPath('data.programCodes', ['KM', 'TI']);
        $this->patchJson($url, ['programIds' => [$this->ti->id, $this->si->id]])->assertOk();

        DB::table('krs')->where('student_id', $si->id)->update(['status' => 'diajukan']);
        $this->patchJson($url, ['programIds' => [$this->ti->id, $this->km->id]])
            ->assertStatus(422)->assertJsonPath('error.details.programIds.0', 'Prodi yang mahasiswanya sudah mengambil kelas ini tidak dapat dikeluarkan.');
        $this->patchJson($url, ['programIds' => [$this->ti->id]])->assertStatus(422);

        $biasa = ClassOffering::create(['course_id' => $this->mataKuliah($this->ti)->id, 'period_id' => $this->period->id, 'lecturer_id' => $this->dosen->id, 'study_program_id' => $this->ti->id, 'name' => 'A', 'quota' => 30]);
        $this->patchJson("/api/v1/class-offerings/{$biasa->id}", ['programIds' => [$this->ti->id, $this->si->id]])->assertStatus(422);
    }
}
