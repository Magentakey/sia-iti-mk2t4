<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\AdvisorAssignment;
use App\Models\AuditLog;
use App\Models\ClassGrade;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\GradeComponent;
use App\Models\GradeScore;
use App\Models\Krs;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\GradeScale;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** Nilai: komponen, input, kunci, KHS, koreksi pasca-kunci, dan pemakaiannya di KRS (BR-09, BR-11, T-01, E-01, I-01, R-02). */
#[Group('stride')]
class GradeTest extends TestCase
{
    use RefreshDatabase;

    private StudyProgram $ti;

    private StudyProgram $si;

    private AcademicPeriod $period;

    private User $dosen;     // pengampu

    private User $kaprodi;   // Kaprodi TI (Dosen; tidak memutuskan koreksi)

    private User $stafProdi; // Staf Prodi TI: memutuskan koreksi

    private User $m1;        // mahasiswa01, TI

    private User $m2;

    private int $seq = 0;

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
        $this->dosen = User::where('username', 'dosen01')->firstOrFail();
        $this->kaprodi = $this->akun(Role::Dosen, $this->ti, 'kaprodi-ti');
        $this->ti->forceFill(['head_id' => $this->kaprodi->id])->save();
        $this->stafProdi = $this->akun(Role::StafProdi, $this->ti, 'staf-prodi-ti');
        $this->m1 = User::where('username', 'mahasiswa01')->firstOrFail();
        $this->m2 = $this->akun(Role::Mahasiswa, $this->ti, 'mhs2');
        AdvisorAssignment::create(['student_id' => $this->m1->id, 'lecturer_id' => $this->dosen->id]);
        AdvisorAssignment::create(['student_id' => $this->m2->id, 'lecturer_id' => $this->dosen->id]);
    }

    // ---- Pembantu ----

    /** Nilai baru terbuka di KHS setelah kuesioner EDOM diisi: isi untuk semua nilai terkunci. */
    private function isiEdom(): static
    {
        foreach (DB::table('class_grades')->get(['student_id', 'class_id']) as $g) {
            DB::table('evaluation_responses')->insertOrIgnore(['id' => (string) Str::ulid(), 'student_id' => $g->student_id, 'class_id' => $g->class_id, 'answers' => json_encode(['materi' => 5])]);
        }

        return $this;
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

    private function mk(string $kode, int $sks = 3, ?StudyProgram $prodi = null): Course
    {
        return Course::create(['code' => $kode, 'name' => 'MK '.$kode, 'credits' => $sks, 'study_program_id' => ($prodi ?? $this->ti)->id]);
    }

    private function kelas(?Course $mk = null, ?User $dosen = null, ?AcademicPeriod $periode = null, ?StudyProgram $prodi = null): ClassOffering
    {
        $mk ??= $this->mk('N'.(++$this->seq));

        return ClassOffering::create([
            'course_id' => $mk->id, 'period_id' => ($periode ?? $this->period)->id, 'lecturer_id' => ($dosen ?? $this->dosen)->id,
            'study_program_id' => ($prodi ?? $this->ti)->id, 'name' => 'K'.(++$this->seq), 'quota' => 40,
        ]);
    }

    /** Jadikan mahasiswa peserta kelas: KRS dengan status tertentu memuat kelas ini. */
    private function peserta(User $mhs, ClassOffering $k, string $status = 'disetujui'): void
    {
        $krs = Krs::firstOrCreate(['student_id' => $mhs->id, 'period_id' => $k->period_id], ['status' => $status]);
        DB::table('krs_items')->insert(['krs_id' => $krs->id, 'class_id' => $k->id]);
    }

    private function komponen(ClassOffering $k, array $items = [['UTS', 40], ['UAS', 60]]): array
    {
        $ids = [];
        foreach ($items as $i => [$nama, $bobot]) {
            $ids[$nama] = GradeComponent::create(['class_id' => $k->id, 'name' => $nama, 'weight' => $bobot, 'position' => $i])->id;
        }

        return $ids;
    }

    private function isi(ClassOffering $k, User $mhs, array $komponen, array $nilai): void
    {
        foreach ($nilai as $nama => $n) {
            GradeScore::create(['component_id' => $komponen[$nama], 'student_id' => $mhs->id, 'score' => $n]);
        }
    }

    /** Nilai akhir terkunci langsung (tanpa alur dosen) untuk menyiapkan riwayat. */
    private function nilaiAkhir(User $mhs, Course $mk, float $skor, ?AcademicPeriod $periode = null): ClassGrade
    {
        $k = $this->kelas($mk, null, $periode);
        $k->forceFill(['grades_locked_at' => now(), 'grades_locked_by' => $this->dosen->id])->save();
        [$huruf, $bobot] = GradeScale::for($skor);

        return ClassGrade::create(['class_id' => $k->id, 'student_id' => $mhs->id, 'final_score' => $skor, 'letter' => $huruf, 'points' => $bobot]);
    }

    /** Kelas lengkap: komponen UTS 40, UAS 60, dua peserta bernilai penuh, belum dikunci. */
    private function kelasSiapKunci(): array
    {
        $k = $this->kelas();
        $c = $this->komponen($k);
        $this->peserta($this->m1, $k);
        $this->peserta($this->m2, $k);
        $this->isi($k, $this->m1, $c, ['UTS' => 80, 'UAS' => 90]);   // 86 -> A
        $this->isi($k, $this->m2, $c, ['UTS' => 50, 'UAS' => 60]);   // 56 -> C

        return [$k, $c];
    }

    private function kunci(ClassOffering $k)
    {
        return $this->postJson("/api/v1/class-offerings/{$k->id}/grades/lock");
    }

    // ---- Skala nilai ----

    public static function skalaProvider(): array
    {
        return [[100, 'A', 4.0], [85, 'A', 4.0], [84.99, 'AB', 3.5], [80, 'AB', 3.5], [79.99, 'B', 3.0], [70, 'B', 3.0], [65, 'BC', 2.5],
            [56, 'C', 2.0], [55.99, 'D', 1.0], [40, 'D', 1.0], [39.99, 'E', 0.0], [0, 'E', 0.0]];
    }

    #[DataProvider('skalaProvider')]
    public function test_skala_nilai(float $skor, string $huruf, float $bobot): void
    {
        $this->assertSame([$huruf, $bobot], GradeScale::for($skor));
    }

    public function test_nilai_akhir_dibobot_dan_dibulatkan_dua_desimal(): void
    {
        $this->assertSame(86.0, GradeScale::final([['score' => 80, 'weight' => 40], ['score' => 90, 'weight' => 60]]));
        $this->assertSame(77.33, GradeScale::final([['score' => 77.33, 'weight' => 50], ['score' => 77.33, 'weight' => 50]]));
        $this->assertSame(66.5, GradeScale::final([['score' => 100, 'weight' => 33], ['score' => 50, 'weight' => 67]]));
    }

    // ---- Hak akses ----

    public function test_nilai_butuh_login(): void
    {
        $id = '01HZZZZZZZZZZZZZZZZZZZZZZZ';
        $this->getJson("/api/v1/class-offerings/{$id}/grades")->assertStatus(401);
        $this->putJson("/api/v1/class-offerings/{$id}/grade-components", [])->assertStatus(401);
        $this->putJson("/api/v1/class-offerings/{$id}/grades", [])->assertStatus(401);
        $this->postJson("/api/v1/class-offerings/{$id}/grades/lock")->assertStatus(401);
        $this->postJson("/api/v1/class-offerings/{$id}/grades/unlock", [])->assertStatus(401);
        $this->getJson('/api/v1/grades/mine')->assertStatus(401);
        $this->getJson("/api/v1/students/{$id}/transcript")->assertStatus(401);
        $this->getJson('/api/v1/grade-corrections')->assertStatus(401);
        $this->postJson('/api/v1/grade-corrections', [])->assertStatus(401);
        $this->postJson("/api/v1/grade-corrections/{$id}/decision", [])->assertStatus(401);
    }

    public static function peranProvider(): array
    {
        // [username, baca roster, kelola (komponen/nilai/kunci), KHS saya, transkrip mahasiswa, baca koreksi, ajukan koreksi, putuskan koreksi, buka kunci]
        return [
            'admin' => ['admin', true, false, false, true, true, false, false, false],
            'stafakademik' => ['stafakademik', true, false, false, true, true, true, false, true],
            'stafprodi' => ['stafprodi', true, false, false, true, true, false, true, false],
            'pimpinan' => ['pimpinan', false, false, false, false, false, false, false, false],
            'dosen01' => ['dosen01', true, true, false, true, false, false, false, false],
            'mahasiswa01' => ['mahasiswa01', false, false, true, false, false, false, false, false],
        ];
    }

    #[DataProvider('peranProvider')]
    public function test_e01_izin_nilai_sesuai_matriks(string $u, bool $baca, bool $kelola, bool $mine, bool $transkrip, bool $bacaKoreksi, bool $ajukan, bool $putus, bool $buka): void
    {
        $k = $this->kelas();
        $this->komponen($k);
        $this->masuk($u);
        $id = '01HZZZZZZZZZZZZZZZZZZZZZZZ';

        $this->getJson("/api/v1/class-offerings/{$k->id}/grades")->assertStatus($baca ? 200 : 403);
        $this->putJson("/api/v1/class-offerings/{$k->id}/grade-components", ['components' => [['name' => 'Tunggal', 'weight' => 100]]])->assertStatus($kelola ? 200 : 403);
        $this->putJson("/api/v1/class-offerings/{$k->id}/grades", ['scores' => [['studentId' => $id, 'componentId' => $id, 'score' => 1]]])->assertStatus($kelola ? 422 : 403);
        $this->postJson("/api/v1/class-offerings/{$k->id}/grades/lock")->assertStatus($kelola ? 422 : 403);
        $this->postJson("/api/v1/class-offerings/{$k->id}/grades/unlock", [])->assertStatus($buka ? 422 : 403);
        $this->getJson('/api/v1/grades/mine')->assertStatus($mine ? 200 : 403);
        $this->getJson("/api/v1/students/{$this->m1->id}/transcript")->assertStatus($transkrip ? 200 : 403);
        $this->getJson('/api/v1/grade-corrections')->assertStatus($bacaKoreksi ? 200 : 403);
        $this->postJson('/api/v1/grade-corrections', [])->assertStatus($ajukan ? 422 : 403);
        $this->postJson("/api/v1/grade-corrections/{$id}/decision", ['decision' => 'setuju'])->assertStatus($putus ? 404 : 403);
    }

    // ---- Komponen ----

    public function test_simpan_komponen_dan_urutannya(): void
    {
        $k = $this->kelas();
        $this->masuk($this->dosen);

        $this->putJson("/api/v1/class-offerings/{$k->id}/grade-components", ['components' => [
            ['name' => 'Tugas', 'weight' => 20], ['name' => 'UTS', 'weight' => 30], ['name' => 'UAS', 'weight' => 50],
        ]])->assertOk()->assertJsonPath('data.components.0.name', 'Tugas')->assertJsonPath('data.components.2.weight', 50);
        $this->assertSame(3, GradeComponent::where('class_id', $k->id)->count());
    }

    public function test_validasi_komponen(): void
    {
        $k = $this->kelas();
        $this->masuk($this->dosen);
        $put = fn ($c) => $this->putJson("/api/v1/class-offerings/{$k->id}/grade-components", ['components' => $c]);

        $this->putJson("/api/v1/class-offerings/{$k->id}/grade-components", [])->assertStatus(422);
        $put([])->assertStatus(422);
        $put([['name' => 'UTS', 'weight' => 40], ['name' => 'UAS', 'weight' => 50]])->assertStatus(422)->assertJsonPath('error.details', ['components' => ['Total bobot harus 100.']]);
        $put([['name' => 'UTS', 'weight' => 60], ['name' => 'UAS', 'weight' => 60]])->assertStatus(422);
        $put([['name' => 'UTS', 'weight' => 0], ['name' => 'UAS', 'weight' => 100]])->assertStatus(422);
        $put([['name' => 'UTS', 'weight' => 50.5], ['name' => 'UAS', 'weight' => 49.5]])->assertStatus(422);
        $put([['name' => 'UTS', 'weight' => 50], ['name' => 'uts', 'weight' => 50]])->assertStatus(422)->assertJsonValidationErrors(['components.1.name'], 'error.details');
        $put([['name' => '   ', 'weight' => 100]])->assertStatus(422);
        $put(array_map(fn ($i) => ['name' => "K$i", 'weight' => 10], range(1, 9)))->assertStatus(422);
        $put([['id' => '01HZZZZZZZZZZZZZZZZZZZZZZZ', 'name' => 'UTS', 'weight' => 100]])->assertStatus(422);
        $this->assertSame(0, GradeComponent::where('class_id', $k->id)->count());
    }

    public function test_komponen_dipertahankan_dengan_id_dan_nilainya_ikut_atau_hilang(): void
    {
        [$k, $c] = $this->kelasSiapKunci();
        $this->masuk($this->dosen);

        // UTS dipertahankan (bobot berubah), UAS dibuang, Proyek baru. Nilai UTS tetap, nilai UAS hilang.
        $this->putJson("/api/v1/class-offerings/{$k->id}/grade-components", ['components' => [
            ['id' => $c['UTS'], 'name' => 'UTS', 'weight' => 50], ['name' => 'Proyek', 'weight' => 50],
        ]])->assertOk()->assertJsonCount(2, 'data.components');
        $this->assertSame(2, GradeScore::whereIn('component_id', [$c['UTS']])->count());
        $this->assertSame(0, GradeScore::where('component_id', $c['UAS'])->count());
        $log = AuditLog::where('action', 'grade.components')->where('object_id', $k->id)->sole();
        $this->assertSame(2, $log->new_values['droppedScores']);
    }

    public function test_nama_komponen_boleh_bertukar_tempat(): void
    {
        $k = $this->kelas();
        $c = $this->komponen($k, [['UTS', 50], ['UAS', 50]]);
        $this->masuk($this->dosen);

        $this->putJson("/api/v1/class-offerings/{$k->id}/grade-components", ['components' => [
            ['id' => $c['UTS'], 'name' => 'UAS', 'weight' => 30], ['id' => $c['UAS'], 'name' => 'UTS', 'weight' => 70],
        ]])->assertOk()->assertJsonPath('data.components.0.name', 'UAS')->assertJsonPath('data.components.1.weight', 70);
    }

    // ---- Kepemilikan (E-01, I-01) ----

    public function test_hanya_dosen_pengampu_yang_mengelola_nilai_kelasnya(): void
    {
        [$k, $c] = $this->kelasSiapKunci();
        $lain = $this->akun(Role::Dosen, $this->ti, 'dosen-lain');
        $this->masuk($lain);

        $this->getJson("/api/v1/class-offerings/{$k->id}/grades")->assertStatus(404);
        $this->putJson("/api/v1/class-offerings/{$k->id}/grade-components", ['components' => [['name' => 'X', 'weight' => 100]]])->assertStatus(404);
        $this->putJson("/api/v1/class-offerings/{$k->id}/grades", ['scores' => [['studentId' => $this->m1->id, 'componentId' => $c['UTS'], 'score' => 100]]])->assertStatus(404);
        $this->kunci($k)->assertStatus(404);
        $this->assertSame(2, GradeComponent::where('class_id', $k->id)->count());
        $this->assertSame(80.0, (float) GradeScore::where('component_id', $c['UTS'])->where('student_id', $this->m1->id)->value('score'));
        $this->assertNull($k->fresh()->grades_locked_at);
    }

    public function test_staf_prodi_hanya_membaca_nilai_kelas_prodinya(): void
    {
        $milikTi = $this->kelas();
        $milikSi = $this->kelas($this->mk('S1', 3, $this->si), null, null, $this->si);
        $this->masuk('stafprodi'); // TI
        $this->getJson("/api/v1/class-offerings/{$milikTi->id}/grades")->assertOk();
        $this->getJson("/api/v1/class-offerings/{$milikSi->id}/grades")->assertStatus(404);
        $this->masuk('stafakademik');
        $this->getJson("/api/v1/class-offerings/{$milikSi->id}/grades")->assertOk();
    }

    // ---- Peserta dan nilai mentah ----

    public function test_roster_hanya_peserta_dengan_krs_disetujui_penuh(): void
    {
        $k = $this->kelas();
        $this->komponen($k);
        $m3 = $this->akun(Role::Mahasiswa, $this->ti, 'mhs3');
        $m4 = $this->akun(Role::Mahasiswa, $this->ti, 'mhs4');
        $this->peserta($this->m1, $k, 'disetujui');
        $this->peserta($this->m2, $k, 'disetujui_pa');
        $this->peserta($m3, $k, 'diajukan');
        $this->peserta($m4, $k, 'draf');
        $this->masuk($this->dosen);

        $res = $this->getJson("/api/v1/class-offerings/{$k->id}/grades")->assertOk();
        $this->assertSame([$this->m1->id], collect($res->json('data.students'))->pluck('studentId')->all());
        $res->assertJsonPath('data.canEdit', true)->assertJsonPath('data.locked', false);
        // Staf melihat tetapi tidak bisa mengedit.
        $this->masuk('stafakademik');
        $this->getJson("/api/v1/class-offerings/{$k->id}/grades")->assertOk()->assertJsonPath('data.canEdit', false);
    }

    public function test_simpan_nilai_pratinjau_dan_hapus_dengan_null(): void
    {
        $k = $this->kelas();
        $c = $this->komponen($k);
        $this->peserta($this->m1, $k);
        $this->masuk($this->dosen);
        $put = fn ($rows) => $this->putJson("/api/v1/class-offerings/{$k->id}/grades", ['scores' => $rows]);

        $res = $put([['studentId' => $this->m1->id, 'componentId' => $c['UTS'], 'score' => 80]])->assertOk();
        $res->assertJsonPath('data.students.0.scores.'.$c['UTS'], 80)->assertJsonPath('data.students.0.finalScore', null);

        $res = $put([['studentId' => $this->m1->id, 'componentId' => $c['UAS'], 'score' => 90.5]])->assertOk();
        $res->assertJsonPath('data.students.0.finalScore', 86.3)->assertJsonPath('data.students.0.letter', 'A');

        $put([['studentId' => $this->m1->id, 'componentId' => $c['UAS'], 'score' => null]])->assertOk()->assertJsonPath('data.students.0.finalScore', null);
        $this->assertSame(1, GradeScore::where('student_id', $this->m1->id)->count());
        // Belum ada nilai akhir sebelum kunci.
        $this->assertSame(0, ClassGrade::count());
    }

    public function test_validasi_dan_atomik_nilai_mentah(): void
    {
        $k = $this->kelas();
        $c = $this->komponen($k);
        $lain = $this->kelas();
        $cLain = $this->komponen($lain, [['UTS', 100]]);
        $this->peserta($this->m1, $k);
        $this->peserta($this->m2, $k, 'diajukan');
        $this->masuk($this->dosen);
        $put = fn ($rows) => $this->putJson("/api/v1/class-offerings/{$k->id}/grades", ['scores' => $rows]);
        $ok = ['studentId' => $this->m1->id, 'componentId' => $c['UTS'], 'score' => 70];

        $put([])->assertStatus(422);
        $put([['studentId' => $this->m1->id, 'componentId' => $c['UTS']]])->assertStatus(422);                       // score tidak ada
        $put([['studentId' => $this->m1->id, 'componentId' => $c['UTS'], 'score' => 101]])->assertStatus(422);
        $put([['studentId' => $this->m1->id, 'componentId' => $c['UTS'], 'score' => -1]])->assertStatus(422);
        $put([['studentId' => $this->m1->id, 'componentId' => $c['UTS'], 'score' => 'abc']])->assertStatus(422);
        $put([['studentId' => $this->m1->id, 'componentId' => $c['UTS'], 'score' => 70.123]])->assertStatus(422);
        $put([['studentId' => $this->m2->id, 'componentId' => $c['UTS'], 'score' => 70]])->assertStatus(422)->assertJsonValidationErrors(['scores.0.studentId'], 'error.details');   // KRS belum disetujui
        $put([['studentId' => $this->m1->id, 'componentId' => $cLain['UTS'], 'score' => 70]])->assertStatus(422)->assertJsonValidationErrors(['scores.0.componentId'], 'error.details'); // komponen kelas lain

        // Satu baris salah menggagalkan semuanya.
        $put([$ok, ['studentId' => $this->m2->id, 'componentId' => $c['UAS'], 'score' => 70]])->assertStatus(422);
        $this->assertSame(0, GradeScore::count());
        $put([$ok])->assertOk();
        $this->assertSame(1, GradeScore::count());
    }

    // ---- Kunci ----

    public function test_kunci_menolak_komponen_kosong_peserta_kosong_dan_nilai_belum_lengkap(): void
    {
        $k = $this->kelas();
        $this->masuk($this->dosen);
        $this->kunci($k)->assertStatus(422)->assertJsonValidationErrors(['components'], 'error.details');

        $c = $this->komponen($k);
        $this->kunci($k)->assertStatus(422)->assertJsonValidationErrors(['students'], 'error.details');

        $this->peserta($this->m1, $k);
        $this->peserta($this->m2, $k);
        $this->isi($k, $this->m1, $c, ['UTS' => 80, 'UAS' => 90]);
        $this->isi($k, $this->m2, $c, ['UTS' => 50]);
        $this->kunci($k)->assertStatus(422)->assertJsonPath('error.details.students.0', 'Nilai belum lengkap untuk: '.$this->m2->name.'.');
        $this->assertSame(0, ClassGrade::count());
        $this->assertNull($k->fresh()->grades_locked_at);
    }

    public function test_kunci_membuat_nilai_akhir_dan_mengunci_kelas(): void
    {
        [$k] = $this->kelasSiapKunci();
        $this->masuk($this->dosen);

        $res = $this->kunci($k)->assertOk()->assertJsonPath('data.locked', true)->assertJsonPath('data.lockedByName', $this->dosen->name)->assertJsonPath('data.canEdit', false);
        $baris = collect($res->json('data.students'))->keyBy('studentId')[$this->m1->id];
        $this->assertEquals([86, 'A', 4], [$baris['finalScore'], $baris['letter'], $baris['points']]);
        // Setiap peserta mendapat notifikasi nilai terbit.
        foreach ([$this->m1, $this->m2] as $m) {
            $this->assertSame(1, UserNotification::where('user_id', $m->id)->where('kind', 'nilai')->count());
        }
        $g = ClassGrade::where('class_id', $k->id)->where('student_id', $this->m2->id)->sole();
        $this->assertSame([56.0, 'C', 2.0], [(float) $g->final_score, $g->letter, (float) $g->points]);

        // Kunci tidak bisa diulang, dan tidak ada lagi perubahan lewat jalur dosen.
        $this->kunci($k)->assertStatus(409)->assertJsonPath('error.type', 'grades_locked');
        $this->putJson("/api/v1/class-offerings/{$k->id}/grade-components", ['components' => [['name' => 'X', 'weight' => 100]]])->assertStatus(409);
        $c = GradeComponent::where('class_id', $k->id)->pluck('id', 'name');
        $this->putJson("/api/v1/class-offerings/{$k->id}/grades", ['scores' => [['studentId' => $this->m1->id, 'componentId' => $c['UTS'], 'score' => 0]]])->assertStatus(409);
        $this->assertSame(86.0, (float) ClassGrade::where('class_id', $k->id)->where('student_id', $this->m1->id)->value('final_score'));
    }

    public function test_kelas_terkunci_tidak_bisa_ganti_dosen_periode_atau_mata_kuliah(): void
    {
        [$k] = $this->kelasSiapKunci();
        $this->masuk($this->dosen);
        $this->kunci($k)->assertOk();
        $lain = $this->akun(Role::Dosen, $this->ti, 'dosen-baru');

        $this->masuk('stafakademik');
        $this->patchJson("/api/v1/class-offerings/{$k->id}", ['lecturerId' => $lain->id])->assertStatus(409)->assertJsonPath('error.type', 'grades_locked');
        $this->patchJson("/api/v1/class-offerings/{$k->id}", ['courseId' => $this->mk('ZZ')->id])->assertStatus(409);
        $this->patchJson("/api/v1/class-offerings/{$k->id}", ['quota' => 50])->assertOk();
    }

    public function test_r02_komponen_nilai_dan_kunci_tercatat_di_audit(): void
    {
        $k = $this->kelas();
        $this->peserta($this->m1, $k);
        $this->masuk($this->dosen);
        $this->putJson("/api/v1/class-offerings/{$k->id}/grade-components", ['components' => [['name' => 'UAS', 'weight' => 100]]])->assertOk();
        $c = GradeComponent::where('class_id', $k->id)->value('id');
        $this->putJson("/api/v1/class-offerings/{$k->id}/grades", ['scores' => [['studentId' => $this->m1->id, 'componentId' => $c, 'score' => 90]]])->assertOk();
        $this->kunci($k)->assertOk();

        foreach (['grade.components', 'grade.save', 'grade.lock'] as $aksi) {
            $log = AuditLog::where('action', $aksi)->where('object_id', $k->id)->sole();
            $this->assertSame($this->dosen->id, $log->user_id, $aksi);
        }
        $this->assertSame(1, AuditLog::where('action', 'grade.lock')->first()->new_values['students']);
    }

    // ---- KHS ----

    public function test_khs_hanya_nilai_terkunci_dengan_ips_dan_ipk(): void
    {
        $lalu = AcademicPeriod::create(['academic_year' => '2025/2026', 'semester' => 'genap', 'status' => 'selesai']);
        $this->nilaiAkhir($this->m1, $this->mk('A1', 3), 90, $lalu);   // A 4.0 x 3
        $this->nilaiAkhir($this->m1, $this->mk('A2', 2), 70, $lalu);   // B 3.0 x 2
        $this->nilaiAkhir($this->m1, $this->mk('A3', 4), 60);          // C 2.0 x 4
        // Nilai mentah yang belum dikunci tidak ikut.
        $k = $this->kelas();
        $c = $this->komponen($k, [['UAS', 100]]);
        $this->peserta($this->m1, $k);
        $this->isi($k, $this->m1, $c, ['UAS' => 100]);

        $this->masuk($this->m1);
        $res = $this->isiEdom()->getJson('/api/v1/grades/mine')->assertOk();
        $res->assertJsonCount(2, 'data.semesters')
            ->assertJsonPath('data.semesters.0.label', '2025/2026 genap')
            ->assertJsonPath('data.semesters.0.credits', 5)
            ->assertJsonPath('data.semesters.0.gpa', 3.6)         // (12+6)/5
            ->assertJsonPath('data.semesters.1.gpa', 2)
            ->assertJsonPath('data.gpa', 2.89)                     // 26/9
            ->assertJsonPath('data.passedCredits', 9);
    }

    public function test_ipk_memakai_nilai_terbaik_saat_mengulang(): void
    {
        $mk = $this->mk('R1', 3);
        $lalu = AcademicPeriod::create(['academic_year' => '2025/2026', 'semester' => 'genap', 'status' => 'selesai']);
        $this->nilaiAkhir($this->m1, $mk, 30, $lalu);   // E
        $this->nilaiAkhir($this->m1, $mk, 75);          // B

        $this->masuk($this->m1);
        $res = $this->isiEdom()->getJson('/api/v1/grades/mine')->assertOk()->assertJsonPath('data.gpa', 3)->assertJsonPath('data.passedCredits', 3)->assertJsonCount(2, 'data.semesters');
        // IPK kumulatif per semester: sesudah E (0, belum lulus) lalu sesudah mengulang dengan B.
        $res->assertJsonPath('data.semesters.0.cumulativeGpa', 0)->assertJsonPath('data.semesters.0.cumulativeCredits', 0)
            ->assertJsonPath('data.semesters.1.cumulativeGpa', 3)->assertJsonPath('data.semesters.1.cumulativeCredits', 3);
        // Transkrip: satu baris per mata kuliah dengan nilai terbaik, percobaan ditandai.
        $res->assertJsonCount(1, 'data.transcript')->assertJsonPath('data.transcript.0.letter', 'B')->assertJsonPath('data.transcript.0.attempts', 2)
            ->assertJsonPath('data.transcript.0.passed', true)->assertJsonPath('data.totalCredits', 3);
    }

    public function test_transkrip_lengkap_banyak_semester_dengan_ipk_kumulatif(): void
    {
        $p1 = AcademicPeriod::create(['academic_year' => '2024/2025', 'semester' => 'ganjil', 'status' => 'selesai']);
        $p2 = AcademicPeriod::create(['academic_year' => '2024/2025', 'semester' => 'genap', 'status' => 'selesai']);
        $this->nilaiAkhir($this->m1, $this->mk('T1', 3), 90, $p1);   // A x 3 = 12
        $this->nilaiAkhir($this->m1, $this->mk('T2', 3), 60, $p2);   // C x 3 = 6

        $this->masuk($this->m1);
        $this->isiEdom()->getJson('/api/v1/grades/mine')->assertOk()
            ->assertJsonPath('data.semesters.0.cumulativeGpa', 4)->assertJsonPath('data.semesters.0.gpa', 4)
            ->assertJsonPath('data.semesters.1.gpa', 2)->assertJsonPath('data.semesters.1.cumulativeGpa', 3)   // (12+6)/6
            ->assertJsonPath('data.semesters.1.cumulativeCredits', 6)->assertJsonPath('data.gpa', 3)
            ->assertJsonCount(2, 'data.transcript')->assertJsonPath('data.totalCredits', 6);
    }

    public function test_khs_mahasiswa_tanpa_nilai_kosong(): void
    {
        $this->masuk($this->m2);
        $this->isiEdom()->getJson('/api/v1/grades/mine')->assertOk()->assertJsonPath('data.gpa', null)->assertJsonCount(0, 'data.semesters');
    }

    public function test_i01_transkrip_hanya_untuk_peninjau_yang_berhak(): void
    {
        $this->nilaiAkhir($this->m1, $this->mk('A1', 3), 90);
        $dosenLain = $this->akun(Role::Dosen, $this->ti, 'dosen-lain');
        $kaprodiSi = $this->akun(Role::Dosen, $this->si, 'kaprodi-si');
        $this->si->forceFill(['head_id' => $kaprodiSi->id])->save();
        $mhsSi = $this->akun(Role::Mahasiswa, $this->si, 'mhs-si');

        foreach ([$this->dosen, $this->kaprodi, 'stafakademik', 'stafprodi', 'admin'] as $u) {
            $this->masuk($u);
            $this->getJson("/api/v1/students/{$this->m1->id}/transcript")->assertOk()->assertJsonPath('data.gpa', 4)->assertJsonPath('data.studentName', $this->m1->name);
        }
        foreach ([$dosenLain, $kaprodiSi] as $u) {
            $this->masuk($u);
            $this->getJson("/api/v1/students/{$this->m1->id}/transcript")->assertStatus(404);
        }
        $this->masuk('stafprodi'); // TI
        $this->getJson("/api/v1/students/{$mhsSi->id}/transcript")->assertStatus(404);
        $this->getJson("/api/v1/students/{$this->dosen->id}/transcript")->assertStatus(404); // bukan mahasiswa
        $this->masuk('mahasiswa01');
        $this->getJson("/api/v1/students/{$this->m2->id}/transcript")->assertStatus(403);
    }

    // ---- KRS memakai nilai ----

    private function ajukan(User $mhs, array $kelas)
    {
        $this->masuk($mhs);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => array_map(fn ($k) => $k->id, $kelas)])->assertOk();

        return $this->postJson('/api/v1/krs/mine/submit');
    }

    public function test_prasyarat_harus_lulus_sebelum_mengambil_mata_kuliah(): void
    {
        $dasar = $this->mk('DS1');
        $lanjut = $this->mk('LJ1');
        $lanjut->prerequisites()->attach($dasar->id);
        $kelasLanjut = $this->kelas($lanjut);
        $this->masuk($this->m1);

        // Belum pernah mengambil.
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => [$kelasLanjut->id]])->assertStatus(422)
            ->assertJsonPath('error.details', ['classIds.0' => ['Prasyarat belum lulus: DS1 MK DS1.']]);
        // Mengambil bersamaan tidak cukup.
        $kelasDasar = $this->kelas($dasar);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => [$kelasDasar->id, $kelasLanjut->id]])->assertStatus(422)->assertJsonValidationErrors(['classIds.1'], 'error.details');
        // Pernah mengambil tetapi tidak lulus (E).
        $this->nilaiAkhir($this->m1, $dasar, 30);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => [$kelasLanjut->id]])->assertStatus(422);
        // Mengulang dan lulus (D sudah lulus).
        $this->nilaiAkhir($this->m1, $dasar, 45);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => [$kelasLanjut->id]])->assertOk();
        $this->ajukan($this->m1, [$kelasLanjut])->assertOk();
    }

    public function test_prasyarat_diperiksa_ulang_saat_mengajukan(): void
    {
        $dasar = $this->mk('DS1');
        $lanjut = $this->mk('LJ1');
        $kelasLanjut = $this->kelas($lanjut);
        $this->masuk($this->m1);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => [$kelasLanjut->id]])->assertOk(); // belum ada prasyarat
        $lanjut->prerequisites()->attach($dasar->id);                                              // prasyarat ditambahkan kemudian
        $this->postJson('/api/v1/krs/mine/submit')->assertStatus(422)->assertJsonValidationErrors(['classIds.0'], 'error.details');
        $this->assertSame(0, (int) ClassOffering::whereKey($kelasLanjut->id)->value('filled'));
    }

    public function test_batas_sks_24_bila_ipk_3_atau_lebih_dan_19_bila_kurang(): void
    {
        $tinggi = $this->m1;
        $rendah = $this->m2;
        $this->nilaiAkhir($tinggi, $this->mk('H1', 3), 90);     // IPK 4.0
        $this->nilaiAkhir($rendah, $this->mk('H2', 3), 60);     // IPK 2.0
        $kelas = [];
        foreach (range(1, 6) as $i) {
            $kelas[] = $this->kelas($this->mk("Q$i", 4));       // 6 x 4 = 24 SKS
        }

        $this->masuk($tinggi);
        $this->getJson('/api/v1/krs/mine')->assertOk()->assertJsonPath('data.creditLimit', 24);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => array_map(fn ($k) => $k->id, $kelas)])->assertOk()->assertJsonPath('data.totalCredits', 24);

        $this->masuk($rendah);
        $this->getJson('/api/v1/krs/mine')->assertOk()->assertJsonPath('data.creditLimit', 19);
        $this->putJson('/api/v1/krs/mine/classes', ['classIds' => array_map(fn ($k) => $k->id, $kelas)])->assertStatus(422)
            ->assertJsonPath('error.details.classIds.0', 'Total SKS 24 melebihi batas 19 SKS.');
        // Tanpa riwayat nilai: 19.
        $baru = $this->akun(Role::Mahasiswa, $this->ti, 'mhs-baru');
        $this->masuk($baru);
        $this->getJson('/api/v1/krs/mine')->assertJsonPath('data.creditLimit', 19);
    }

    public function test_detail_krs_memuat_ipk_mahasiswa_untuk_peninjau(): void
    {
        $this->nilaiAkhir($this->m1, $this->mk('H1', 3), 90);
        $id = $this->ajukan($this->m1, [$this->kelas()])->assertOk()->json('data.id');
        $this->masuk($this->dosen);
        $this->getJson("/api/v1/krs/{$id}")->assertOk()->assertJsonPath('data.studentGpa', 4);
    }

    // ---- Koreksi ----

    private function koreksi(array $override = [])
    {
        return $this->postJson('/api/v1/grade-corrections', $override + ['classId' => $this->classId, 'studentId' => $this->m2->id, 'newScore' => 72, 'reason' => 'Salah input nilai UAS']);
    }

    private string $classId = '';

    private function kelasTerkunci(): ClassOffering
    {
        [$k] = $this->kelasSiapKunci();
        $this->masuk($this->dosen);
        $this->kunci($k)->assertOk();
        $this->classId = $k->id;

        return $k;
    }

    public function test_koreksi_hanya_untuk_nilai_terkunci_dan_valid(): void
    {
        $k = $this->kelas();
        $this->peserta($this->m2, $k);
        $this->masuk('stafakademik');
        $this->classId = $k->id;
        $this->koreksi()->assertStatus(422)->assertJsonValidationErrors(['studentId'], 'error.details'); // belum terkunci

        $this->kelasTerkunci();
        $this->masuk('stafakademik');
        $this->koreksi(['newScore' => 56])->assertStatus(422)->assertJsonValidationErrors(['newScore'], 'error.details');
        $this->koreksi(['newScore' => 101])->assertStatus(422);
        $this->koreksi(['newScore' => 'x'])->assertStatus(422);
        $this->koreksi(['reason' => 'ok'])->assertStatus(422);
        $this->koreksi(['reason' => ''])->assertStatus(422);
        $this->koreksi(['studentId' => $this->akun(Role::Mahasiswa, $this->ti, 'asing')->id])->assertStatus(422);
        $this->koreksi()->assertStatus(201)->assertJsonPath('data.status', 'diajukan')->assertJsonPath('data.oldLetter', 'C')->assertJsonPath('data.newLetter', 'B')->assertJsonPath('data.requestedByName', User::where('username', 'stafakademik')->value('name'));
        // Nilai belum berubah, dan satu koreksi menunggu per nilai.
        $this->assertSame(56.0, (float) ClassGrade::where('student_id', $this->m2->id)->where('class_id', $this->classId)->value('final_score'));
        $this->koreksi(['newScore' => 80])->assertStatus(409)->assertJsonPath('error.type', 'correction_pending');
    }

    public function test_staf_prodi_menyetujui_koreksi_nilai_dan_ipk_berubah(): void
    {
        $this->kelasTerkunci();
        $this->masuk('stafakademik');
        $id = $this->koreksi()->assertStatus(201)->json('data.id');

        $this->masuk($this->stafProdi);
        $this->getJson('/api/v1/grade-corrections?needsAction=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.canDecide', true);
        $this->postJson("/api/v1/grade-corrections/{$id}/decision", ['decision' => 'setuju', 'note' => 'Sesuai berkas'])->assertOk()
            ->assertJsonPath('data.status', 'disetujui')->assertJsonPath('data.decidedByName', $this->stafProdi->name)->assertJsonPath('data.canDecide', false);

        $g = ClassGrade::where('student_id', $this->m2->id)->where('class_id', $this->classId)->sole();
        $this->assertSame([72.0, 'B', 3.0], [(float) $g->final_score, $g->letter, (float) $g->points]);
        $this->masuk($this->m2);
        $this->isiEdom()->getJson('/api/v1/grades/mine')->assertOk()->assertJsonPath('data.gpa', 3);
        $this->masuk($this->stafProdi);
        $this->getJson('/api/v1/grade-corrections?needsAction=1')->assertJsonCount(0, 'data');

        $log = AuditLog::where('action', 'grade.correction.decision')->where('object_id', $id)->sole();
        $this->assertSame($this->stafProdi->id, $log->user_id);
        $this->assertSame('Sesuai berkas', $log->reason);
        $this->assertEquals(56, $log->old_values['finalScore']);
        $this->assertEquals(72, $log->new_values['finalScore']);
        $this->assertSame(1, AuditLog::where('action', 'grade.correction.request')->count());
        // Keputusan final, dan koreksi baru boleh lagi.
        $this->postJson("/api/v1/grade-corrections/{$id}/decision", ['decision' => 'tolak', 'note' => 'x'])->assertStatus(409)->assertJsonPath('error.type', 'invalid_status');
        $this->masuk('stafakademik');
        $this->koreksi(['newScore' => 90])->assertStatus(201);
    }

    public function test_penolakan_koreksi_wajib_beralasan_dan_nilai_tetap(): void
    {
        $this->kelasTerkunci();
        $this->masuk('stafakademik');
        $id = $this->koreksi()->assertStatus(201)->json('data.id');

        $this->masuk($this->stafProdi);
        $this->postJson("/api/v1/grade-corrections/{$id}/decision", ['decision' => 'tolak'])->assertStatus(422);
        $this->postJson("/api/v1/grade-corrections/{$id}/decision", ['decision' => 'tolak', 'note' => '  '])->assertStatus(422);
        $this->postJson("/api/v1/grade-corrections/{$id}/decision", ['decision' => 'mungkin'])->assertStatus(422);
        $this->postJson("/api/v1/grade-corrections/{$id}/decision", ['decision' => 'tolak', 'note' => 'Bukti kurang'])->assertOk()->assertJsonPath('data.status', 'ditolak')->assertJsonPath('data.decisionNote', 'Bukti kurang');
        $this->assertSame(56.0, (float) ClassGrade::where('student_id', $this->m2->id)->where('class_id', $this->classId)->value('final_score'));
    }

    public function test_e02_hanya_staf_prodi_prodi_kelas_yang_memutuskan(): void
    {
        $this->kelasTerkunci();
        $this->masuk('stafakademik');
        $id = $this->koreksi()->assertStatus(201)->json('data.id');
        $dosenLain = $this->akun(Role::Dosen, $this->ti, 'dosen-lain');
        $stafProdiSi = $this->akun(Role::StafProdi, $this->si, 'staf-prodi-si');

        // Staf Prodi prodi lain: izin lolos, objek di luar cakupan dijawab 404.
        $this->masuk($stafProdiSi);
        $this->postJson("/api/v1/grade-corrections/{$id}/decision", ['decision' => 'setuju'])->assertStatus(404);
        // Pengampu, dosen lain, dan Kaprodi (Dosen) tidak punya izin memutuskan, begitu pula role lain.
        foreach ([$this->dosen, $dosenLain, $this->kaprodi, 'stafakademik', 'admin', 'pimpinan', 'mahasiswa01'] as $u) {
            $this->masuk($u);
            $this->postJson("/api/v1/grade-corrections/{$id}/decision", ['decision' => 'setuju'])->assertStatus(403);
        }
        $this->assertSame('diajukan', GradeCorrectionStatus::of($id));

        // Staf Prodi tanpa prodi tidak punya cakupan sama sekali.
        $tanpaProdi = $this->akun(Role::StafProdi, null, 'staf-prodi-kosong');
        $this->masuk($tanpaProdi);
        $this->postJson("/api/v1/grade-corrections/{$id}/decision", ['decision' => 'setuju'])->assertStatus(404);
        $this->assertSame('diajukan', GradeCorrectionStatus::of($id));
    }

    public function test_cakupan_daftar_koreksi_per_role(): void
    {
        $this->kelasTerkunci();
        $this->masuk('stafakademik');
        $this->koreksi()->assertStatus(201);
        $stafProdiSi = $this->akun(Role::StafProdi, $this->si, 'staf-prodi-si');

        foreach (['stafakademik', 'admin', $this->stafProdi] as $u) {
            $this->masuk($u);
            $this->getJson('/api/v1/grade-corrections')->assertOk()->assertJsonCount(1, 'data');
        }
        $this->masuk($stafProdiSi);
        $this->getJson('/api/v1/grade-corrections')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/grade-corrections?needsAction=1')->assertOk()->assertJsonCount(0, 'data');
        // Dosen (termasuk pengampu dan Kaprodi) tidak punya akses daftar koreksi.
        foreach ([$this->dosen, $this->kaprodi] as $u) {
            $this->masuk($u);
            $this->getJson('/api/v1/grade-corrections')->assertStatus(403);
        }
        // Staf Akademik tidak punya "perlu keputusan saya"; Staf Prodi TI punya.
        $this->masuk('stafakademik');
        $this->getJson('/api/v1/grade-corrections?needsAction=1')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/grade-corrections?status=bukan')->assertStatus(422);
        $this->getJson('/api/v1/grade-corrections?status=diajukan')->assertOk()->assertJsonCount(1, 'data');
        $this->masuk($this->stafProdi);
        $this->getJson('/api/v1/grade-corrections?needsAction=1')->assertOk()->assertJsonCount(1, 'data');
    }

    // ---- Buka kunci nilai (NIL-5) ----

    public function test_staf_akademik_membuka_kunci_dan_dosen_bisa_mengunci_ulang(): void
    {
        $k = $this->kelasTerkunci();
        $this->masuk($this->m2);
        $this->isiEdom()->getJson('/api/v1/grades/mine')->assertOk()->assertJsonPath('data.gpa', 2);

        $this->masuk('stafakademik');
        $this->postJson("/api/v1/class-offerings/{$k->id}/grades/unlock", ['reason' => 'Salah input komponen UAS'])->assertOk()
            ->assertJsonPath('data.locked', false);
        $this->assertSame(0, ClassGrade::where('class_id', $k->id)->count());
        $this->assertNull(ClassOffering::whereKey($k->id)->value('grades_locked_at'));

        // Nilai akhir tidak lagi dipakai KHS, IPK, dan kelas bisa diedit pengampu.
        $this->masuk($this->m2);
        $this->isiEdom()->getJson('/api/v1/grades/mine')->assertOk()->assertJsonPath('data.gpa', null);
        $this->masuk($this->dosen);
        $this->getJson("/api/v1/class-offerings/{$k->id}/grades")->assertOk()->assertJsonPath('data.canEdit', true);
        $this->kunci($k)->assertOk()->assertJsonPath('data.locked', true);
        $this->assertSame(2, ClassGrade::where('class_id', $k->id)->count());

        $log = AuditLog::where('action', 'grade.unlock')->where('object_id', $k->id)->sole();
        $this->assertSame(User::where('username', 'stafakademik')->value('id'), $log->user_id);
        $this->assertSame('Salah input komponen UAS', $log->reason);
        $this->assertTrue($log->old_values['locked']);
        $this->assertFalse($log->new_values['locked']);
    }

    public function test_buka_kunci_wajib_alasan_dan_hanya_untuk_kelas_terkunci(): void
    {
        $k = $this->kelasTerkunci();
        $this->masuk('stafakademik');
        $this->postJson("/api/v1/class-offerings/{$k->id}/grades/unlock", [])->assertStatus(422);
        $this->postJson("/api/v1/class-offerings/{$k->id}/grades/unlock", ['reason' => '  x  '])->assertStatus(422);
        $this->postJson("/api/v1/class-offerings/{$k->id}/grades/unlock", ['reason' => str_repeat('x', 501)])->assertStatus(422);
        $this->assertSame(2, ClassGrade::where('class_id', $k->id)->count());

        $this->postJson("/api/v1/class-offerings/{$k->id}/grades/unlock", ['reason' => 'Alasan yang cukup'])->assertOk();
        // Sudah terbuka: tidak bisa dibuka lagi; kelas tidak ada: 404.
        $this->postJson("/api/v1/class-offerings/{$k->id}/grades/unlock", ['reason' => 'Alasan yang cukup'])->assertStatus(409)->assertJsonPath('error.type', 'grades_not_locked');
        $this->postJson('/api/v1/class-offerings/01HZZZZZZZZZZZZZZZZZZZZZZZ/grades/unlock', ['reason' => 'Alasan yang cukup'])->assertStatus(404);
    }

    public function test_buka_kunci_ditolak_bila_pernah_dikoreksi(): void
    {
        $k = $this->kelasTerkunci();
        $this->masuk('stafakademik');
        $this->koreksi()->assertStatus(201);
        $this->postJson("/api/v1/class-offerings/{$k->id}/grades/unlock", ['reason' => 'Alasan yang cukup'])->assertStatus(409)->assertJsonPath('error.type', 'correction_exists');
        $this->assertSame(2, ClassGrade::where('class_id', $k->id)->count());
        $this->assertNotNull(ClassOffering::whereKey($k->id)->value('grades_locked_at'));
    }

    public function test_buka_kunci_ditolak_bila_periode_kelas_sudah_selesai(): void
    {
        $k = $this->kelasTerkunci();
        $this->period->forceFill(['status' => 'selesai'])->save();
        $this->masuk('stafakademik');
        $this->postJson("/api/v1/class-offerings/{$k->id}/grades/unlock", ['reason' => 'Alasan yang cukup'])->assertStatus(409)->assertJsonPath('error.type', 'period_closed');
        $this->assertSame(2, ClassGrade::where('class_id', $k->id)->count());
    }

    // ---- Database ----

    public function test_database_menjaga_nilai_dan_koreksi(): void
    {
        $kelas = $this->kelas();
        $c = GradeComponent::create(['class_id' => $kelas->id, 'name' => 'UTS', 'weight' => 100, 'position' => 0])->id;
        $tolak = function (callable $f, string $pesan) {
            try {
                DB::transaction($f);
                $this->fail($pesan);
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        };

        $tolak(fn () => GradeScore::create(['component_id' => $c, 'student_id' => $this->m1->id, 'score' => 101]), 'Nilai >100 lolos');
        $tolak(fn () => GradeComponent::create(['class_id' => $kelas->id, 'name' => 'X', 'weight' => 101, 'position' => 1]), 'Bobot >100 lolos');
        $tolak(fn () => ClassGrade::create(['class_id' => $kelas->id, 'student_id' => $this->m1->id, 'final_score' => 80, 'letter' => 'Z', 'points' => 4]), 'Huruf liar lolos');
        $tolak(fn () => GradeComponent::create(['class_id' => $kelas->id, 'name' => 'UTS', 'weight' => 10, 'position' => 2]), 'Nama komponen kembar lolos');

        $g = ClassGrade::create(['class_id' => $kelas->id, 'student_id' => $this->m1->id, 'final_score' => 80, 'letter' => 'AB', 'points' => 3.5]);
        $tolak(fn () => ClassGrade::create(['class_id' => $kelas->id, 'student_id' => $this->m1->id, 'final_score' => 70, 'letter' => 'B', 'points' => 3]), 'Nilai akhir ganda lolos');
        $buat = fn () => DB::table('grade_corrections')->insert(['id' => (string) Str::ulid(), 'class_grade_id' => $g->id, 'requested_by' => $this->m1->id, 'reason' => 'x', 'old_final_score' => 80, 'new_final_score' => 90, 'status' => 'diajukan']);
        $buat();
        $tolak($buat, 'Dua koreksi menunggu lolos');
    }
}

/** Pembaca status koreksi untuk tes (menghindari memuat ulang model di banyak tempat). */
final class GradeCorrectionStatus
{
    public static function of(string $id): string
    {
        return (string) DB::table('grade_corrections')->where('id', $id)->value('status');
    }
}
