<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\AuditLog;
use App\Models\ClassOffering;
use App\Models\Course;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    use RefreshDatabase;

    private const ROLES = ['admin', 'stafakademik', 'stafprodi', 'pimpinan', 'dosen01', 'mahasiswa01'];

    private function masuk(string $username): void
    {
        $this->seed();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::where('username', $username)->firstOrFail());
    }

    private function periode(array $o = []): AcademicPeriod
    {
        return AcademicPeriod::create($o + ['academic_year' => '2026/2027', 'semester' => 'ganjil', 'status' => 'draft']);
    }

    private function matkul(string $kode = 'IF101', int $sks = 3): Course
    {
        return Course::create(['code' => $kode, 'name' => 'Mata Kuliah '.$kode, 'credits' => $sks]);
    }

    private function dosen(): User
    {
        return User::where('username', 'dosen01')->firstOrFail();
    }

    private function kelas(Course $course, AcademicPeriod $period, string $nama = 'A', int $kuota = 40): ClassOffering
    {
        return ClassOffering::create([
            'course_id' => $course->id, 'period_id' => $period->id,
            'lecturer_id' => $this->dosen()->id, 'name' => $nama, 'quota' => $kuota,
        ]);
    }

    // ---- Akses baca: semua role yang login ----

    public function test_daftar_master_butuh_login(): void
    {
        foreach (['study-programs', 'academic-periods', 'courses', 'class-offerings'] as $path) {
            $this->getJson("/api/v1/{$path}")->assertStatus(401);
        }
    }

    #[DataProvider('semuaRole')]
    public function test_semua_role_boleh_membaca_master(string $username): void
    {
        $this->masuk($username);

        foreach (['study-programs', 'academic-periods', 'courses', 'class-offerings'] as $path) {
            $this->getJson("/api/v1/{$path}")
                ->assertOk()
                ->assertJsonStructure(['data', 'meta' => ['page', 'perPage', 'total', 'totalPages']]);
        }
    }

    public static function semuaRole(): array
    {
        return array_combine(self::ROLES, array_map(fn ($r) => [$r], self::ROLES));
    }

    // ---- STRIDE E-01: hak tulis per role, tiap sel diuji ----

    public static function matriksTulis(): array
    {
        $izin = [
            'program-studi' => ['admin', 'stafakademik'],
            'periode' => ['stafakademik'],
            'mata-kuliah' => ['stafakademik', 'stafprodi'],
            'kelas' => ['stafakademik', 'stafprodi'],
        ];

        $rows = [];
        foreach ($izin as $resource => $boleh) {
            foreach (self::ROLES as $role) {
                $rows["{$resource} oleh {$role}"] = [$resource, $role, in_array($role, $boleh, true) ? 201 : 403];
            }
        }

        return $rows;
    }

    #[DataProvider('matriksTulis')]
    #[Group('stride')]
    public function test_e01_hak_tulis_master_sesuai_matriks(string $resource, string $username, int $diharapkan): void
    {
        $this->masuk($username);

        [$path, $payload] = match ($resource) {
            'program-studi' => ['study-programs', ['code' => 'MI', 'name' => 'Manajemen Informatika']],
            'periode' => ['academic-periods', ['academicYear' => '2027/2028', 'semester' => 'genap']],
            'mata-kuliah' => ['courses', ['code' => 'IF301', 'name' => 'Jaringan', 'credits' => 3]],
            'kelas' => ['class-offerings', [
                'courseId' => $this->matkul()->id, 'periodId' => $this->periode()->id,
                'lecturerId' => $this->dosen()->id, 'name' => 'A', 'quota' => 30,
            ]],
        };

        $res = $this->postJson("/api/v1/{$path}", $payload)->assertStatus($diharapkan);

        if ($diharapkan === 403) {
            $res->assertJsonPath('error.type', 'forbidden');
        }
    }

    #[Group('stride')]
    public function test_e01_ubah_master_oleh_role_tanpa_hak_ditolak(): void
    {
        $this->masuk('mahasiswa01');
        $program = StudyProgram::first();

        $this->patchJson("/api/v1/study-programs/{$program->id}", ['name' => 'Diubah'])->assertStatus(403);
        $this->assertNotSame('Diubah', $program->fresh()->name);
    }

    // ---- STRIDE E-02: mass assignment ----

    #[Group('stride')]
    public function test_e02_field_asing_pada_request_diabaikan(): void
    {
        $this->masuk('stafakademik');

        $id = $this->postJson('/api/v1/study-programs', [
            'id' => 'SENGAJA-DIISI', 'code' => 'MI', 'name' => 'Manajemen Informatika', 'created_at' => '2000-01-01',
        ])->assertCreated()->json('data.id');

        $this->assertNotSame('SENGAJA-DIISI', $id);
        $this->assertSame(26, strlen($id));
        $this->assertNotSame('2000-01-01', StudyProgram::find($id)->created_at->format('Y-m-d'));
    }

    #[Group('stride')]
    public function test_e02_kelas_tidak_bisa_mengisi_kolom_terisi_dari_request(): void
    {
        $this->masuk('stafakademik');

        $this->postJson('/api/v1/class-offerings', [
            'courseId' => $this->matkul()->id, 'periodId' => $this->periode()->id,
            'lecturerId' => $this->dosen()->id, 'name' => 'A', 'quota' => 30, 'filled' => 30,
        ])->assertCreated()->assertJsonPath('data.filled', 0);
    }

    // ---- Program studi ----

    public function test_program_studi_buat_ubah_dan_kode_unik(): void
    {
        $this->masuk('stafakademik');

        $id = $this->postJson('/api/v1/study-programs', ['code' => 'MI', 'name' => 'Manajemen Informatika'])
            ->assertCreated()->assertJsonPath('code', 201)->json('data.id');

        $this->postJson('/api/v1/study-programs', ['code' => 'MI', 'name' => 'Lain'])
            ->assertStatus(422)->assertJsonPath('error.type', 'validation_error');

        $this->patchJson("/api/v1/study-programs/{$id}", ['name' => 'Manajemen Informatika Baru'])
            ->assertOk()->assertJsonPath('data.name', 'Manajemen Informatika Baru')->assertJsonPath('data.code', 'MI');

        // Mengubah dengan kode miliknya sendiri tidak dianggap duplikat.
        $this->patchJson("/api/v1/study-programs/{$id}", ['code' => 'MI'])->assertOk();
    }

    public function test_program_studi_validasi_kode_dan_nama(): void
    {
        $this->masuk('stafakademik');

        $this->postJson('/api/v1/study-programs', ['code' => 'ada spasi!', 'name' => 'X'])->assertStatus(422);
        $this->postJson('/api/v1/study-programs', ['name' => 'Tanpa kode'])->assertStatus(422);
        $this->postJson('/api/v1/study-programs', ['code' => 'ZZ', 'name' => str_repeat('a', 151)])->assertStatus(422);
    }

    // ---- Periode akademik ----

    public function test_periode_hanya_satu_yang_boleh_aktif(): void
    {
        $this->masuk('stafakademik');

        $this->postJson('/api/v1/academic-periods', ['academicYear' => '2026/2027', 'semester' => 'ganjil', 'status' => 'aktif'])
            ->assertCreated()->assertJsonPath('data.status', 'aktif');

        $this->postJson('/api/v1/academic-periods', ['academicYear' => '2026/2027', 'semester' => 'genap', 'status' => 'aktif'])
            ->assertStatus(422)->assertJsonValidationErrors(['status'], 'error.details');

        $id = $this->postJson('/api/v1/academic-periods', ['academicYear' => '2026/2027', 'semester' => 'genap'])
            ->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');

        $this->patchJson("/api/v1/academic-periods/{$id}", ['status' => 'aktif'])->assertStatus(422);
    }

    public function test_periode_aturan_tahun_jendela_dan_duplikat(): void
    {
        $this->masuk('stafakademik');

        $this->postJson('/api/v1/academic-periods', ['academicYear' => '2026/2028', 'semester' => 'ganjil'])->assertStatus(422);
        $this->postJson('/api/v1/academic-periods', ['academicYear' => '2026-2027', 'semester' => 'ganjil'])->assertStatus(422);
        $this->postJson('/api/v1/academic-periods', ['academicYear' => '2026/2027', 'semester' => 'kuartal'])->assertStatus(422);

        $this->postJson('/api/v1/academic-periods', [
            'academicYear' => '2026/2027', 'semester' => 'ganjil',
            'krsOpenAt' => '2026-12-10T08:00:00Z', 'krsCloseAt' => '2026-12-01T08:00:00Z',
        ])->assertStatus(422)->assertJsonValidationErrors(['krsCloseAt'], 'error.details');

        $this->postJson('/api/v1/academic-periods', ['academicYear' => '2026/2027', 'semester' => 'ganjil'])->assertCreated();
        $this->postJson('/api/v1/academic-periods', ['academicYear' => '2026/2027', 'semester' => 'ganjil'])->assertStatus(422);
    }

    public function test_periode_ubah_jendela_waktu_dan_filter_status(): void
    {
        $this->masuk('stafakademik');
        $periode = $this->periode(['status' => 'aktif']);

        $this->patchJson("/api/v1/academic-periods/{$periode->id}", [
            'krsOpenAt' => '2026-12-01T01:00:00Z', 'krsCloseAt' => '2026-12-15T10:00:00Z',
        ])->assertOk()->assertJsonPath('data.krsOpenAt', '2026-12-01T01:00:00+00:00');

        // Menutup jendela sebelum buka (memakai nilai tersimpan) ditolak.
        $this->patchJson("/api/v1/academic-periods/{$periode->id}", ['krsCloseAt' => '2026-11-30T00:00:00Z'])->assertStatus(422);

        $this->periode(['semester' => 'genap']);
        $this->getJson('/api/v1/academic-periods?status=aktif')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/academic-periods?status=bukan')->assertStatus(422);
    }

    // ---- Mata kuliah ----

    public function test_mata_kuliah_buat_dengan_prasyarat_dan_validasi_sks(): void
    {
        $this->masuk('stafprodi');
        $algo = $this->matkul('IF101');

        $this->postJson('/api/v1/courses', ['code' => 'IF102', 'name' => 'Struktur Data', 'credits' => 3, 'prerequisiteIds' => [$algo->id]])
            ->assertCreated()->assertJsonPath('data.prerequisiteIds', [$algo->id]);

        foreach ([0, 9, 'abc', 2.5] as $sks) {
            $this->postJson('/api/v1/courses', ['code' => 'IF9'.rand(10, 99), 'name' => 'X', 'credits' => $sks])->assertStatus(422);
        }

        $this->postJson('/api/v1/courses', ['code' => 'IF101', 'name' => 'Duplikat', 'credits' => 3])->assertStatus(422);
        $this->postJson('/api/v1/courses', ['code' => 'IF103', 'name' => 'X', 'credits' => 3, 'prerequisiteIds' => ['01HZZZZZZZZZZZZZZZZZZZZZZZ']])->assertStatus(422);
        $this->postJson('/api/v1/courses', ['code' => 'IF103', 'name' => 'X', 'credits' => 3, 'prerequisiteIds' => [$algo->id, $algo->id]])->assertStatus(422);
    }

    public function test_prasyarat_tidak_boleh_diri_sendiri_atau_melingkar(): void
    {
        $this->masuk('stafakademik');
        $a = $this->matkul('IF101');
        $b = $this->matkul('IF102');
        $c = $this->matkul('IF103');
        $b->prerequisites()->sync([$a->id]);
        $c->prerequisites()->sync([$b->id]);

        // diri sendiri
        $this->patchJson("/api/v1/courses/{$a->id}", ['prerequisiteIds' => [$a->id]])->assertStatus(422);
        // A butuh C, C butuh B, B butuh A: lingkaran
        $this->patchJson("/api/v1/courses/{$a->id}", ['prerequisiteIds' => [$c->id]])->assertStatus(422);
        // rantai yang sah
        $d = $this->matkul('IF104');
        $this->patchJson("/api/v1/courses/{$d->id}", ['prerequisiteIds' => [$c->id]])->assertOk();
        // mengosongkan prasyarat
        $this->patchJson("/api/v1/courses/{$b->id}", ['prerequisiteIds' => []])->assertOk()->assertJsonPath('data.prerequisiteIds', []);
    }

    // ---- Kelas ----

    public function test_kelas_hanya_boleh_dosen_aktif_dan_referensi_valid(): void
    {
        $this->masuk('stafakademik');
        $course = $this->matkul();
        $period = $this->periode();
        $base = ['courseId' => $course->id, 'periodId' => $period->id, 'name' => 'A', 'quota' => 30];

        $mahasiswa = User::where('username', 'mahasiswa01')->first();
        $this->postJson('/api/v1/class-offerings', $base + ['lecturerId' => $mahasiswa->id])->assertStatus(422);

        $nonaktif = $this->dosen();
        User::whereKey($nonaktif->id)->update(['status' => 'nonaktif']);
        $this->postJson('/api/v1/class-offerings', $base + ['lecturerId' => $nonaktif->id])->assertStatus(422);
        User::whereKey($nonaktif->id)->update(['status' => 'aktif']);

        $this->postJson('/api/v1/class-offerings', ['courseId' => '01HZZZZZZZZZZZZZZZZZZZZZZZ'] + $base + ['lecturerId' => $nonaktif->id])->assertStatus(422);

        $this->postJson('/api/v1/class-offerings', $base + ['lecturerId' => $this->dosen()->id])
            ->assertCreated()->assertJsonPath('data.filled', 0)->assertJsonPath('data.quota', 30);
    }

    public function test_kelas_kuota_nama_unik_dan_batas_kuota_terisi(): void
    {
        $this->masuk('stafakademik');
        $course = $this->matkul();
        $period = $this->periode();
        $base = ['courseId' => $course->id, 'periodId' => $period->id, 'lecturerId' => $this->dosen()->id, 'name' => 'A'];

        foreach ([0, -5, 501, 'banyak'] as $kuota) {
            $this->postJson('/api/v1/class-offerings', $base + ['quota' => $kuota])->assertStatus(422);
        }

        $id = $this->postJson('/api/v1/class-offerings', $base + ['quota' => 40])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/class-offerings', $base + ['quota' => 40])->assertStatus(422);

        ClassOffering::whereKey($id)->update(['filled' => 25]);

        $this->patchJson("/api/v1/class-offerings/{$id}", ['quota' => 20])
            ->assertStatus(422)->assertJsonValidationErrors(['quota'], 'error.details');
        $this->patchJson("/api/v1/class-offerings/{$id}", ['quota' => 25])->assertOk()->assertJsonPath('data.quota', 25);
    }

    public function test_kelas_filter_periode(): void
    {
        $this->masuk('stafakademik');
        $course = $this->matkul();
        $p1 = $this->periode();
        $p2 = $this->periode(['semester' => 'genap']);
        $this->kelas($course, $p1);
        $this->kelas($course, $p2);

        $this->getJson("/api/v1/class-offerings?periodId={$p1->id}")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/class-offerings?periodId=bukan-ulid')->assertStatus(422);
    }

    // ---- Daftar: cari, paginasi, 404 ----

    public function test_pencarian_paginasi_dan_batas(): void
    {
        $this->masuk('stafprodi');
        $this->matkul('IF101')->update(['name' => 'Algoritma']);
        $this->matkul('IF102')->update(['name' => 'Struktur Data']);
        $this->matkul('IF103')->update(['name' => 'Algoritma Lanjut']);

        $this->getJson('/api/v1/courses?q=algo')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/courses?q=IF102')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/courses?perPage=1&page=2')->assertOk()
            ->assertJsonPath('meta.totalPages', 3)->assertJsonPath('meta.total', 3)->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/courses?perPage=101')->assertStatus(422);
        $this->getJson('/api/v1/courses?page=0')->assertStatus(422);
    }

    public function test_pencarian_tidak_bisa_disuntik_dan_wildcard_dianggap_biasa(): void
    {
        $this->masuk('stafprodi');
        $this->matkul('IF101');
        $this->matkul('IF102');

        $this->getJson('/api/v1/courses?q='.urlencode("' OR 1=1 --"))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/courses?q='.urlencode('%'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/courses?q='.urlencode('_'))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_id_tidak_ada_menghasilkan_404_sesuai_kontrak(): void
    {
        $this->masuk('mahasiswa01');

        foreach (['study-programs', 'academic-periods', 'courses', 'class-offerings'] as $path) {
            $this->getJson("/api/v1/{$path}/01HZZZZZZZZZZZZZZZZZZZZZZZ")
                ->assertStatus(404)->assertJsonPath('error.type', 'not_found');
        }
    }

    // ---- STRIDE R-01: perubahan master tercatat ----

    #[Group('stride')]
    public function test_r01_perubahan_master_tercatat_dengan_nilai_lama_dan_baru(): void
    {
        $this->masuk('stafakademik');

        $id = $this->postJson('/api/v1/courses', ['code' => 'IF101', 'name' => 'Algoritma', 'credits' => 3])->json('data.id');
        $this->patchJson("/api/v1/courses/{$id}", ['credits' => 4])->assertOk();

        $this->assertDatabaseHas('audit_logs', ['action' => 'course.create', 'object_id' => $id, 'actor_username' => 'stafakademik']);

        $update = AuditLog::where('action', 'course.update')->where('object_id', $id)->firstOrFail();
        $this->assertSame(3, $update->old_values['credits']);
        $this->assertSame(4, $update->new_values['credits']);
    }

    #[Group('stride')]
    public function test_r01_perubahan_ditolak_tidak_tercatat_sebagai_perubahan(): void
    {
        $this->masuk('mahasiswa01');

        $this->postJson('/api/v1/courses', ['code' => 'IF101', 'name' => 'Algoritma', 'credits' => 3])->assertStatus(403);

        $this->assertDatabaseMissing('audit_logs', ['action' => 'course.create']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'authz.denied', 'reason' => 'course.write']);
    }
    // ---- Kelas: nama terbaca dan kunci periode selesai ----

    public function test_kelas_memuat_nama_mata_kuliah_periode_dan_dosen(): void
    {
        $this->masuk('mahasiswa01');
        $this->kelas($this->matkul('IF101'), $this->periode());

        $this->getJson('/api/v1/class-offerings')->assertOk()
            ->assertJsonPath('data.0.courseCode', 'IF101')
            ->assertJsonPath('data.0.courseName', 'Mata Kuliah IF101')
            ->assertJsonPath('data.0.periodLabel', '2026/2027 ganjil')
            ->assertJsonPath('data.0.lecturerName', 'Dosen Contoh 1');
    }

    #[Group('stride')]
    public function test_t02_kelas_di_periode_selesai_terkunci(): void
    {
        $this->masuk('stafakademik');
        $kelas = $this->kelas($this->matkul(), $this->periode(['status' => 'selesai']));

        $this->patchJson("/api/v1/class-offerings/{$kelas->id}", ['quota' => 10])
            ->assertStatus(409)->assertJsonPath('error.type', 'period_closed');
        $this->assertSame(40, $kelas->fresh()->quota);
    }

    #[Group('stride')]
    public function test_t02_kelas_tidak_bisa_dibuat_atau_dipindah_ke_periode_selesai(): void
    {
        $this->masuk('stafakademik');
        $course = $this->matkul();
        $selesai = $this->periode(['status' => 'selesai']);
        $aktif = $this->periode(['semester' => 'genap', 'status' => 'aktif']);

        $this->postJson('/api/v1/class-offerings', [
            'courseId' => $course->id, 'periodId' => $selesai->id,
            'lecturerId' => $this->dosen()->id, 'name' => 'A', 'quota' => 30,
        ])->assertStatus(422)->assertJsonValidationErrors(['periodId'], 'error.details');

        $kelas = $this->kelas($course, $aktif);
        $this->patchJson("/api/v1/class-offerings/{$kelas->id}", ['periodId' => $selesai->id])->assertStatus(422);
    }

    // ---- Daftar dosen untuk form kelas ----

    public static function perizinanDosen(): array
    {
        return [
            'admin' => ['admin', 200], 'staf akademik' => ['stafakademik', 200], 'staf prodi' => ['stafprodi', 200],
            'pimpinan' => ['pimpinan', 403], 'dosen' => ['dosen01', 403], 'mahasiswa' => ['mahasiswa01', 403],
        ];
    }

    #[DataProvider('perizinanDosen')]
    #[Group('stride')]
    public function test_e01_daftar_dosen_sesuai_matriks(string $username, int $status): void
    {
        $this->masuk($username);

        $this->getJson('/api/v1/lecturers')->assertStatus($status);
    }

    #[Group('stride')]
    public function test_i03_daftar_dosen_hanya_id_dan_nama_dan_hanya_dosen_aktif(): void
    {
        $this->masuk('stafakademik');
        User::factory()->create(['username' => 'dosen02', 'name' => 'Dosen Nonaktif', 'role' => 'dosen', 'status' => 'nonaktif']);

        $res = $this->getJson('/api/v1/lecturers')->assertOk()->assertJsonCount(1, 'data');

        $this->assertSame(['id', 'name'], array_keys($res->json('data.0')));
        $this->getJson('/api/v1/lecturers?q=contoh')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/lecturers?q=nonaktif')->assertOk()->assertJsonCount(0, 'data');
    }
}
